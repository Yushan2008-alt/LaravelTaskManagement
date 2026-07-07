# PRD-02: Authentication & Role Management
## Project: Task Management (Job Portal Backend)

---

## 1. Overview

Token-based stateless authentication using **Laravel Sanctum** (personal access tokens, not SPA cookie mode — this API has no first-party frontend sharing a domain). Three roles share a single `users` table: `job_seeker`, `company`, `admin`.

---

## 2. Why Sanctum (Token Mode) Here

- Simpler than Passport (no OAuth2 server needed — no third-party apps consuming this API).
- No CSRF concerns since there's no cookie/session involved — pure `Authorization: Bearer <token>` flow.
- Native support for token **abilities/scopes**, which we use to restrict what each role's token can do at the token level as a defense-in-depth layer (in addition to policies).

---

## 3. Role Model

- Single `users.role` column, backed PHP enum: `UserRole::JobSeeker`, `UserRole::Company`, `UserRole::Admin`.
- Role is **set at registration** and immutable by the user afterward (only admin can change it, via a separate protected endpoint — logged in audit trail).
- `companies` table row created automatically (same transaction) when a user registers with role = `company`.

---

## 4. Registration Flow

### 4.1 Job Seeker — `POST /api/v1/auth/register/job-seeker`
Request: `name`, `email`, `password`, `password_confirmation`, `phone` (optional)

Steps:
1. `StoreJobSeekerRequest` validates (unique email, strong password rule — min 8 chars, mixed case + number, per PRD-Security policy).
2. Create `User` with `role = job_seeker`, `is_active = true`.
3. Fire `Registered` event → triggers email verification email (queued).
4. Return `201` with user data (no token yet — require email verification first, per business decision below).

### 4.2 Company — `POST /api/v1/auth/register/company`
Request: `name`, `email`, `password`, `password_confirmation`, `company_name`, `website` (optional)

Steps:
1. `StoreCompanyRequest` validates.
2. DB transaction: create `User` (`role = company`) + create linked `Company` row.
3. Fire `Registered` event → email verification.
4. Return `201`.

### 4.3 Admin
- **No public registration endpoint.** Admin accounts created only via:
  - Database seeder (initial setup), or
  - An existing admin's protected "create admin" endpoint (`POST /api/v1/admin/admins`, `admin`-only middleware).
- This closes off a common privilege-escalation vector (public registration endpoint accepting a `role` param — **explicitly disallowed**, see §9).

> **Decision needed:** Should Job Seeker/Company be able to use the API before verifying email, with limited abilities (e.g. browse jobs but not apply)? Default assumption below is "no token issued until verified." Flag if you want partial access instead.

---

## 5. Email Verification

- Laravel's built-in `MustVerifyEmail` contract on the `User` model.
- Verification link expires in 60 minutes (signed URL, Laravel default).
- Until verified: **no Sanctum token can be issued** via login (return `403` with a clear "please verify your email" message + endpoint to resend verification email, rate-limited).

---

## 6. Login Flow — `POST /api/v1/auth/login`

Request: `email`, `password`

Steps:
1. `LoginRequest` validates presence/format only (never leak *which* field is wrong beyond generic "invalid credentials" — prevents user enumeration).
2. Rate limit: max 5 attempts / minute per email+IP combination (Laravel's built-in `RateLimiter`), lockout escalates on repeated failures (see PRD-Security for full brute-force policy).
3. Check `is_active` — suspended users get `403` regardless of correct password.
4. Check `email_verified_at` — not null required.
5. On success: issue Sanctum token via `$user->createToken($deviceName, $abilities)`.
   - Abilities assigned by role:
     - `job_seeker` → `['jobs:read', 'applications:own']`
     - `company` → `['jobs:manage-own', 'applications:review-own']`
     - `admin` → `['*']`
6. Return `200` with `{ token, user }`. **Never return `password` or internal flags.**

---

## 7. Token Management

| Action | Endpoint | Notes |
|---|---|---|
| Logout (revoke current token) | `POST /api/v1/auth/logout` | `$request->user()->currentAccessToken()->delete()` |
| Logout all devices | `POST /api/v1/auth/logout-all` | Deletes all tokens for user — useful after password change |
| List active sessions | `GET /api/v1/auth/tokens` | Show device name + last used, let user revoke individually |

- Token expiry: configure `sanctum.expiration` (recommend 7 days for job seekers/companies; shorter, e.g. 1 day, for admin tokens — configurable per-role at issuance).
- On password change or reset: **all existing tokens for that user are revoked immediately** (prevents stolen-token persistence after credential rotation).

---

## 8. Password Reset

- Standard Laravel flow: `POST /api/v1/auth/forgot-password` (email) → signed reset link (queued email) → `POST /api/v1/auth/reset-password` (token + new password).
- Reset token expires in 60 minutes, single-use.
- Rate-limited (same policy as login attempts) to prevent email-bombing via repeated forgot-password requests.
- On success: revoke all existing tokens (§7).

---

## 9. Authorization — Middleware & Policy Matrix

### 9.1 Middleware
- `auth:sanctum` — base requirement for all protected routes.
- Custom `role:company`, `role:admin`, `role:job_seeker` middleware (or a single `EnsureUserHasRole` middleware parameterized) as a **first, coarse gate** before hitting policies.

### 9.2 Policies (fine-grained, per-resource)

| Resource | Action | Job Seeker | Company | Admin |
|---|---|---|---|---|
| Job | create | ❌ | ✅ (own company only) | ✅ |
| Job | update/delete | ❌ | ✅ (only if `job.company_id === auth user's company_id`) | ✅ |
| Job | view published | ✅ | ✅ | ✅ |
| Job | view draft/pending | ❌ | ✅ (own only) | ✅ |
| Application | create | ✅ (own, one per job — enforced by DB unique constraint too) | ❌ | ❌ |
| Application | view | ✅ (own only) | ✅ (only for jobs owned by their company) | ✅ |
| Application | update status | ❌ | ✅ (only for own company's jobs) | ✅ |
| Company profile | update | ❌ | ✅ (own only) | ✅ |
| User management | any | ❌ | ❌ | ✅ |

**Critical implementation note (IDOR prevention):** every policy method must compare the resource's owning ID against `auth()->id()` / the user's `company_id` — **never trust a route-model-bound ID alone as sufficient authorization.** Example anti-pattern to explicitly avoid:
```php
// WRONG — any authenticated company can view any application by guessing the ID
public function show(Application $application) { return new ApplicationResource($application); }

// RIGHT — policy-checked
public function show(Application $application) {
    $this->authorize('view', $application);
    return new ApplicationResource($application);
}
```
This maps directly to the "logic flaw / IDOR" concern raised in your security requirements — full checklist lives in PRD-Security, but the policy layer is where it's actually implemented.

---

## 10. Rate Limiting Summary (auth endpoints)

| Endpoint | Limit |
|---|---|
| `login` | 5/min per email+IP |
| `register/*` | 3/min per IP |
| `forgot-password` | 3/min per email |
| `resend-verification` | 3/min per user |

---

## 11. Endpoint Summary (this PRD's scope)

```
POST   /api/v1/auth/register/job-seeker
POST   /api/v1/auth/register/company
POST   /api/v1/auth/login
POST   /api/v1/auth/logout
POST   /api/v1/auth/logout-all
GET    /api/v1/auth/tokens
POST   /api/v1/auth/forgot-password
POST   /api/v1/auth/reset-password
POST   /api/v1/auth/email/resend
GET    /api/v1/auth/email/verify/{id}/{hash}   (signed)
GET    /api/v1/auth/me
POST   /api/v1/admin/admins        (admin-only, create new admin)
```

---

## 12. Out of Scope for PRD-02

- File upload for CV/avatar → **PRD-04**
- Admin moderation/approval workflows beyond admin creation → **PRD-05**
- Full brute-force/security-header hardening → **PRD-06**

---

## Open Questions / Assumptions Log

1. **Assumed:** no token issued until email verified. Confirm if you'd rather allow limited pre-verification access.
2. **Assumed:** one device = one token, multiple concurrent tokens allowed (multi-device login). Confirm if you want single-session-only enforcement instead.
3. **Assumed:** admin accounts are never self-registered. Confirm this matches your intent.
4. Token expiry durations above are suggestions — confirm acceptable values for your use case (shorter = more secure, more friction).
