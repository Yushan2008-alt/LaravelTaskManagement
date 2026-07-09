<?php

namespace App\Enums;

enum ExperienceLevel: string
{
    case Entry      = 'entry';
    case Junior     = 'junior';
    case Mid        = 'mid';
    case Senior     = 'senior';
    case Lead       = 'lead';
    case Executive  = 'executive';

    public function label(): string
    {
        return match($this) {
            ExperienceLevel::Entry     => 'Entry Level',
            ExperienceLevel::Junior    => 'Junior',
            ExperienceLevel::Mid       => 'Mid Level',
            ExperienceLevel::Senior    => 'Senior',
            ExperienceLevel::Lead      => 'Lead',
            ExperienceLevel::Executive => 'Executive',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}