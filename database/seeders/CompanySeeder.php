<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $employer = User::where('email', 'employer@taskmanagement.test')->first();

        if (! $employer) {
            $this->command->warn('Employer user not found. Run RoleSeeder first.');
            return;
        }

        Company::updateOrCreate(
            ['user_id' => $employer->id],
            [
                'name'         => 'TechCorp Indonesia',
                'description'  => 'A leading technology company providing innovative software solutions across Southeast Asia.',
                'industry'     => 'Information Technology',
                'website'      => 'https://techcorp.example.com',
                'email'        => 'hr@techcorp.example.com',
                'phone'        => '+6221-555-0100',
                'location'     => 'Jl. Sudirman No. 123, Jakarta',
                'city'         => 'Jakarta',
                'country'      => 'Indonesia',
                'founded_year' => 2010,
                'company_size' => '201-500',
                'is_verified'  => true,
                'verified_at'  => now(),
            ]
        );

        $this->command->info('✅ Demo company seeded and verified.');
    }
}