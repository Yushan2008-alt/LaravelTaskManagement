<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileUpload extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'disk',
        'path',
        'original_filename',
        'mime_type',
        'size',
        'checksum',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}