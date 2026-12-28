<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\ClinicResource\Pages\EditClinic;
use App\Filament\Resources\ClinicResource\StaffRelationManager;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Livewire\Livewire;

class ClinicDeskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(today()->setTime(8, 0));
    }

    public function test_platform_creates_staff_and_assigns_branch_specific_roles(): void
    {
        $org = Organization::create(['name' => 'Org']);
        $a = $org->clinics()->create(['name' => 'First']);
        $b = $org->clinics()->create(['name' => 'Second']);
        $this->post('/register', ['role' => 'staff'])->assertSessionHasErrors('role');
        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/desk')->assertForbidden();
        Livewire::test(CreateUser::class)->fillForm(['name' => 'Team member', 'email' => 'desk@example.test', 'role' => 'staff', 'gender' => 'female'])->call('create')->assertHasNoFormErrors();
        $staff = User::where('email', 'desk@example.test')->sole();
        $this->get('/admin/clinics/'.$a->id.'/edit')->assertOk();
        Livewire::test(StaffRelationManager::class, ['ownerRecord' => $a, 'pageClass' => EditClinic::class])
            ->callTableAction('create', data: ['user_id' => $staff->id, 'role' => 'manager', 'is_active' => true])->assertHasNoTableActionErrors();
        $b->memberships()->create(['user_id' => $staff->id, 'role' => 'reception']);
        $this->delete('/logout');
        $this->post('/login', ['email' => $staff->email, 'password' => 'local-Test-789'])->assertSessionHasErrors('email');
        $this->post('/reset-password', [
            'email' => $staff->email,
            'token' => \Illuminate\Support\Facades\Password::createToken($staff),
            'password' => 'local-Test-789', 'password_confirmation' => 'local-Test-789',
        ])->assertRedirect('/login');
        $this->post('/login', ['email' => $staff->email, 'password' => 'local-Test-789'])->assertRedirect('/desk');
        $this->get('/admin')->assertForbidden();
        $this->get('/desk')->assertInertia(fn ($p) => $p->component('desk/index')->has('branches', 2)->where('manager', true));
        $this->get('/desk/'.$b->id)->assertInertia(fn ($p) => $p->where('manager', false)->has('team', 0)->has('events', 0));
        $this->put('/desk/'.$b->id.'/settings', ['name' => 'Tampered'])->assertForbidden();
        $this->put('/desk/'.$a->id.'/settings', ['name' => 'Updated', 'organization_id' => 50, 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->is_active);
        $this->assertSame('Updated', $a->fresh()->name);
        $this->assertSame($org->id, $a->fresh()->organization_id);
        $reception = User::factory()->create(['role' => Role::STAFF]);
        $url = '/desk/'.$a->id.'/team';
        $this->post($url, ['email' => $reception->email, 'role' => 'manager'])->assertSessionHasNoErrors();
        $member = $a->memberships()->where('user_id', $reception->id)->sole();
        $this->assertSame('reception', $member->role);
        $this->actingAs($reception)->post($url, ['email' => $staff->email])->assertForbidden();
        $this->get('/desk/'.$b->id)->assertNotFound();
        $this->actingAs($staff->refresh())->patch($url.'/'.$member->id)->assertRedirect();
        $this->post($url, ['email' => $reception->email])->assertSessionHasErrors('email');
        $this->actingAs($reception)->get('/desk/'.$a->id)->assertNotFound();
        $this->get('/desk')->assertInertia(fn ($p) => $p->where('branch', null));
    }

    public function test_reception_has_scoped_booking_and_arrival_without_clinical_access(): void
    {
        $org = Organization::create(['name' => 'Org']);
        $a = $org->clinics()->create(['name' => 'First']);
        $b = $org->clinics()->create(['name' => 'Second']);
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create(['medical_history' => 'Confidential']);
        $a->doctors()->attach($doctor);
        $b->doctors()->attach($doctor);
        $staff = User::factory()->create(['role' => 'staff']);
        $a->memberships()->create(['user_id' => $staff->id, 'role' => 'reception']);
        $url = '/desk/'.$a->id;
        $this->actingAs($patient->user)->get($url)->assertForbidden();
        $data = ['doctor_id' => $doctor->id, 'date' => today()->toDateString(), 'email' => $patient->user->email, 'time' => '10:00', 'clinic_id' => $b->id];
        $this->actingAs($staff)->getJson($url.'/slots?'.http_build_query(['date' => $data['date'], 'doctor_id' => $doctor->id]))->assertJsonCount(16, 'slots');
        $this->get('/desk/'.$b->id.'/book')->assertNotFound();
        $this->get($url.'/book')->assertInertia(fn ($p) => $p->component('desk/booking')->where('branch.id', $a->id)->has('doctors', 1));
        $this->post('/desk/'.$b->id.'/book', $data)->assertNotFound();
        $this->post($url.'/book', $data)->assertSessionHasNoErrors();
        $visit = Appointment::sole();
        $this->assertSame($a->id, $visit->clinic_id);
        $this->get($url.'/book/'.$visit->id)->assertInertia(fn ($p) => $p->component('desk/booking')
            ->where('visit.id', $visit->id)->missing('visit.patient_id')->missing('visit.shared_at'));
        $this->get($url)->assertDontSee('Confidential')->assertInertia(fn ($p) => $p->has('visits', 1)->missing('visits.0.patient_id')->missing('visits.0.shared_at')->where('visits.0.patient', $patient->user->name));
        $this->get('/records')->assertForbidden();
        $this->get('/doctor/records/'.$visit->id)->assertForbidden();
        $this->put('/appointments/'.$visit->id.'/consent', [])->assertForbidden();
        $this->post($url.'/book', $data)->assertSessionHasErrors('time');
        $this->post($url.'/book', array_replace($data, ['time' => '08:00']))->assertSessionHasErrors('time');
        $data['time'] = '11:00';
        $data['expected'] = $visit->starts_at->timestamp;
        $this->put($url.'/book/'.$visit->id, $data)->assertSessionHasNoErrors();
        $this->assertSame('11:00', $visit->fresh()->starts_at->format('H:i'));
        $change = $url.'/visits/'.$visit->id;
        $this->patch($change, ['action' => 'cancel', 'expected' => $data['expected']])->assertSessionHasErrors('expected');
        $this->patch($change, ['action' => 'arrive', 'expected' => $visit->fresh()->starts_at->timestamp])->assertSessionHasNoErrors();
        $this->assertNotNull($visit->fresh()->checked_in_at);
        $this->get($url.'/book/'.$visit->id)->assertNotFound();
        $this->patch($change, ['action' => 'completed', 'expected' => $visit->fresh()->starts_at->timestamp])->assertSessionHasErrors('action');
        $foreign = $b->appointments()->create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'starts_at' => today()->setTime(13, 0), 'status' => 'scheduled']);
        $this->patch($url.'/visits/'.$foreign->id, ['action' => 'cancel', 'expected' => $foreign->starts_at->timestamp])->assertNotFound();
        $this->assertDatabaseCount('clinic_events', 3);
        $this->actingAs($doctor->user)->get('/appointments')->assertInertia(fn ($p) => $p->where('visits.0.arrived',true));
    }

    public function test_doctor_check_in_cannot_be_repeated_or_undone_at_reception(): void
    {
        $branch = Organization::create(['name' => 'Network'])->clinics()->create(['name' => 'North']);
        $staff = User::factory()->create(['role' => Role::STAFF]);
        $branch->memberships()->create(['user_id' => $staff->id, 'role' => 'reception']);
        $doctor = Doctor::factory()->approved()->create();
        $branch->doctors()->attach($doctor);
        $visit = $branch->appointments()->create([
            'patient_id' => Patient::factory()->create()->id, 'doctor_id' => $doctor->id,
            'starts_at' => today()->setTime(10, 0), 'status' => 'scheduled',
        ]);

        $expected = ['expected' => $visit->starts_at->timestamp];
        $this->actingAs($doctor->user)->patch('/doctor/visits/'.$visit->id.'/check-in', $expected)
            ->assertSessionHasNoErrors();
        $url = '/desk/'.$branch->id.'/visits/'.$visit->id;
        $this->actingAs($staff)->patch($url, $expected + ['action' => 'arrive'])->assertSessionHasErrors('expected');
        $this->patch($url, $expected + ['action' => 'cancel'])->assertSessionHasErrors('expected');
        $this->assertNotNull($visit->fresh()->checked_in_at);
        $this->assertDatabaseCount('clinic_events', 1);
        $this->assertDatabaseHas('clinic_events', [
            'action' => 'arrive', 'user_id' => $doctor->user_id, 'appointment_id' => $visit->id,
        ]);
    }

    public function test_inactive_branch_stops_bookings_but_can_cancel_and_clear_existing_consent(): void
    {
        $branch = Organization::create(['name' => 'Network'])->clinics()->create(['name' => 'West']);
        $staff = User::factory()->create(['role' => Role::STAFF]);
        $branch->memberships()->create(['user_id' => $staff->id, 'role' => 'reception']);
        $doctor = Doctor::factory()->approved()->create();
        $branch->doctors()->attach($doctor);
        $patient = Patient::factory()->create();
        $visit = $branch->appointments()->create([
            'doctor_id' => $doctor->id, 'patient_id' => $patient->id,
            'starts_at' => today()->addDay()->setTime(10, 0), 'status' => 'scheduled',
        ]);
        $expected = ['expected' => $visit->starts_at->timestamp];
        $this->actingAs($patient->user)->put('/appointments/'.$visit->id.'/consent', $expected + [
            'doctor_id' => $doctor->id, 'share' => true,
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($visit->fresh()->shared_at);

        $branch->update(['is_active' => false]);
        $url = '/desk/'.$branch->id;
        $slot = ['doctor_id' => $doctor->id, 'date' => today()->toDateString()];
        $this->actingAs($staff)->get($url.'/book')->assertNotFound();
        $this->getJson($url.'/slots?'.http_build_query($slot))->assertNotFound();
        $this->post($url.'/book', $slot + ['email' => $patient->user->email, 'time' => '11:00'])->assertNotFound();
        $this->put($url.'/book/'.$visit->id, $slot + $expected + ['time' => '11:00'])->assertNotFound();
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('clinic_events', 0);

        $this->patch($url.'/visits/'.$visit->id, $expected + ['action' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertNull($visit->fresh()->shared_at);
        $this->assertSame('cancelled', $visit->fresh()->status->value);
        $this->assertDatabaseHas('clinic_events', [
            'clinic_id' => $branch->id, 'action' => 'cancel', 'appointment_id' => $visit->id, 'user_id' => $staff->id,
        ]);
    }
}
