<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\User;
use App\Services\DoctorSchedule;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;

class PortfolioTest extends TestCase
{
    use RefreshDatabase;

    public function test_portfolio_bootstrap_is_explicit(): void
    {
        config(['app.portfolio' => false]);
        $this->expectException(\RuntimeException::class);
        $this->seed(PortfolioSeeder::class);
    }

    public function test_portfolio_has_bookable_profiles_and_no_patient_records(): void
    {
        Http::preventStrayRequests();
        config(['app.portfolio' => true, 'app.portfolio_admin' => 'owner@example.test']);
        $this->seed(PortfolioSeeder::class);
        $this->seed(PortfolioSeeder::class);
        $this->assertDatabaseCount('users', 11);
        $this->assertDatabaseCount('patients', 0);
        $this->assertDatabaseCount('appointments', 0);
        $owner = User::where('role', Role::ADMIN)->sole();
        $this->assertSame('owner@example.test', $owner->email);
        $this->assertFalse($owner->hasVerifiedEmail());
        $doctors = Doctor::forDirectory()->get();
        $this->assertCount(10, $doctors);
        $this->assertCount(10, DoctorSchedule::earliestForDirectory($doctors, today()->addDay()));
        $this->withoutVite()->get('/register')->assertInertia(fn ($page) => $page->where('portfolio', true));
    }

    public function test_registration_waits_for_portfolio_email_setup(): void
    {
        config(['app.portfolio' => true, 'mail.default' => 'log', 'services.brevo.key' => null]);
        $this->withoutVite()->get('/register')->assertInertia(fn ($p) => $p->where('registrationReady', false));
        $this->from('/register')->post('/register', [
            'first_name' => 'Demo', 'last_name' => 'Patient', 'gender' => 'male',
            'role' => 'patient', 'password' => 'testing123', 'email' => 'demo@example.test',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_portfolio_never_elevates_an_existing_account(): void
    {
        $patient = User::factory()->create(['role' => Role::PATIENT]);
        config(['app.portfolio' => true, 'app.portfolio_admin' => $patient->email]);
        $this->seed(PortfolioSeeder::class);
        $this->assertSame(Role::PATIENT, $patient->fresh()->role);
    }
}
