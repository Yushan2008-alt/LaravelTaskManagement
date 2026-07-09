<?php

namespace App\Enums;

enum JobType: string
{
    case FullTime   = 'full_time';
    case PartTime   = 'part_time';
    case Contract   = 'contract';
    case Freelance  = 'freelance';
    case Internship = 'internship';
    case Remote     = 'remote';

    public function label(): string
    {
        return match($this) {
            JobType::FullTime   => 'Full Time',
            JobType::PartTime   => 'Part Time',
            JobType::Contract   => 'Contract',
            JobType::Freelance  => 'Freelance',
            JobType::Internship => 'Internship',
            JobType::Remote     => 'Remote',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}