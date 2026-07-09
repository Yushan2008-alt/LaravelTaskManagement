<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\SuspiciousLoginAttempt;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Cache;

class SendSuspiciousLoginNotification
{
    public function handle(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;

        if (! $email) {
            return;
        }

        // ponytail: per-email counter in cache, reset on success
        $cacheKey = 'login_attempts:' . $email;
        $attempts = (int) Cache::get($cacheKey, 0) + 1;
        Cache::put($cacheKey, $attempts, now()->addDay());

        if ($attempts >= 5) {
            $user = User::where('email', $email)->first();

            if ($user) {
                $user->notify(new SuspiciousLoginAttempt($attempts, request()->ip() ?? 'unknown'));
                Cache::forget($cacheKey);
            }
        }
    }
}
