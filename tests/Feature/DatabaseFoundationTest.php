<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function book(Doctor $doctor, Patient $patient): Appointment
    {
        return Appointment::create([
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'starts_at' => today()->addDay()->setTime(9, 0),
            'status' => AppointmentStatus::SCHEDULED,
        ]);
    }

    public function test_only_approved_doctors_are_listed_and_bookable(): void
    {
        $approved = Doctor::factory()->approved()->create();
        $pending = Doctor::factory()->create();

        $this->assertSame([$approved->id], Doctor::forDirectory()->pluck('id')->all());
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('admin.unapproved'));
        $this->book($pending, Patient::factory()->create());
    }

    public function test_default_slot_is_thirty_minutes_and_cannot_be_booked_twice(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $visit = $this->book($doctor, $patient)->refresh();

        $this->assertTrue($visit->starts_at->copy()->addMinutes(30)->equalTo($visit->finishes_at));
        foreach ([$doctor->user_id, $patient->user_id] as $recipient) {
            $this->assertDatabaseHas('visit_alerts', ['user_id' => $recipient, 'event' => 'booked']);
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('admin.conflict'));
        $this->book($doctor, Patient::factory()->create());
    }

    public function test_cancelling_clears_consent_and_releases_the_slot(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $visit = $this->book($doctor, Patient::factory()->create());
        $visit->forceFill(['shared_at' => now()])->save();
        $this->assertNotNull($visit->refresh()->shared_at);

        $visit->update(['status' => AppointmentStatus::CANCELLED]);
        $this->assertNull($visit->refresh()->shared_at);
        $replacement = $this->book($doctor, Patient::factory()->create());
        $this->assertTrue($replacement->starts_at->equalTo($visit->starts_at));
    }

    public function test_only_staff_can_join_a_clinic_as_receptionists(): void
    {
        $clinic = Organization::create(['name' => 'Network'])->clinics()->create(['name' => 'Clinic']);
        $staff = User::factory()->create(['role' => Role::STAFF]);
        $clinic->memberships()->create(['user_id' => $staff->id, 'role' => 'reception']);
        $this->assertTrue($clinic->memberships()->where('user_id', $staff->id)->exists());

        $this->expectException(ValidationException::class);
        $clinic->memberships()->create(['user_id' => Patient::factory()->create()->user_id, 'role' => 'reception']);
    }

    public function test_database_rejects_unrelated_doctor_and_clinic_even_without_model_events(): void
    {
        $clinic = Organization::create(['name' => 'Network'])->clinics()->create(['name' => 'Clinic']);
        $doctor = Doctor::factory()->approved()->create();
        $other = Doctor::factory()->approved()->create();
        $clinic->doctors()->attach($doctor);
        $row = [
            'clinic_id' => $clinic->id,
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => now(),
            'status' => 'scheduled',
        ];

        DB::table('appointments')->insert(['doctor_id' => $doctor->id] + $row);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY');
        DB::table('appointments')->insert(['doctor_id' => $other->id] + $row);
    }
}
