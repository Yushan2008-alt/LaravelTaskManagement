<?php

namespace App\Models;

use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\ExperienceLevel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class JobListing extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

protected $fillable = [
        'company_id',
        'category_id',
        'user_id',
        'title',
        'slug',
        'description',
        'requirements',
        'responsibilities',
        'benefits',
        'job_type',
        'experience_level',
        'status',
        'location',
        'city',
        'country',
        'is_remote',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_period',
        'is_salary_visible',
        'deadline_at',
        'views_count',
        'applications_count',
        'is_featured',
        'is_urgent',
        'tags',
        'published_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_remote'         => 'boolean',
            'is_salary_visible' => 'boolean',
            'is_featured'       => 'boolean',
            'is_urgent'         => 'boolean',
            'salary_min'        => 'integer',
            'salary_max'        => 'integer',
            'views_count'       => 'integer',
            'applications_count'=> 'integer',
            'deadline_at'       => 'date',
            'published_at'      => 'datetime',
            'tags'              => 'array',
            'status'            => JobStatus::class,
            'job_type'          => JobType::class,
            'experience_level'  => ExperienceLevel::class,
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (JobListing $job) {
            if (empty($job->slug)) {
                $job->slug = Str::slug($job->title) . '-' . Str::random(6);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'title', 'rejection_reason'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('job');
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopePublished($query)
    {
        return $query->where('status', JobStatus::Published);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeActive($query)
    {
        return $query->where('status', JobStatus::Published)
                     ->where(function ($q) {
                         $q->whereNull('deadline_at')
                           ->orWhere('deadline_at', '>=', now());
                     });
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function isPublished(): bool
    {
        return $this->status === JobStatus::Published;
    }

    public function isExpired(): bool
    {
        return $this->deadline_at && $this->deadline_at->isPast();
    }

    public function incrementViews(): void
    {
        $this->increment('views_count');
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}