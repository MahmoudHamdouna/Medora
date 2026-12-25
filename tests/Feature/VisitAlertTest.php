<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class VisitAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_booking_updates_and_read_receipts_are_private_to_each_recipient(): void
    {
        $doctor = Doctor::factory()->approved()->create();
        $patient = Patient::factory()->create();
        $other = Patient::factory()->create();
        $data = ['doctor_id' => $doctor->id, 'date' => today()->addDays(2)->toDateString()];
        $this->actingAs($patient->user)->post('/appointments', $data + ['time' => '09:00'])->assertSessionHasNoErrors();
        $visit = Appointment::sole();
        $alert = $patient->user->visitAlerts()->sole();
        $this->patch('/appointments/'.$visit->id, $data + [
            'expected' => $visit->starts_at->timestamp,
            'time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($other->user)->get('/notifications')
            ->assertInertia(fn ($page) => $page->has('alerts.data', 0)->where('unread_count', 0));
        $this->patch('/notifications/read/'.$alert->id)->assertNotFound();
        $this->patch('/notifications/read')->assertRedirect();
        $this->assertNull($alert->refresh()->read_at);

        $this->actingAs($patient->user)->get('/notifications')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($page) => $page->component('notifications/index')
                ->where('unread_count', 2)->has('alerts.data', 2)
                ->where('alerts.data.0.event', 'rescheduled')->where('alerts.data.1.event', 'booked')
                ->where('alerts.data.0.previous_at', $visit->starts_at->toISOString())
                ->missing('alerts.data.0.user_id'));
        $this->patch('/notifications/read/'.$alert->id)->assertRedirect();
        $readAt = $alert->refresh()->read_at;
        $this->assertNotNull($readAt);
        $this->travel(1)->minute();
        $this->patch('/notifications/read/'.$alert->id)->assertRedirect();
        $this->getJson('/notifications/unread')->assertExactJson(['count' => 1])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->patch('/notifications/read')->assertRedirect();
        $this->getJson('/notifications/unread')->assertExactJson(['count' => 0]);
        $this->assertTrue($readAt->equalTo($alert->refresh()->read_at));
        $this->actingAs($doctor->user)->getJson('/notifications/unread')->assertExactJson(['count' => 2]);
    }

    public function test_dashboard_and_inbox_share_newest_first_order_and_read_all_covers_every_page(): void
    {
        $user = Patient::factory()->create()->user;
        foreach (range(1, 16) as $number) {
            $user->visitAlerts()->create([
                'event' => 'booked', 'starts_at' => today()->addDays($number),
                'counterpart' => 'Doctor '.$number,
            ]);
        }
        $this->actingAs($user)->get('/dashboard')->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($page) => $page->has('updates', 3)->where('unread_count', 16)
                ->where('updates.0.counterpart', 'Doctor 16')->where('updates.2.counterpart', 'Doctor 14'));
        $this->get('/notifications')->assertInertia(fn ($page) => $page->has('alerts.data', 15)
            ->where('alerts.data.0.counterpart', 'Doctor 16')->where('alerts.prev_page_url', null));
        $this->get('/notifications?page=2')->assertInertia(fn ($page) => $page->has('alerts.data', 1)
            ->where('alerts.data.0.counterpart', 'Doctor 1')->where('alerts.next_page_url', null));
        $this->patch('/notifications/read')->assertRedirect();
        $this->assertSame(16, $user->visitAlerts()->whereNotNull('read_at')->count());
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('unread_count', 0));
    }

    public function test_guest_and_staff_accounts_cannot_use_patient_or_doctor_inboxes(): void
    {
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/notifications')->assertRedirect('/');
        $this->getJson('/notifications/unread')->assertUnauthorized();
        $this->patchJson('/notifications/read')->assertUnauthorized();

        foreach ([Role::ADMIN, Role::STAFF] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/dashboard')->assertForbidden();
            $this->get('/notifications')->assertForbidden();
            $this->getJson('/notifications/unread')->assertForbidden();
            $this->patchJson('/notifications/read')->assertForbidden();
        }
    }
}
