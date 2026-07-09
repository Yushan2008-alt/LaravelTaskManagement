<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PurgeUnverifiedAccounts extends Command
{
    protected $signature = 'auth:purge-unverified';
    protected $description = 'Delete unverified accounts older than 7 days';

    public function handle(): int
    {
        $count = User::whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDays(7))
            ->delete();

        $this->info("Purged {$count} unverified account(s).");
        return self::SUCCESS;
    }
}
