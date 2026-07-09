<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \App\Models\User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'role' => \App\Enums\UserRole::Admin->value,
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
        ]);

        \App\Models\User::factory()->create([
            'name' => 'Job Seeker',
            'email' => 'seeker@example.com',
            'role' => \App\Enums\UserRole::JobSeeker->value,
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
        ]);

        \App\Models\User::factory(10)->create();
    }
}
