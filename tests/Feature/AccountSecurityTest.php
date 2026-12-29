<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Services\AccountMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.brevo.key' => 'fake', 'mail.from.address' => 'sender@example.com']);
        Http::preventStrayRequests();
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'demo'], 201)]);
    }

    public function test_unverified_patient_must_confirm_before_booking(): void
    {
        $user = Patient::factory()->create()->user;
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->post('/appointments')->assertRedirect('/verify-email');
        $this->get('/verify-email')->assertOk();
        $this->from('/verify-email')->post('/verify-email/resend')->assertSessionHas('account_status', 'sent');
        $this->post('/verify-email/resend');
        Http::assertSentCount(1);
        $html = Http::recorded()->first()[0]['htmlContent'];
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertSame(1, preg_match('/>([0-9]{6})<\/div>/', $html, $matches));
        $this->post('/verify-email', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/verify-email', ['code' => $matches[1]])->assertRedirect('/doctors');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->post('/appointments', [])->assertSessionHasErrors('doctor_id');
    }

    public function test_doctor_verification_expires_and_cannot_transfer_to_another_address(): void
    {
        $user = Doctor::factory()->create()->user;
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->post('/verification')->assertRedirect('/verify-email');
        $this->withUnencryptedCookie('dw_language', 'en')->post('/verify-email/resend');
        $html = Http::recorded()->first()[0]['htmlContent'];
        $this->assertStringContainsString('Verify your email', $html);
        preg_match('/>([0-9]{6})<\/div>/', $html, $matches);
        $this->travel(11)->minutes();
        $this->post('/verify-email', ['code' => $matches[1]])->assertSessionHasErrors('code');
        $this->post('/verify-email/resend');
        preg_match('/>([0-9]{6})<\/div>/', Http::recorded()->last()[0]['htmlContent'], $matches);
        $user->update(['email' => 'another@example.test']);
        $this->post('/verify-email', ['code' => $matches[1]])->assertSessionHasErrors('code');
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    private function requestRecovery(string $email): string
    {
        $this->withoutDefer();
        $this->post('/forgot-password', compact('email'))->assertRedirect('/forgot-password/code');
        $html = Http::recorded()->last()[0]['htmlContent'];
        $this->assertStringNotContainsString('reset-password#', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertSame(1, preg_match('/>([0-9]{6})<\/div>/', $html, $match));

        return $match[1];
    }

    public function test_reset_is_private_single_use_and_bound_to_the_verified_session(): void
    {
        $user = Patient::factory()->create()->user;
        $this->withoutDefer();
        $this->post('/forgot-password', ['email' => 'absent@example.test'])
            ->assertRedirect('/forgot-password/code')->assertSessionHas('account_status', 'requested');
        $this->post('/forgot-password/code', ['code' => '000000'])->assertSessionHasErrors('code');
        Http::assertNothingSent();
        $code = $this->requestRecovery($user->email);
        $this->get('/forgot-password/code')->assertInertia(fn ($p) => $p->where('mode', 'code')->where('address', $user->email));
        $payload = ['password' => 'Changed1234', 'password_confirmation' => 'Changed1234'];
        $this->post('/reset-password', $payload)->assertRedirect('/forgot-password');
        $this->post('/forgot-password/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/forgot-password/code', compact('code'))->assertRedirect('/forgot-password/new');
        $this->get('/forgot-password/new')->assertInertia(fn ($p) => $p->where('mode', 'new')->missing('token'));
        $this->from('/forgot-password/new')->post('/reset-password', ['password_confirmation' => 'oops'] + $payload)
            ->assertSessionHasErrors('password');
        $this->post('/reset-password', $payload + ['email' => 'other@example.test'])->assertRedirect('/login')
            ->assertSessionMissing('recovery')->assertSessionHas('account_status', 'reset');
        $this->assertTrue(Hash::check('Changed1234', $user->fresh()->password));
        $this->post('/reset-password', $payload)->assertRedirect('/forgot-password');
        $this->post('/forgot-password/code', compact('code'))->assertRedirect('/forgot-password');
    }

    public function test_code_expiry_resend_and_invalid_attempts(): void
    {
        $user = Patient::factory()->create()->user;
        $this->withUnencryptedCookie('dw_language', 'en');
        $code = $this->requestRecovery($user->email);
        $this->assertStringContainsString('Your password reset code', Http::recorded()->last()[0]['htmlContent']);
        $this->requestRecovery($user->email);
        Http::assertSentCount(1);
        $this->travel(11)->minutes();
        $this->post('/forgot-password/code', compact('code'))->assertSessionHasErrors('code');
        $next = $this->requestRecovery($user->email);
        Http::assertSentCount(2);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password/code', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post('/forgot-password/code', ['code' => $next])->assertSessionHasErrors('code');
        $this->get('/forgot-password/new')->assertRedirect('/forgot-password');
    }

    public function test_redeemed_code_cannot_be_reused_and_the_reset_window_expires(): void
    {
        $user = Patient::factory()->create()->user;
        $code = $this->requestRecovery($user->email);
        $this->post('/forgot-password/code', compact('code'))->assertRedirect('/forgot-password/new');
        $this->assertNull(app(\App\Services\PasswordRecovery::class)->redeem($user->email, $code));
        $this->travel(11)->minutes();
        $this->post('/reset-password', ['password' => 'Changed1234', 'password_confirmation' => 'Changed1234'])
            ->assertRedirect('/forgot-password')->assertSessionHas('account_status', 'expired');
    }

    public function test_invitation_activates_staff_and_password_change_invalidates_links(): void
    {
        $user = User::factory()->create(['role' => Role::STAFF, 'email_verified_at' => null]);
        $this->assertTrue(app(AccountMail::class)->sendLink($user->email));
        $html = html_entity_decode(Http::recorded()->first()[0]['htmlContent']);
        $this->assertStringContainsString('invite=1', $html);
        preg_match('/reset-password#([^"]+)/', $html, $match);
        parse_str($match[1], $payload);
        $payload['password'] = $payload['password_confirmation'] = 'NewTeam1234';
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $token = Password::createToken($user);
        $new = ['password' => 'NewChoice123', 'password_confirmation' => 'NewChoice123'];
        $this->actingAs($user)->put('/profile/password', $new + ['current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->put('/profile/password', $new + ['current_password' => 'NewTeam1234'])
            ->assertSessionHas('account_status', 'changed');
        $this->assertFalse(Password::tokenExists($user, $token));
        $this->assertTrue(Hash::check('NewChoice123', $user->fresh()->password));
    }

    public function test_profile_email_change_needs_the_password_and_revokes_old_links(): void
    {
        $user = Patient::factory()->create()->user;
        $token = Password::createToken($user);
        $old = $user->email;
        $data = ['name' => $user->name, 'gender' => $user->gender, 'email' => 'updated@example.test'];
        $this->actingAs($user)->post('/profile', $data)->assertSessionHasErrors('current_password');
        $this->assertSame($old, $user->fresh()->email);
        $user->forceFill(['password' => 'OldPassword123'])->save();
        $this->post('/profile', $data + ['current_password' => 'OldPassword123'])->assertRedirect('/verify-email');
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('password_resets', ['email' => $old]);
        $this->assertFalse(Password::tokenExists($user, $token));
        Http::assertSentCount(1);
    }

    public function test_external_password_change_ends_the_previous_session(): void
    {
        $user = Patient::factory()->create()->user;
        $user->forceFill(['password' => 'InitialPassword9'])->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'InitialPassword9']);
        $this->get('/profile')->assertOk();
        $user->forceFill(['password' => 'AnotherPassword10'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/profile')->assertRedirect();
        $this->assertGuest();
    }

    public function test_staff_creation_does_not_require_an_admin_chosen_password(): void
    {
        $this->actingAs(User::factory()->create());
        Livewire::test(CreateUser::class)->fillForm([
            'name' => 'Clinic staff', 'email' => 'staff@example.test', 'role' => 'staff', 'gender' => 'female',
        ])->call('create')->assertHasNoFormErrors();
        $staff = User::where('email', 'staff@example.test')->sole();
        $this->assertFalse($staff->hasVerifiedEmail());
        $this->assertNotEmpty($staff->password);
        Http::assertSent(fn ($request) => $request['to'][0]['email'] === $staff->email
            && str_contains($request['htmlContent'], 'invite=1'));
    }
}
