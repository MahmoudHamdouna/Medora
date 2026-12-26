<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\AppointmentResource;
use App\Filament\Resources\ClinicResource\Pages\EditClinic;
use App\Filament\Resources\ClinicResource\StaffRelationManager;
use App\Filament\Resources\OrganizationResource\Pages\CreateOrganization;
use App\Filament\Resources\OrganizationResource\Pages\EditOrganization;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Livewire\Livewire;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_first_admin_setup_rejects_mismatches_and_cannot_be_repeated(): void
    {
        foreach (['mismatch', 'local-Test-789'] as $confirmation) {
            $this->artisan('medora:init-admin')
                ->expectsQuestion('Name', 'Initial Admin')
                ->expectsQuestion('Email', 'admin@example.test')
                ->expectsChoice('Gender', 'female', ['female', 'male'])
                ->expectsQuestion('Password', 'local-Test-789')
                ->expectsQuestion('Confirm password', $confirmation)
                ->assertExitCode($confirmation === 'mismatch' ? 1 : 0);
        }
        $this->artisan('medora:init-admin')->assertExitCode(1);
        $this->assertSame(Role::ADMIN, User::sole()->role);
        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'local-Test-789'])
            ->assertRedirect('/admin');
    }

    public function test_admin_logout_ends_the_shared_session(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/profile')->assertRedirect('/');
    }

    public function test_admin_languages(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('dir="rtl"', false)->assertSee('تسجيل الدخول');
        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertOk()->assertSee('المواعيد القادمة')->assertSee('لا توجد مواعيد قادمة.');
        $this->get('/admin/users/create')->assertOk()->assertSee('بيانات الحساب');
        $this->get('/admin/appointments/create')->assertOk()->assertSee('التاريخ والوقت');
        $this->withUnencryptedCookie('dw_language', 'en');
        $this->get('/admin')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Upcoming appointments');
        $this->get('/admin/users')->assertOk()->assertSee('Users');
        $this->get('/admin/appointments/create')->assertOk()->assertSee('Date &amp; time', false);
        $this->withUnencryptedCookie('dw_language', 'invalid')->get('/admin')->assertSee('dir="rtl"', false);
    }

    public function test_admin_cannot_reassign_or_remove_an_arrived_visit(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $doctor = Doctor::factory()->approved()->create();
        $visit = Patient::factory()->create()->appointments()->create([
            'doctor_id' => $doctor->id, 'starts_at' => today()->setTime(10, 0), 'status' => 'scheduled',
        ]);
        $this->actingAs($doctor->user)->patch('/doctor/visits/'.$visit->id.'/check-in', [
            'expected' => $visit->starts_at->timestamp,
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get('/admin/appointments/'.$visit->id.'/edit')->assertForbidden();
        $this->assertFalse(AppointmentResource::canDelete($visit->fresh()));
        $this->get('/admin')->assertOk()->assertDontSee('/admin/appointments/'.$visit->id.'/edit');
    }

    public function test_admin_pages(): void
    {
        $this->get('/admin/login')->assertOk();
        $this->actingAs(User::factory()->create());
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $booking = $patient->appointments()->create(['doctor_id' => $doctor->id, 'starts_at' => today()->addDay()->setTime(10,0), 'status' => 'scheduled']);
        foreach (['', '/users', '/users/create', '/users/'.$doctor->user_id.'/edit', '/appointments', '/appointments/create', '/appointments/'.$booking->id.'/edit'] as $path) {
            $this->get('/admin'.$path)->assertOk();
        }
    }

    public function test_only_admins_can_enter_the_panel_or_manage_organizations(): void
    {
        $staff = User::factory()->create(['role' => Role::STAFF]);
        foreach ([$staff, Patient::factory()->create()->user, Doctor::factory()->approved()->create()->user] as $user) {
            $this->actingAs($user)->get('/admin')->assertForbidden();
            $this->get('/admin/organizations')->assertForbidden();
            $this->get('/admin/users/create')->assertForbidden();
        }

        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/organizations/create')->assertOk();
        Livewire::test(CreateOrganization::class)->fillForm(['name' => 'Network'])->call('create')->assertHasNoFormErrors();
        $network = Organization::sole();
        $branch = $network->clinics()->create(['name' => 'Branch']);
        Livewire::test(EditOrganization::class, ['record' => $network->id])
            ->fillForm(['name' => 'Renamed network'])->call('save')->assertHasNoFormErrors();
        $this->get('/admin/organizations')->assertOk()->assertSee('Renamed network');
        $this->assertTrue($branch->fresh()->organization->is($network));
    }

    public function test_suspended_staff_can_be_restored_as_manager_for_one_branch_only(): void
    {
        $admin = User::factory()->create();
        $staff = User::factory()->create(['role' => Role::STAFF]);
        $network = Organization::create(['name' => 'Network']);
        $a = $network->clinics()->create(['name' => 'North']);
        $b = $network->clinics()->create(['name' => 'South']);
        $member = $a->memberships()->create(['user_id' => $staff->id, 'role' => 'reception', 'is_active' => false]);
        $b->memberships()->create(['user_id' => $staff->id, 'role' => 'reception', 'is_active' => false]);

        $this->actingAs($staff)->get('/desk/'.$a->id)->assertNotFound();
        $this->actingAs($admin);
        $this->assertFalse(UserResource::canDelete($admin));
        $this->assertFalse(UserResource::canDelete($staff));
        Livewire::test(StaffRelationManager::class, ['ownerRecord' => $a, 'pageClass' => EditClinic::class])
            ->callTableAction('edit', $member, data: ['role' => 'manager', 'is_active' => true])
            ->assertHasNoTableActionErrors();
        $this->actingAs($staff)->get('/desk/'.$a->id)->assertInertia(fn ($page) => $page->where('manager', true));
        $this->get('/desk/'.$b->id)->assertNotFound();
        $this->get('/admin')->assertForbidden();
    }

    public function test_admin_user_forms_keep_patient_data_private_and_doctors_require_approval(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['doctor', 'patient'] as $role) {
            Livewire::test(CreateUser::class)->fillForm([
                'name' => 'Demo '.$role, 'email' => $role.'@example.test', 'role' => $role,
                'password' => 'local-Test-789', 'gender' => 'female',
            ])->call('create')->assertHasNoFormErrors();
        }
        $this->assertFalse(Doctor::sole()->isApproved());
        $patient = Patient::sole();
        $patient->update(['medical_history' => 'Confidential history']);
        $this->get('/admin/users/'.$patient->user_id.'/edit')->assertOk()
            ->assertDontSee('medical_history')->assertDontSee('Confidential history');
        $this->assertFalse(UserResource::canDelete($patient->user));
        Livewire::test(EditUser::class, ['record' => $patient->user_id])
            ->fillForm(['name' => 'Revised name'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Revised name', $patient->fresh()->user->name);
        $this->assertSame('Confidential history', $patient->fresh()->medical_history);
    }
}
