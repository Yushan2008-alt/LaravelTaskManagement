<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\StoreCompanyRequest;
use App\Http\Requests\Auth\StoreJobSeekerRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a new job seeker account.
     * Role is set server-side — never from client input.
     */
    public function registerJobSeeker(StoreJobSeekerRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role'     => UserRole::JobSeeker,
            'phone'    => $request->phone,
        ]);

        $token = $user->createToken('auth_token', ['role:job_seeker'])->plainTextToken;

        AuditLog::log('register', 'Job seeker registered', $user);

        return response()->json([
            'message' => 'Job seeker registration successful.',
            'data'    => new UserResource($user),
            'token'   => $token,
        ], 201);
    }

    /**
     * Register a new employer account.
     * Creates a company record automatically.
     * Role is set server-side — never from client input.
     */
    public function registerCompany(StoreCompanyRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role'     => UserRole::Company,
            'phone'    => $request->phone,
        ]);

        // Auto-create company for employer
        Company::create([
            'user_id' => $user->id,
            'name'    => $request->company_name,
        ]);

        $token = $user->createToken('auth_token', ['role:company'])->plainTextToken;

        AuditLog::log('register', 'Employer registered with company', $user);

        return response()->json([
            'message' => 'Employer registration successful.',
            'data'    => new UserResource($user->load('company')),
            'token'   => $token,
        ], 201);
    }

    /**
     * Legacy single register (admin only — does not set role from input).
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role'     => UserRole::JobSeeker, // safe default
            'phone'    => $request->phone,
        ]);

        $token = $user->createToken('auth_token', ['role:job_seeker'])->plainTextToken;

        AuditLog::log('register', 'User registered (legacy)', $user);

        return response()->json([
            'message' => 'Registration successful.',
            'data'    => new UserResource($user),
            'token'   => $token,
        ], 201);
    }

    /**
     * Email verification: verify email using signed route from notification.
     */
    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->json(['message' => 'Invalid verification link.'], 403);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }

        $user->markEmailAsVerified();

        AuditLog::log('email_verified', 'Email verified', $user);

        return response()->json(['message' => 'Email verified successfully.']);
    }

    /**
     * Resend email verification notification.
     */
    public function resendVerificationEmail(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification email resent.']);
    }

    /**
     * Login with rate limiting (5 attempts per minute per email+IP).
     * Requires email to be verified.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account has been suspended.'], 403);
        }

        // Must verify email before login
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Please verify your email address before logging in.',
            ], 403);
        }

        $user->update(['last_login_at' => now()]);

        // Revoke old tokens (single session)
        $user->tokens()->delete();

        // Assign abilities based on role
        $abilities = match ($user->role->value) {
            'admin'      => ['role:admin'],
            'company'   => ['role:company'],
            'job_seeker' => ['role:job_seeker'],
            default      => ['role:job_seeker'],
        };

        $token = $user->createToken('auth_token', $abilities)->plainTextToken;

        AuditLog::log('login', 'User logged in', $user);

        return response()->json([
            'message' => 'Login successful.',
            'data'    => new UserResource($user),
            'token'   => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        AuditLog::log('logout', 'User logged out', $request->user());

        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load('company')),
        ]);
    }
}