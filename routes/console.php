<?php

use App\Console\Commands\CvPurgeExpired;
use App\Console\Commands\CvPurgeOrphans;
use App\Console\Commands\PurgeUnverifiedAccounts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purge unverified accounts older than 7 days
Schedule::command(PurgeUnverifiedAccounts::class)->daily();

// Purge expired CVs (final state > 6 months)
Schedule::command(CvPurgeExpired::class)->daily();

// Purge orphan CV files
Schedule::command(CvPurgeOrphans::class)->daily();

// Clean activity log (retention 365 days)
Schedule::command('activitylog:clean')->daily();