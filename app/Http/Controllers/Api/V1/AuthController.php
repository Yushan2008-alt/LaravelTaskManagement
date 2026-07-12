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
use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'Job Portal API',
    version: '1.0.0',
    description: 'Laravel REST API for Job Portal - Companies, Job Seekers, Admins'
)]
#[OA\Server(url: L5_SWAGGER_CONST_HOST, description: 'API Server')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT'
)]
class AuthController extends Controller
{
    /**
     * Register a new job seeker account.
     * Role is set server-side — never from client input.
     */
    #[OA\Post(
        path: '/api/v1/auth/register/job-seeker',
        summary: 'Register a new job seeker',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                    new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Registration successful'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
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
    #[OA\Post(
        path: '/api/v1/auth/register/company',
        summary: 'Register a new employer with company',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password', 'password_confirmation', 'company_name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                    new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true),
                    new OA\Property(property: 'company_name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'website', type: 'string', format: 'uri', maxLength: 255, nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Registration successful'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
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
    #[OA\Get(
        path: '/api/v1/auth/email/verify/{id}/{hash}',
        summary: 'Verify email address',
        tags: ['Authentication'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'hash', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Email verified successfully'),
            new OA\Response(response: 403, description: 'Invalid or expired verification link'),
        ]
    )]
    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! $request->hasValidSignature()) {
            return $this->error('Invalid or expired verification link.', code: 403);
        }

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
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
     * Public endpoint — no token required (user can't login until email is verified).
     */
    #[OA\Post(
        path: '/api/v1/auth/email/resend',
        summary: 'Resend email verification',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'user@example.com'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Verification email resent'),
            new OA\Response(response: 404, description: 'User not found'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 429, description: 'Too many requests'),
        ]
    )]
    public function resendVerificationEmail(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return $this->error('No user found with that email address.', code: 404);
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
    #[OA\Post(
        path: '/api/v1/auth/login',
        summary: 'Login user',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Login successful',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'object',
                            properties: [
                                new OA\Property(property: 'user', ref: '#/components/schemas/UserResource'),
                                new OA\Property(property: 'token', type: 'string', example: '1|abcdefghijklmnopqrstuvwxyz'),
                            ]
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Login successful.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Invalid credentials'),
            new OA\Response(response: 403, description: 'Email not verified or account suspended'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 429, description: 'Too many attempts'),
        ]
    )]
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

        // PRD-02: token expiry — admin 1 day, others 7 days
        $expiresAt = match ($user->role->value) {
            'admin' => now()->addDay(),
            default => now()->addDays(7),
        };

        $token = $user->createToken('auth_token', $abilities, $expiresAt)->plainTextToken;

        AuditLog::log('login', 'User logged in', $user);

        return $this->success([
            'user'  => new UserResource($user),
            'token' => $token,
        ], 'Login successful.');
    }

    /**
     * Send password reset link.
     */
    #[OA\Post(
        path: '/api/v1/auth/forgot-password',
        summary: 'Request password reset',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Reset link sent'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 429, description: 'Too many requests'),
        ]
    )]
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? $this->success(message: 'Password reset link sent to your email.')
            : $this->error('Unable to send reset link.');
    }

    /**
     * Reset password.
     */
    #[OA\Post(
        path: '/api/v1/auth/reset-password',
        summary: 'Reset password',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token', 'email', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'token', type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Password reset successfully'),
            new OA\Response(response: 400, description: 'Invalid or expired token'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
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

    /**
     * Logout from all devices.
     */
    #[OA\Post(
        path: '/api/v1/auth/logout-all',
        summary: 'Logout from all devices',
        tags: ['Authentication'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'All sessions logged out'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        AuditLog::log('logout_all', 'All sessions logged out', $request->user());

        return $this->success(message: 'All sessions logged out successfully.');
    }

    /**
     * List user's active tokens.
     */
    #[OA\Get(
        path: '/api/v1/auth/tokens',
        summary: 'List active tokens',
        tags: ['Authentication'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'List of tokens'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()
            ->orderBy('last_used_at', 'desc')
            ->get(['id', 'name', 'last_used_at', 'created_at']);

        return $this->success($tokens);
    }

    /**
     * Get authenticated user profile.
     */
    #[OA\Get(
        path: '/api/v1/auth/me',
        summary: 'Get authenticated user profile',
        tags: ['Authentication'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'User profile',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/UserResource'),
                        new OA\Property(property: 'message', type: 'string', example: 'User profile retrieved'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('company')));
    }
}