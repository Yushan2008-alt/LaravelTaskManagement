<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Requests\Auth\LoginRequest;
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
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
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

        $user->sendEmailVerificationNotification();

        AuditLog::log('register', 'Job seeker registered', $user);

        return $this->success(new UserResource($user), 'Job seeker registration successful. Please verify your email before logging in.', code: 201);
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
            'website' => $request->website,
        ]);

        $user->sendEmailVerificationNotification();

        AuditLog::log('register', 'Employer registered with company', $user);

        return $this->success(new UserResource($user->load('company')), 'Employer registration successful. Please verify your email before logging in.', code: 201);
    }

    /**
     * Email verification: verify email using signed route from notification.
     */
    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! $request->hasValidSignature()) {
            return $this->error('Invalid or expired verification link.', code: 403);
        }

        if (! hash_equals(hash('sha256', $user->getEmailForVerification()), $hash)) {
            return $this->error('Invalid verification link.', code: 403);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->success(message: 'Email already verified.');
        }

        $user->markEmailAsVerified();

        AuditLog::log('email_verified', 'Email verified', $user);

        return $this->success(message: 'Email verified successfully.');
    }

    /**
     * Resend email verification notification.
     */
    public function resendVerificationEmail(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->error('Unauthenticated.', code: 401);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->success(message: 'Email already verified.');
        }

        $user->sendEmailVerificationNotification();

        return $this->success(message: 'Verification email resent.');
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
            return $this->error('Your account has been suspended.', code: 403);
        }

        // Must verify email before login
        if (! $user->hasVerifiedEmail()) {
            return $this->error('Please verify your email address before logging in.', code: 403);
        }

        $user->update(['last_login_at' => now()]);

        // Revoke old tokens (single session) — disabled for multi-device support
        // $user->tokens()->delete();

        // ponytail: granular abilities per PRD-02 §6, not role:xxx format
        $abilities = match ($user->role->value) {
            'admin'      => ['*'],
            'company'   => ['jobs:manage-own', 'applications:review-own'],
            'job_seeker' => ['jobs:read', 'applications:own'],
            default      => ['jobs:read', 'applications:own'],
        };

        $token = $user->createToken('auth_token', $abilities)->plainTextToken;

        AuditLog::log('login', 'User logged in', $user);

        return $this->success([
            'user'  => new UserResource($user),
            'token' => $token,
        ], 'Login successful.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? $this->success(message: 'Password reset link sent to your email.')
            : $this->error('Unable to send reset link.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()->symbols()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->password = Hash::make($password);
                $user->save();
                // Revoke all existing tokens on password reset
                $user->tokens()->delete();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? $this->success(message: 'Password reset successfully.')
            : $this->error('Invalid or expired reset token.', code: 400);
    }

    public function logout(Request $request): JsonResponse
    {
        AuditLog::log('logout', 'User logged out', $request->user());

        $request->user()->currentAccessToken()->delete();

        return $this->success(message: 'Logged out successfully.');
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        AuditLog::log('logout_all', 'All sessions logged out', $request->user());

        return $this->success(message: 'All sessions logged out successfully.');
    }

    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()
            ->orderBy('last_used_at', 'desc')
            ->get(['id', 'name', 'last_used_at', 'created_at']);

        return $this->success($tokens);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('company')));
    }
}