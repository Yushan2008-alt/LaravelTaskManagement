<?php

namespace App\Services;

use App\Models\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CvUploadService
{
    private array $allowedMimes = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function store(UploadedFile $file, int $userId): FileUpload
    {
        $this->assertRealMimeType($file);

        $uuid     = Str::uuid()->toString();
        $ext      = $file->extension();
        $filename = "{$uuid}.{$ext}";
        $path     = date('Y/m') . '/' . $filename;

        Storage::disk('cv_storage')->putFileAs(dirname($path), $file, $filename);

        return FileUpload::create([
            'user_id'           => $userId,
            'disk'              => 'cv_storage',
            'path'              => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type'         => $file->getMimeType(),
            'size'              => $file->getSize(),
            'checksum'          => hash_file('sha256', $file->getRealPath()),
        ]);
    }

    private function assertRealMimeType(UploadedFile $file): void
    {
        $finfo    = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = $finfo->file($file->getRealPath());

        if (!in_array($realMime, $this->allowedMimes, true)) {
            throw new InvalidArgumentException("Invalid file type: {$realMime}");
        }
    }
}
