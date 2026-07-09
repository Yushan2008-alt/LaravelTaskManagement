<?php

namespace App\Console\Commands;

use App\Models\FileUpload;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('cv:purge-orphans')]
#[Description('Delete orphaned CV files (no associated file_uploads record or no applications)')]
class CvPurgeOrphans extends Command
{
    public function handle(): int
    {
        // Find file_uploads records with no associated applications
        $orphanUploads = FileUpload::doesntHave('applications')->get();

        $count = 0;
        foreach ($orphanUploads as $upload) {
            if (Storage::disk($upload->disk)->exists($upload->path)) {
                Storage::disk($upload->disk)->delete($upload->path);
            }
            $upload->delete();
            $count++;
        }

        $this->info("Purged {$count} orphan CV file(s).");
        return self::SUCCESS;
    }
}