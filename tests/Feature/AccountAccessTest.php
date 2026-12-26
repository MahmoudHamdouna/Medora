<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function registration(string $role): array
    {
        return [
            'first_name' => 'Sam',
            'last_name' => 'Test',
            'email' => 'sam@example.test',
            'password' => 'AccountTest123',
            'gender' => 'male',
            'role' => $role,
        ];
    }

    public function test_guest_pages_and_protected_routes(): void
    {
        $this->get('/')->assertOk()->assertSee('dir="rtl"', false);
        $this->withUnencryptedCookie('dw_language', 'en')->get('/login')
            ->assertOk()->assertSee('dir="ltr"', false)
            ->assertInertia(fn ($page) => $page->component('auth/account')->where('register', false));
        $this->get('/register')->assertInertia(fn ($page) => $page->component('auth/account')->where('register', true));
        foreach (['/profile', '/doctors', '/verification'] as $path) {
            $this->get($path)->assertRedirect('/');
        }
    }

    public function test_public_registration_cannot_create_staff_or_admins(): void
    {
        foreach (['staff', 'admin'] as $role) {
            $this->post('/register', $this->registration($role))->assertSessionHasErrors('role');
        }
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_patient_can_register_sign_out_and_return_to_search(): void
    {
        $data = $this->registration('patient');
        $this->post('/register?q=ENT', $data)->assertRedirect('/doctors?q=ENT');
        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->patient);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->get('/profile')->assertInertia(fn ($page) => $page->component('profile/show')->missing('user.password'));
        $this->get('/verification')->assertForbidden();
        $this->delete('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/profile')->assertRedirect('/');
        $this->post('/login', ['email' => $data['email'], 'password' => 'invalid'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login?q=ENT', $data)->assertRedirect('/doctors?q=ENT');
        $this->assertAuthenticatedAs($user);
    }

    public function test_new_doctors_require_credentials_and_start_without_approval(): void
    {
        $data = $this->registration('doctor');
        $this->post('/register', $data)->assertSessionHasErrors(['speciality', 'qualification']);
        $this->assertDatabaseCount('users', 0);
        $this->post('/register', $data + ['speciality' => 'ENT', 'qualification' => 'MD'])->assertRedirect('/verify-email');
        $this->assertFalse(Doctor::sole()->isApproved());
        $this->get('/verification')->assertRedirect('/verify-email');
        $this->post('/verification', [])->assertRedirect('/verify-email');
        $this->actingAs(Doctor::sole()->user)->get('/verify-email')->assertOk();
        $this->delete('/logout')->assertRedirect('/');
        $this->post('/login', $data)->assertRedirect('/verification');
    }

    public function test_only_approved_doctors_are_visible_to_patients(): void
    {
        $approved = Doctor::factory()->approved()->create();
        $pending = Doctor::factory()->create();
        $this->actingAs(Patient::factory()->create()->user);
        $this->get('/doctors')->assertInertia(fn ($page) => $page
            ->has('doctors', 1)->where('doctors.0.id', $approved->id)
            ->has('earliestSlots.'.$approved->id)->missing('doctors.0.user.email'));
        $this->get('/doctors/'.$pending->id)->assertNotFound();
        $this->get('/doctors/'.$approved->id)->assertInertia(fn ($page) => $page->missing('doctor.appointments'));
    }

    public function test_existing_staff_and_admin_accounts_reach_an_authenticated_page(): void
    {
        foreach ([Role::STAFF, Role::ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($role === Role::STAFF ? '/desk' : '/admin');
            $this->get('/profile')->assertOk();
            $this->delete('/logout')->assertRedirect('/');
            $this->assertGuest();
        }
    }
}
