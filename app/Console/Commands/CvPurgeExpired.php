<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Models\FileUpload;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('cv:purge-expired')]
#[Description('Delete CV files for applications in final state older than 6 months')]
class CvPurgeExpired extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subMonths(6);

        $fileUploads = FileUpload::whereHas('applications', function ($q) use ($cutoff) {
            $q->whereIn('status', ['accepted', 'rejected', 'withdrawn'])
              ->where('updated_at', '<', $cutoff);
        })->get();

        $count = 0;
        foreach ($fileUploads as $fileUpload) {
            if (Storage::disk($fileUpload->disk)->exists($fileUpload->path)) {
                Storage::disk($fileUpload->disk)->delete($fileUpload->path);
            }
            $fileUpload->delete();
            $count++;
        }

        $this->info("Purged {$count} expired CV file(s).");
        return self::SUCCESS;
    }
}