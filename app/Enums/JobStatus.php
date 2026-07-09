<?php

namespace App\Enums;

enum JobStatus: string
{
    case Draft     = 'draft';
    case Pending   = 'pending';
    case Published = 'published';
    case Closed    = 'closed';
    case Archived  = 'archived';
    case Rejected  = 'rejected';

    public function label(): string
    {
        return match($this) {
            JobStatus::Draft     => 'Draft',
            JobStatus::Pending   => 'Pending Review',
            JobStatus::Published => 'Published',
            JobStatus::Closed    => 'Closed',
            JobStatus::Archived  => 'Archived',
            JobStatus::Rejected  => 'Rejected',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}