<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClinicalRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function visit(Doctor $doctor, Patient $patient, int $hours = 1): Appointment
    {
        return $patient->appointments()->create(['doctor_id' => $doctor->id, 'starts_at' => now()->subHours($hours), 'status' => 'scheduled']);
    }

    private function report(Appointment $visit): array
    {
        return ['patient_id' => $visit->patient_id, 'expected' => $visit->starts_at->timestamp,
            'revision' => 0, 'publish' => false, 'diagnosis' => 'Test diagnosis', 'notes' => 'Private note',
            'medicines' => [['name' => 'Example', 'dose' => 'Dose field', 'duration' => 'Duration field', 'frequency' => 'Frequency field']]];
    }

    public function test_encrypted_drafts_publication_and_record_lock(): void
    {
        $patient = Patient::factory()->create();
        $doctor = Doctor::factory()->approved()->create();
        $visit = $this->visit($doctor, $patient);
        $url = '/doctor/records/'.$visit->id;
        $data = $this->report($visit);
        $this->actingAs(User::factory()->create())->get('/records')->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->actingAs($patient->user)->put($url, $data)->assertForbidden();
        $this->actingAs(Doctor::factory()->approved()->create()->user)->put($url, $data)->assertNotFound();
        $this->actingAs($doctor->user)->get($url)->assertOk();
        $invalid = $data;
        unset($invalid['medicines'][0]['dose']);
        $this->put($url, $invalid)->assertSessionHasErrors('medicines.0.dose');
        $this->put($url, $data)->assertRedirect($url);
        $this->assertStringNotContainsString('Private note', DB::table('clinical_records')->value('content'));
        $this->actingAs(User::factory()->create())->get('/admin/appointments/'.$visit->id.'/edit')->assertForbidden();
        $this->assertFalse(\App\Filament\Resources\AppointmentResource::canDelete($visit));
        $this->actingAs($patient->user)->get('/records')->assertInertia(fn ($p) => $p->has('records', 0));
        $data['publish'] = true;
        $this->actingAs($doctor->user)->put($url, $data)->assertSessionHasErrors('revision');
        $data['revision'] = 1;
        $this->put($url, $data)->assertRedirect($url);
        $this->assertSame('completed', $visit->fresh()->status->value);
        $this->get($url)->assertInertia(fn ($p) => $p->where('record.content.diagnosis', 'Test diagnosis'));
        $data['revision'] = 2;
        $this->put($url, $data)->assertSessionHasErrors('revision');
        $this->actingAs($patient->user)->get('/records')->assertInertia(fn ($p) => $p->where('records.0.content.medicines.0.name', 'Example'));
        $this->actingAs(Patient::factory()->create()->user)->get('/records')->assertInertia(fn ($p) => $p->has('records', 0));
        $this->expectException(ValidationException::class);
        $visit->fresh()->update(['patient_id' => Patient::factory()->create()->id]);
    }

    public function test_consent_is_per_visit_and_revocable_and_only_shares_final_records(): void
    {
        $patient = Patient::factory()->create(['allergies' => 'Test allergy']);
        $first = Doctor::factory()->approved()->create();
        $doctor = Doctor::factory()->approved()->create();
        $previous = $this->visit($first, $patient, 40);
        $draft = $this->visit($first, $patient, 30);
        $this->actingAs($first->user)->put('/doctor/records/'.$previous->id, array_replace($this->report($previous), ['publish' => true]))->assertSessionHasNoErrors();
        $this->put('/doctor/records/'.$draft->id, $this->report($draft))->assertSessionHasNoErrors();
        $visit = $this->visit($doctor, $patient);
        $url = '/doctor/records/'.$visit->id;
        $shared = $url.'/shared?patient_id='.$patient->id;
        $consent = '/appointments/'.$visit->id.'/consent';
        $data = ['doctor_id' => $doctor->id, 'share' => true, 'expected' => $visit->starts_at->timestamp];
        $this->actingAs($doctor->user)->get($url)->assertInertia(fn ($p) => $p->has('prior', 0)->missing('profile'));
        $this->getJson($shared)->assertForbidden();
        $this->put($consent, $data)->assertForbidden();
        $this->actingAs(Patient::factory()->create()->user)->put($consent, $data)->assertNotFound();
        $this->actingAs($patient->user)->put($consent, $data)->assertSessionHasNoErrors();
        $this->actingAs($first->user)->getJson($shared)->assertNotFound();
        $this->actingAs($doctor->user)->getJson($shared)->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('profile.allergies', 'Test allergy');
        $this->assertDatabaseHas('clinical_events', ['action' => 'shared_view', 'user_id' => $doctor->user_id]);
        $this->getJson('/doctor/records/'.$this->visit($doctor, $patient, 3)->id.'/shared?patient_id='.$patient->id)->assertForbidden();
        $this->actingAs($patient->user)->put($consent, array_replace($data, ['share' => false]))->assertSessionHasNoErrors();
        $this->actingAs($doctor->user)->getJson($shared)->assertForbidden();
        $this->actingAs($patient->user)->put($consent, $data);
        $this->travel(25)->hours();
        $this->actingAs($doctor->user)->getJson($shared)->assertForbidden();
    }

    public function test_reschedule_and_completion_revoke_access(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $visit = $patient->appointments()->create(['doctor_id' => $doctor->id, 'starts_at' => today()->addDay()->setTime(10, 0), 'status' => 'scheduled']);
        $this->actingAs($doctor->user)->get('/doctor/records/'.$visit->id)->assertNotFound();
        $data = ['doctor_id' => $doctor->id, 'share' => true, 'expected' => $visit->starts_at->timestamp];
        $url = '/appointments/'.$visit->id;
        $this->actingAs($patient->user)->put($url.'/consent', $data)->assertSessionHasNoErrors();
        $this->assertNotNull($visit->fresh()->shared_at);
        $this->patch($url, $data + ['date' => today()->addDay()->toDateString(), 'time' => '11:00'])->assertSessionHasNoErrors();
        $this->assertNull($visit->fresh()->shared_at);
        $data['expected'] = $visit->fresh()->starts_at->timestamp;
        $this->put($url.'/consent', $data)->assertSessionHasNoErrors();
        $this->travelTo(today()->addDay()->setTime(11, 10));
        $this->actingAs($doctor->user)->put('/doctor/records/'.$visit->id, array_replace($this->report($visit->fresh()), ['publish' => true, 'medicines' => []]))->assertSessionHasNoErrors();
        $this->assertNull($visit->fresh()->shared_at);
        $this->getJson('/doctor/records/'.$visit->id.'/shared?patient_id='.$patient->id)->assertForbidden();
    }

    public function test_consent_begins_at_the_visit_and_expires_exactly_24_hours_later(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $starts = today()->addDay()->setTime(10, 0);
        $visit = $patient->appointments()->create([
            'doctor_id' => $doctor->id, 'starts_at' => $starts, 'status' => 'scheduled',
        ]);
        $url = '/appointments/'.$visit->id.'/consent';
        $share = ['share' => true, 'doctor_id' => $doctor->id, 'expected' => $starts->timestamp];
        $shared = '/doctor/records/'.$visit->id.'/shared?patient_id=';
        $this->actingAs($patient->user)->put($url, ['expected' => 1] + $share)->assertSessionHasErrors('share');
        $this->put($url, ['doctor_id' => $doctor->id + 1] + $share)->assertSessionHasErrors('share');
        $this->assertNull($visit->refresh()->shared_at);
        $this->put($url, $share)->assertSessionHasNoErrors();
        $this->put($url, $share)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('clinical_events')->where('action', 'grant')->count());
        $this->get('/appointments')->assertInertia(fn ($p) => $p->has('appointments.0.shared_at'));

        $this->travelTo($starts->copy()->subSecond());
        $this->actingAs($doctor->user)->getJson($shared.$patient->id)->assertNotFound();
        $this->travelTo($starts->copy());
        $this->getJson($shared.($patient->id + 1))->assertForbidden();
        $this->getJson($shared.$patient->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('expires', $starts->timestamp + 86400);
        $this->travelTo($starts->copy()->setTimestamp($starts->timestamp + 86400));
        $this->getJson($shared.$patient->id)->assertForbidden();
        $this->actingAs($patient->user)->put($url, $share)->assertSessionHasErrors('share');
        $this->get('/records')->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($p) => $p->has('accesses', 1)
                ->where('accesses.0.name', $doctor->user->name)->where('accesses.0.appointment_id', $visit->id));
        $this->actingAs(Patient::factory()->create()->user)->get('/records')
            ->assertInertia(fn ($p) => $p->has('accesses', 0));
    }

    public function test_doctor_can_see_their_own_prior_reports_without_receiving_the_full_profile(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create(['allergies' => 'Sensitive profile']);
        $prior = $this->visit($doctor, $patient, 72);
        $current = $this->visit($doctor, $patient);
        $this->actingAs($doctor->user)->put('/doctor/records/'.$prior->id, ['publish' => true] + $this->report($prior))
            ->assertSessionHasNoErrors();
        $this->get('/doctor/records/'.$current->id)->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($p) => $p->has('prior', 1)->where('prior.0.content.diagnosis', 'Test diagnosis')
                ->missing('profile')->missing('visit.allergies'));
        $this->getJson('/doctor/records/'.$current->id.'/shared?patient_id='.$patient->id)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::STAFF]))->get('/records')->assertForbidden();
        $this->get('/doctor/records/'.$current->id)->assertForbidden();
        $this->getJson('/doctor/records/'.$current->id.'/shared?patient_id='.$patient->id)->assertForbidden();
    }

    public function test_checked_in_visit_can_be_documented_and_finalized_without_losing_arrival(): void
    {
        $this->travelTo(today()->setTime(11, 0));
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $visit = $this->visit($doctor, $patient);
        $url = '/doctor/records/'.$visit->id;
        $this->actingAs($doctor->user)->patch('/doctor/visits/'.$visit->id.'/check-in', [
            'expected' => $visit->starts_at->timestamp,
        ])->assertSessionHasNoErrors();
        $this->put($url, ['patient_id' => $patient->id + 1] + $this->report($visit))->assertSessionHasErrors('revision');
        $this->assertDatabaseCount('clinical_records', 0);
        $this->put($url, ['publish' => true] + $this->report($visit))->assertRedirect($url);
        $this->assertNotNull($visit->refresh()->checked_in_at);
        $this->assertSame('completed', $visit->status->value);
        $this->get('/appointments')->assertInertia(fn ($p) => $p->where('visits.0.documented', true)
            ->where('visits.0.arrived', true)->missing('visits.0.content'));
        $this->actingAs($patient->user)->get('/records')->assertInertia(fn ($p) => $p
            ->has('records', 1)->where('records.0.content.medicines.0.dose', 'Dose field'));
    }
}
