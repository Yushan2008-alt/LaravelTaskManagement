<?php

namespace App\Enums;

enum UserRole: string
{
    case JobSeeker = 'job_seeker';
    case Company   = 'company';
    case Admin     = 'admin';

    public function label(): string
    {
        return match($this) {
            UserRole::JobSeeker => 'Job Seeker',
            UserRole::Company   => 'Company',
            UserRole::Admin     => 'Admin',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function default(): UserRole
    {
        return UserRole::JobSeeker;
    }
}