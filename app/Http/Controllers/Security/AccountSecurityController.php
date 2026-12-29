<?php

namespace App\Http\Controllers\Security;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountMail;
use App\Services\PasswordRecovery;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;

use function Illuminate\Support\defer;

class AccountSecurityController extends Controller
{
    public function notice(Request $request)
    {
        return $request->user()->hasVerifiedEmail()
            ? $this->continueToAccount($request->user())
            : Inertia::render('auth/security', ['mode' => 'verify']);
    }

    public function resend(Request $request, AccountMail $mail)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->continueToAccount($request->user());
        }

        return $mail->sendCode($request->user())
            ? back()->with('account_status', 'sent')
            : back()->withErrors(['delivery' => 'unavailable']);
    }

    public function verify(Request $request, AccountMail $mail)
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            if (! $mail->matches($user, $request->code)) {
                return back()->withErrors(['code' => 'invalid']);
            }

            $changed = User::whereKey($user->id)->where('email', $user->email)
                ->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
            $mail->forgetCode($user);
            if (! $changed) {
                return back()->withErrors(['code' => 'invalid']);
            }
            event(new Verified($user->refresh()));
        }

        return $this->continueToAccount($user);
    }

    private function continueToAccount(User $user)
    {
        $intended = session()->pull('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        if ($user->role === Role::PATIENT && $path && preg_match('~^/appointments/(new|[0-9]+/reschedule)$~D', $path)) {
            $query = parse_url($intended, PHP_URL_QUERY);

            return redirect($path.($query ? '?'.$query : ''));
        }

        return match ($user->role) {
            Role::DOCTOR => $user->doctor?->isApproved() ? redirect('/appointments') : to_route('verification.show'),
            Role::PATIENT => redirect('/doctors'),
            default => to_route('profile.show'),
        };
    }

    public function forgot(Request $request, AccountMail $mail, PasswordRecovery $recovery)
    {
        $email = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];
        if (! $mail->available()) {
            return back()->withErrors(['delivery' => 'unavailable']);
        }

        // Always return the same next step, even for an unknown address.
        $request->session()->put('recovery', ['email' => $email, 'resend_at' => time() + 60]);
        defer(fn () => $recovery->send($email));

        return to_route('password.code')->with('account_status', 'requested');
    }

    public function challenge(Request $request)
    {
        $state = $request->session()->get('recovery');
        if (! $state) {
            return to_route('password.request');
        }
        if (isset($state['token'])) {
            return to_route('password.new');
        }

        return Inertia::render('auth/security', [
            'mode' => 'code',
            'address' => $state['email'],
            'retryAfter' => max(0, $state['resend_at'] - time()),
        ]);
    }

    public function confirmCode(Request $request, PasswordRecovery $recovery)
    {
        $state = $request->session()->get('recovery');
        if (! $state || isset($state['token'])) {
            return to_route('password.request');
        }

        $code = $request->input('code');
        $token = is_string($code) && preg_match('/^[0-9]{6}$/D', $code)
            ? $recovery->redeem($state['email'], $code) : null;
        if (! $token) {
            return to_route('password.code')->withErrors(['code' => 'invalid']);
        }

        $request->session()->regenerate(true);
        $request->session()->put('recovery', [
            'email' => $state['email'], 'token' => $token,
            'expires' => now()->addMinutes(PasswordRecovery::MINUTES)->timestamp,
        ]);

        return to_route('password.new');
    }

    public function newPassword(Request $request)
    {
        if (! $this->authorizedRecovery($request)) {
            return to_route('password.request')->with('account_status', 'expired');
        }

        return Inertia::render('auth/security', ['mode' => 'new']);
    }

    private function authorizedRecovery(Request $request): bool
    {
        return $request->session()->has('recovery.token')
            && $request->session()->get('recovery.expires') > now()->timestamp;
    }

    public function reset(Request $request)
    {
        // Invitations and previously issued links carry a full broker token.
        $fromLink = $request->has('token');
        if (! $fromLink && ! $this->authorizedRecovery($request)) {
            return to_route('password.request')->with('account_status', 'expired');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);
        $data += $fromLink ? $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
        ]) : [
            'email' => $request->session()->get('recovery.email'),
            'token' => $request->session()->get('recovery.token'),
        ];
        $status = DB::transaction(function () use ($data) {
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data, function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                event(new PasswordReset($user));
            });
        });

        $request->session()->forget('recovery');
        if ($status === Password::PASSWORD_RESET) {
            return to_route('login')->with('account_status', 'reset');
        }

        return $fromLink ? back()->withErrors(['token' => 'invalid'])
            : to_route('password.request')->with('account_status', 'expired');
    }

    public function change(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ]);
        $user = $request->user();
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        Password::deleteToken($user);
        $request->session()->regenerate(true);

        return back()->with('account_status', 'changed');
    }
}
