<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class DoctorDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(today()->setTime(8, 0));
    }

    private function book(Doctor $doctor, Patient $patient, int $hour = 10, ?int $clinic = null): Appointment
    {
        return $patient->appointments()->create([
            'doctor_id' => $doctor->id,
            'clinic_id' => $clinic,
            'status' => AppointmentStatus::SCHEDULED,
            'starts_at' => today()->setTime($hour, 0),
        ]);
    }

    public function test_doctor_dashboard_scopes_visits_and_keeps_same_named_clinics_distinct(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create(['medical_history' => 'Private history']);
        $org = Organization::create(['name' => 'Test network']);
        $north = $org->clinics()->create(['name' => 'Clinic', 'city' => 'North']);
        $south = $org->clinics()->create(['name' => 'Clinic', 'city' => 'South']);
        foreach ([$north, $south] as $clinic) {
            $clinic->doctors()->attach($doctor);
        }
        $this->book($doctor, $patient, 11, $south->id);
        $first = $this->book($doctor, $patient, 9, $north->id);
        $this->book(Doctor::factory()->approved()->create(), Patient::factory()->create());

        $this->actingAs($doctor->user)->get('/appointments')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($page) => $page->component('appointments/doctor')
                ->has('visits', 2)->where('visits.0.id', $first->id)
                ->where('visits.0.clinic_id', $north->id)->where('visits.1.clinic_id', $south->id)
                ->where('visits.0.city', 'North')->where('visits.1.city', 'South')
                ->where('visits.0.patient', $patient->user->name)
                ->missing('visits.0.patient_id')->missing('visits.0.medical_history'));

        $url = '/doctor/visits/'.$first->id.'/check-in';
        $data = ['expected' => $first->starts_at->timestamp];
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->patch($url, $data)->assertSessionHasErrors('expected');
        $this->assertDatabaseCount('clinic_events', 1);
        $this->assertDatabaseHas('clinic_events', [
            'action' => 'arrive', 'clinic_id' => $north->id,
            'appointment_id' => $first->id, 'user_id' => $doctor->user_id,
        ]);
    }

    public function test_only_the_assigned_approved_doctor_can_check_in_a_current_booking(): void
    {
        $patient = Patient::factory()->create();
        $doctor = Doctor::factory()->approved()->create();
        $visit = $this->book($doctor, $patient);
        $url = '/doctor/visits/'.$visit->id.'/check-in';
        $data = ['expected' => $visit->starts_at->timestamp];

        $this->patchJson($url, $data)->assertUnauthorized();
        $this->actingAs($patient->user)->patch($url, $data)->assertForbidden();
        $this->actingAs(Doctor::factory()->create()->user)->patch($url, $data)->assertNotFound();
        $this->actingAs(Doctor::factory()->approved()->create()->user)->patch($url, $data)->assertNotFound();
        $this->actingAs($doctor->user)->patch($url, ['expected' => 1])->assertSessionHasErrors('expected');
        $this->travel(-1)->days();
        $this->patch($url, $data)->assertSessionHasErrors('expected');
        $this->travel(1)->days();
        $visit->update(['status' => AppointmentStatus::CANCELLED]);
        $this->patch($url, $data)->assertSessionHasErrors('expected');
        $this->assertNull($visit->refresh()->checked_in_at);
    }

    public function test_arrival_is_visible_and_blocks_patient_changes_without_preventing_visit_completion(): void
    {
        $patient = Patient::factory()->create();
        $doctor = Doctor::factory()->approved()->create();
        $visit = $this->book($doctor, $patient);
        $url = '/doctor/visits/'.$visit->id;
        $data = ['expected' => $visit->starts_at->timestamp];
        $this->actingAs($doctor->user)->patch($url.'/check-in', $data)->assertSessionHasNoErrors();
        $this->assertNotNull($visit->refresh()->checked_in_at);
        $this->assertDatabaseCount('visit_alerts', 2);
        $this->assertDatabaseCount('clinic_events', 0);
        $this->get('/appointments')->assertInertia(fn ($page) => $page->where('visits.0.arrived', true));
        $this->actingAs($patient->user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('nextVisit.arrived', true));
        $patientUrl = '/appointments/'.$visit->id;
        $date = today()->addDay()->toDateString();
        $this->get($patientUrl.'/reschedule')->assertNotFound();
        $this->getJson('/appointments/slots?'.http_build_query([
            'visit_id' => $visit->id, 'doctor_id' => $doctor->id, 'date' => $date,
        ]))->assertNotFound();
        $this->patch($patientUrl, $data + ['date' => $date, 'time' => '11:00'])->assertSessionHasErrors('expected');
        $this->delete($patientUrl, $data)->assertSessionHasErrors('expected');
        $this->assertSame(AppointmentStatus::SCHEDULED, $visit->refresh()->status);

        $this->travel(3)->hours();
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('nextVisit.arrived', true));
        $this->actingAs($doctor->user)->patch($url, $data + ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::COMPLETED, $visit->refresh()->status);
        $this->actingAs($patient->user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('nextVisit', null));
        $this->assertNotNull($visit->checked_in_at);
    }
}
