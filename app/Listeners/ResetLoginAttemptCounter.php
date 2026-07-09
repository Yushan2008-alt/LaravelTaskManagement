<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;

class ResetLoginAttemptCounter
{
    public function handle(Login $event): void
    {
        $email = $event->user?->email;

        if ($email) {
            Cache::forget('login_attempts:' . $email);
        }
    }
}
