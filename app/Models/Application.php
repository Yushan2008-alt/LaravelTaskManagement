<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class Application extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'job_listing_id',
        'user_id',
        'status',
        'cv_file_id',
        'cover_letter',
        'cover_letter_path',
        'expected_salary',
        'availability',
        'notes',
        'applicant_notes',
        'reviewed_at',
        'shortlisted_at',
        'rejected_at',
        'accepted_at',
        'withdrawn_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'status'         => ApplicationStatus::class,
            'reviewed_at'    => 'datetime',
            'shortlisted_at' => 'datetime',
            'rejected_at'    => 'datetime',
            'accepted_at'    => 'datetime',
            'withdrawn_at'   => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('application');
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopePending($query)
    {
        return $query->where('status', ApplicationStatus::Pending);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function isPending(): bool
    {
        return $this->status === ApplicationStatus::Pending;
    }

    public function isWithdrawn(): bool
    {
        return $this->status === ApplicationStatus::Withdrawn;
    }

    public function canBeWithdrawn(): bool
    {
        return in_array($this->status, [
            ApplicationStatus::Pending,
            ApplicationStatus::Reviewing,
            ApplicationStatus::Shortlisted,
        ]);
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cvFile(): BelongsTo
    {
        return $this->belongsTo(FileUpload::class, 'cv_file_id');
    }
}