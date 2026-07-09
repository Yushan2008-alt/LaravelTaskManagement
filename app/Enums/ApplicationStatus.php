<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Pending    = 'pending';
    case Reviewing  = 'reviewing';
    case Shortlisted = 'shortlisted';
    case Rejected   = 'rejected';
    case Accepted   = 'accepted';
    case Withdrawn  = 'withdrawn';

    public function label(): string
    {
        return match($this) {
            ApplicationStatus::Pending     => 'Pending',
            ApplicationStatus::Reviewing   => 'Reviewing',
            ApplicationStatus::Shortlisted => 'Shortlisted',
            ApplicationStatus::Rejected    => 'Rejected',
            ApplicationStatus::Accepted    => 'Accepted',
            ApplicationStatus::Withdrawn   => 'Withdrawn',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}