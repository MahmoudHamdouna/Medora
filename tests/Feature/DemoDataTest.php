<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicalRecord;
use App\Models\Doctor;
use App\Models\DoctorApplication;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(today()->setTime(12, 0));
        Storage::fake('local');
        Storage::fake('credentials');
    }

    public function test_demo_populates_all_roles_with_working_schedules_and_private_records(): void
    {
        $this->seed();
        $this->assertDatabaseCount('users', 45);
        $this->assertDatabaseCount('organizations', 2);
        $this->assertDatabaseCount('clinics', 4);
        $this->assertDatabaseCount('patients', 24);
        $this->assertDatabaseCount('doctors', 14);
        $this->assertSame(12, Doctor::approved()->count());
        $this->assertDatabaseCount('appointments', 216);
        $this->assertSame(84, Appointment::where('status', 'completed')->count());
        $this->assertSame(12, Appointment::where('status', 'cancelled')->count());
        $this->assertSame(84, ClinicalRecord::whereNotNull('published_at')->count());
        $this->assertSame(12, ClinicalRecord::whereNull('published_at')->count());
        $this->assertDatabaseHas('doctor_applications', ['status' => 'pending']);
        $this->assertDatabaseHas('doctor_applications', ['status' => 'rejected']);
        $this->assertDatabaseHas('visit_alerts', ['event' => 'rescheduled']);
        $this->assertDatabaseHas('clinic_events', ['action' => 'arrive']);

        $files = Storage::disk('credentials')->allFiles();
        $this->assertCount(28, $files);
        $this->assertStringStartsWith('%PDF-', Crypt::decryptString(Storage::disk('credentials')->get($files[0])));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $users = User::all()->keyBy('email');
        $this->actingAs($users['admin@demo.medora.test'])->get('/admin')->assertOk();
        $this->actingAs($users['manager@demo.medora.test'])->get('/desk')->assertInertia(fn ($page) => $page
            ->where('manager', true)->has('branches', 2)->has('team', 2));
        $this->actingAs($users['reception@demo.medora.test'])->get('/desk')->assertInertia(fn ($page) => $page
            ->where('manager', false)->has('branches', 1)->has('team', 0));
        $this->actingAs($users['doctor@demo.medora.test'])->get('/appointments')->assertOk();
        $this->actingAs($users['patient@demo.medora.test'])->get('/dashboard')->assertOk();
        $this->get('/')->assertInertia(fn ($page) => $page->has('availableDoctors', 3)
            ->has('availableDoctors.0.slot.time')->missing('availableDoctors.0.email'));
        $this->get('/notifications')->assertOk();
        $this->get('/records')->assertOk();
        $this->get('/doctors')->assertInertia(fn ($page) => $page->has('doctors', 12)->has('earliestSlots', 12));
        $this->seed();
        $this->assertDatabaseCount('appointments', 216);
        $this->assertEqualsCanonicalizing($files, Storage::disk('credentials')->allFiles());
    }

    public function test_nonempty_installations_are_left_alone(): void
    {
        Organization::create(['name' => 'Existing network']);
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('organizations', 1);
        $this->assertSame([], Storage::disk('credentials')->allFiles());
    }

    public function test_production_cannot_seed_demo_accounts(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Demo data is restricted');
        (new DatabaseSeeder)->run();
    }

    public function test_failed_import_rolls_back_accounts_and_private_files(): void
    {
        Event::listen('eloquent.creating: '.DoctorApplication::class, function () {
            throw new RuntimeException('Simulated application failure');
        });

        try {
            $this->seed();
            $this->fail('Expected the import to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated application failure', $e->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('organizations', 0);
        $this->assertSame([], Storage::disk('credentials')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_local_demo_creates_unique_private_logins_once(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->travelTo(today()->setTime(7, 0));
        $this->seed();
        $this->assertSame(0, ClinicalRecord::whereNull('published_at')->count());
        $disk = Storage::disk('local');
        $paths = $disk->files('private');
        $this->assertCount(1, $paths);
        $rows = array_slice(preg_split('/\R/u', trim($disk->get($paths[0]))), 2);
        $passwords = array_map(fn ($row) => explode(' | ', $row)[1], $rows);
        $this->assertCount(45, array_unique($passwords));
        [$email, $password] = explode(' | ', $rows[0]);
        $this->assertTrue(Hash::check($password, User::where('email', $email)->sole()->password));
        $this->seed();
        $this->assertSame($paths, $disk->files('private'));
    }
}
