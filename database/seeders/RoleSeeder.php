<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Admin user
        User::updateOrCreate(
            ['email' => 'admin@taskmanagement.test'],
            [
                'name'              => 'System Admin',
                'password'          => Hash::make('password'),
                'role'              => UserRole::Admin,
                'is_active'         => true,
                'email_verified_at' => now(),
            ]
        );

        // Employer user
        User::updateOrCreate(
            ['email' => 'employer@taskmanagement.test'],
            [
                'name'              => 'Demo Employer',
                'password'          => Hash::make('password'),
                'role'              => UserRole::Company,
                'is_active'         => true,
                'email_verified_at' => now(),
            ]
        );

        // Job seeker user
        User::updateOrCreate(
            ['email' => 'jobseeker@taskmanagement.test'],
            [
                'name'              => 'Demo Job Seeker',
                'password'          => Hash::make('password'),
                'role'              => UserRole::JobSeeker,
                'is_active'         => true,
                'email_verified_at' => now(),
            ]
        );

        $this->command->info('✅ Users seeded: admin, employer, jobseeker (password: password)');
    }
}