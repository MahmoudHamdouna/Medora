<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\VisitAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class PatientVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_changes_are_atomic_and_scoped_to_the_patient(): void
    {
        $this->withoutVite();
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $other = Patient::factory()->create();
        $day = today()->addDays(2);
        $data = ['doctor_id' => $doctor->id, 'date' => $day->toDateString()];
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '09:00'])->assertRedirect('/appointments');
        $visit = Appointment::sole();
        $url = '/appointments/'.$visit->id;
        $this->assertDatabaseCount('visit_alerts', 2);
        $move = $data + ['expected' => $visit->starts_at->timestamp, 'time' => '10:00'];
        $this->actingAs($other->user)->patch($url, $move)->assertNotFound();
        $this->delete($url, $move)->assertNotFound();
        $this->getJson('/appointments/slots?'.http_build_query($data + ['visit_id' => $visit->id]))->assertNotFound();
        $this->post('/appointments', $data + ['time' => '10:00'])->assertRedirect('/appointments');
        $this->actingAs($patient->user)->patch($url, $move)->assertSessionHasErrors('time');
        $this->assertTrue($visit->fresh()->starts_at->eq($visit->starts_at));
        $this->assertDatabaseCount('visit_alerts', 4);
        $move['time'] = '11:00';
        $this->patch($url, $move)->assertRedirect('/appointments');
        $this->assertSame('11:30', $visit->fresh()->finishes_at->format('H:i'));
        $this->assertDatabaseCount('appointments', 2);
        $this->assertSame('09:00', VisitAlert::where('user_id', $patient->user_id)->where('event', 'rescheduled')->sole()->previous_at->format('H:i'));
        $this->delete($url, $move)->assertSessionHasErrors('expected');
        $move['expected'] = $visit->fresh()->starts_at->timestamp;
        $this->delete($url, $move)->assertRedirect('/appointments');
        $this->patch($url, $move)->assertSessionHasErrors('expected');
        $this->assertDatabaseCount('visit_alerts', 8);
        $this->actingAs($doctor->user)->delete($url, $move)->assertForbidden();
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '11:00'])->assertRedirect('/appointments');
    }

    public function test_doctor_cancellation_alerts_patient_and_past_visits_are_locked(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $data = ['doctor_id' => $doctor->id, 'date' => today()->addDay()->toDateString()];
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '09:00']);
        $visit = Appointment::sole();
        $this->actingAs($doctor->user)->patch('/doctor/visits/'.$visit->id, ['status' => 'cancelled', 'expected' => $visit->starts_at->timestamp])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('visit_alerts', ['user_id' => $patient->user_id, 'event' => 'cancelled']);
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '10:00']);
        $past = Appointment::latest('id')->first();
        $this->travel(2)->days();
        $this->delete('/appointments/'.$past->id, ['expected' => $past->starts_at->timestamp])->assertSessionHasErrors('expected');
        $this->assertDatabaseCount('visit_alerts', 6);
    }

    public function test_reassignment_notifies_previous_doctor_without_sharing_new_visit_details(): void
    {
        $original = Doctor::factory()->approved()->create();
        $new = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $this->actingAs($patient->user)->post('/appointments', ['doctor_id' => $original->id, 'date' => today()->addDay()->toDateString(), 'time' => '09:00']);
        $visit = Appointment::sole();
        $visit->update(['doctor_id' => $new->id, 'starts_at' => today()->addDay()->setTime(11, 0)]);
        $this->assertSame('09:00', VisitAlert::where('user_id', $original->user_id)->where('event', 'cancelled')->sole()->starts_at->format('H:i'));
        $alert = VisitAlert::where('user_id', $new->user_id)->sole();
        $this->assertSame('booked', $alert->event);
        $this->assertNull($alert->previous_at);
        $this->assertDatabaseHas('visit_alerts', ['user_id' => $patient->user_id, 'event' => 'rescheduled', 'counterpart' => $new->user->name]);
    }

    public function test_doctor_cannot_cancel_from_a_stale_view_after_rescheduling(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $data = ['doctor_id' => $doctor->id, 'date' => today()->addDay()->toDateString()];
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '09:00'])->assertSessionHasNoErrors();
        $visit = Appointment::sole();
        $expected = $visit->starts_at->timestamp;

        $this->patch('/appointments/'.$visit->id, $data + ['time' => '10:00', 'expected' => $expected])
            ->assertSessionHasNoErrors();
        $url = '/doctor/visits/'.$visit->id;
        $this->actingAs($doctor->user)->patch($url, ['status' => 'cancelled', 'expected' => $expected])
            ->assertSessionHasErrors('expected');
        $this->assertSame('scheduled', $visit->refresh()->status->value);
        $this->assertSame('10:00', $visit->starts_at->format('H:i'));
        $this->assertDatabaseMissing('visit_alerts', ['event' => 'cancelled']);
    }

    public function test_patient_appointment_list_contains_only_their_visits_and_display_fields(): void
    {
        $this->withoutVite();
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $data = ['doctor_id' => $doctor->id, 'date' => today()->addDay()->toDateString()];
        $this->actingAs(Patient::factory()->create()->user)->post('/appointments', $data + ['time' => '09:00'])
            ->assertSessionHasNoErrors();
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '10:00'])
            ->assertSessionHasNoErrors();
        $this->get('/appointments')->assertInertia(fn ($page) => $page
            ->component('appointments/index')->has('appointments', 1)
            ->where('appointments.0.id', $patient->appointments()->sole()->id)
            ->where('appointments.0.doctor.user.name', $doctor->user->name)
            ->missing('appointments.0.patient_id')->missing('appointments.0.feedback')
            ->missing('appointments.0.doctor.user.email'));
    }
}
