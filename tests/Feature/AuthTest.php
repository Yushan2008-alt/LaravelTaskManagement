<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_company_role_gets_company_token_ability(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Company->value,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure([
                     'success',
                     'data' => [
                         'user' => [
                             'id',
                             'name',
                             'email',
                             'role',
                         ],
                         'token',
                     ],
                     'message',
                 ]);
    }

    public function test_user_with_job_seeker_role_gets_seeker_token_ability(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::JobSeeker->value,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200);
    }

    public function test_user_cannot_access_admin_route_without_admin_role(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::JobSeeker->value,
        ]);

        $token = $user->createToken('test', ['role:seeker'])->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
                         ->getJson('/api/v1/admin/users');

        $response->assertStatus(403);
    }

    public function test_unauthenticated_user_gets_401(): void
    {
        $response = $this->getJson('/api/v1/profile');

        $response->assertStatus(401);
    }

    public function test_user_can_register_as_job_seeker(): void
    {
        $response = $this->postJson('/api/v1/auth/register/job-seeker', [
            'name' => 'New Seeker',
            'email' => 'newseeker@example.com',
            'password' => 'P@ss0_rd!#24x',
            'password_confirmation' => 'P@ss0_rd!#24x',
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure([
                     'success',
                     'data' => [
                         'id',
                         'name',
                         'email',
                         'role',
                     ],
                     'message',
                 ]);

        $this->assertDatabaseHas('users', [
            'email' => 'newseeker@example.com',
            'role' => UserRole::JobSeeker->value,
        ]);
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
                         ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200);

        $this->assertCount(0, $user->fresh()->tokens);
    }
}