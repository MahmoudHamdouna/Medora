<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

class PasswordRecovery
{
    public const MINUTES = 10;

    public function __construct(private AccountMail $mail) {}

    public function send(string $email): void
    {
        $user = User::where('email', $email)->first();
        if (! $user) {
            return;
        }

        $key = $this->key($user);
        if (! Cache::add($key.':sent', true, 60)) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($key, Hash::make($code), now()->addMinutes(self::MINUTES));
        if (! $this->mail->sendRecoveryCode($user, $code)) {
            Cache::forget($key);
            Cache::forget($key.':sent');
        }
    }

    public function redeem(string $email, string $code): ?string
    {
        // Serialize redemption and token issuance with password and email changes.
        return DB::transaction(function () use ($email, $code) {
            $user = User::where('email', $email)->lockForUpdate()->first();
            if (! $user) {
                return null;
            }

            $key = $this->key($user);
            $attempts = $key.':attempts';
            $hash = Cache::get($key);
            if (! $hash || RateLimiter::tooManyAttempts($attempts, 5)) {
                return null;
            }

            if (! Hash::check($code, $hash)) {
                RateLimiter::hit($attempts, self::MINUTES * 60);

                return null;
            }

            Cache::forget($key);
            RateLimiter::clear($attempts);

            // Only the server-side session receives the broker credential.
            return Password::createToken($user);
        });
    }

    private function key(User $user): string
    {
        // Any password or address change invalidates outstanding codes.
        return 'recover:'.$user->id.':'.hash('sha256', $user->email.'|'.$user->getAuthPassword());
    }
}
