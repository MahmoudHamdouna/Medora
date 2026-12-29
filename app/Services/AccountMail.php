<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Throwable;

class AccountMail
{
    public function available(): bool
    {
        return (filled(config('services.brevo.key')) && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
                && ! str_ends_with(config('mail.from.address'), '.test') && config('mail.from.address') !== 'hello@example.com')
            || (app()->environment('local', 'testing') && in_array(config('mail.default'), ['smtp', 'array'], true));
    }

    public function sendCode(User $user): bool
    {
        if ($user->hasVerifiedEmail() || ! $this->available()) {
            return false;
        }

        $key = $this->codeKey($user);
        if (! Cache::add($key.':sent', true, 60)) {
            return Cache::has($key);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($key, Hash::make($code), now()->addMinutes(10));
        if ($this->deliver($user, 'verify', $code)) {
            return true;
        }

        $this->forgetCode($user);

        return false;
    }

    public function matches(User $user, string $code): bool
    {
        $hash = Cache::get($this->codeKey($user));

        return $hash && Hash::check($code, $hash);
    }

    public function forgetCode(User $user): void
    {
        Cache::forget($this->codeKey($user));
        Cache::forget($this->codeKey($user).':sent');
    }

    private function codeKey(User $user): string
    {
        return 'verify-email:'.$user->id.':'.hash('sha256', $user->email);
    }

    public function sendRecoveryCode(User $user, string $code): bool
    {
        return $this->available() && $this->deliver($user, 'reset', $code);
    }

    public function sendLink(string $email): bool
    {
        if (! $this->available()) {
            return false;
        }

        $result = Password::sendResetLink(['email' => $email], function (User $user, string $token) {
            if ($user->role !== Role::STAFF || $user->hasVerifiedEmail()) {
                return 'invalid_invitation';
            }
            // Fragments stay in the browser rather than appearing in HTTP request logs.
            $url = rtrim(config('app.url'), '/').'/reset-password#'.http_build_query([
                'token' => $token, 'email' => $user->email, 'invite' => 1,
            ]);

            if (! $this->deliver($user, 'invite', $url)) {
                Password::deleteToken($user);

                return 'delivery_failed';
            }

            return Password::RESET_LINK_SENT;
        });

        return $result === Password::RESET_LINK_SENT;
    }

    private function deliver(User $user, string $kind, string $action): bool
    {
        if (config('app.portfolio') && str_ends_with(strtolower($user->email), '.test')) {
            return false;
        }

        $ar = request()->cookie('dw_language') !== 'en';
        $subject = match ($kind) {
            'verify' => $ar ? 'تأكيد بريدك الإلكتروني' : 'Verify your email',
            'invite' => $ar ? 'دعوتك للانضمام إلى فريق العيادة' : 'Your invitation to the clinic team',
            'reset' => $ar ? 'رمز استعادة كلمة المرور' : 'Your password reset code',
        };
        $html = view('mail.account', compact('kind', 'action', 'ar', 'subject'))->render();
        $subject .= ' · Medora';

        try {
            if (filled(config('services.brevo.key'))) {
                $response = Http::withHeaders(['api-key' => config('services.brevo.key')])
                    ->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(10)
                    ->post('https://api.brevo.com/v3/smtp/email', [
                        'sender' => ['name' => 'Medora', 'email' => config('mail.from.address')],
                        'to' => [['email' => $user->email]],
                        'subject' => $subject,
                        'htmlContent' => $html,
                    ]);
                if ($response->successful()) {
                    return true;
                }
            } elseif (app()->environment('local', 'testing')) {
                Mail::html($html, fn ($message) => $message->to($user->email)->subject($subject));

                return true;
            }
        } catch (Throwable) {
            // Provider responses and request details can contain private links.
        }
        Log::warning('Account mail delivery failed', ['kind' => $kind]);

        return false;
    }
}
