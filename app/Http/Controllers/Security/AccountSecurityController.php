<?php

namespace App\Http\Controllers\Security;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountMail;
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

    public function forgot(Request $request, AccountMail $mail)
    {
        $email = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];
        if (! $mail->available()) {
            return back()->withErrors(['delivery' => 'unavailable']);
        }

        // Keep both the response and the HTTP timing independent of account existence.
        defer(fn () => $mail->sendLink($email));

        return back()->with('account_status', 'requested');
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);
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

        return $status === Password::PASSWORD_RESET
            ? to_route('login')->with('account_status', 'reset')
            : back()->withErrors(['token' => 'invalid']);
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
