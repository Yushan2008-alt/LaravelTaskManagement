# PRD-01: Core & Architecture
## Project: Task Management (Job Portal Backend)

---

## 1. Overview

**Project Type:** Pure REST API backend (no server-rendered views). Consumed by a separate frontend (SPA/mobile) via HTTP + JSON.

**Purpose:** Job portal connecting Companies (job posters) and Job Seekers (applicants), with Admin oversight.

**Core Actors:** Job Seeker, Company, Admin — single `users` table, differentiated by a `role` column.

---

## 2. Tech Stack

| Layer | Choice | Version / Notes |
|---|---|---|
| Language | PHP | 8.3+ (Laravel 13 hard requirement — PHP 8.2 is dropped) |
| Framework | Laravel | 13.x |
| Database | MySQL | 8.0+ (utf8mb4, InnoDB) |
| Auth | Laravel Sanctum | Token-based (personal access tokens), stateless API mode — not SPA cookie mode, since there is no first-party frontend sharing the same domain |
| Cache/Queue | Redis (recommended) or database driver | Used for rate limiting, queued email notifications |
| File Storage | Local disk (`storage/app/private`) or S3-compatible | CV files — never `public` disk |
| Testing | PHPUnit / Pest | Feature tests for every endpoint minimum |

> Note: Laravel 13 ships a hardened CSRF/request-forgery middleware (`PreventRequestForgery`). Since this is a token-based stateless API (no cookies, no sessions for auth), CSRF protection is **not applicable** to the API routes group — this must be explicitly excluded/unused for `api.php`, not accidentally left active.

---

## 3. API Design Principles

- **Versioned routes:** all endpoints under `/api/v1/...`. This protects you from breaking mobile/frontend clients when v2 changes are needed later.
- **Stateless:** every request authenticates via `Authorization: Bearer <token>` header. No session cookies for the API.
- **JSON only:** `Accept: application/json` expected; `Content-Type: application/json` for request bodies. No Blade, no CSRF token in forms.
- **Consistent response envelope** (see §7).
- **Resource-based routing:** `Route::apiResource(...)`, avoid ad-hoc verb-based routes where a resource route fits.

---

## 4. Folder Structure & Conventions

```
app/
  Http/
    Controllers/Api/V1/
      Auth/
      JobController.php
      ApplicationController.php
      CompanyController.php
      Admin/
    Requests/            # Form Request classes — ALL validation lives here, never inline in controllers
    Resources/           # API Resource classes — control exactly what fields leave the app
    Middleware/
  Models/
  Policies/              # One policy per model requiring authorization
  Services/              # Business logic extracted out of controllers (e.g. JobApplicationService)
  Repositories/          # Optional — only if you want to decouple Eloquent from business logic
  Enums/                 # PHP enums: UserRole, JobStatus, ApplicationStatus
routes/
  api.php                # All routes here, grouped by version + role middleware
database/
  migrations/
  factories/
  seeders/
```

**Naming conventions:**
- Controllers: singular resource + `Controller` (e.g. `JobController`)
- Form Requests: `StoreJobRequest`, `UpdateJobRequest`
- API Resources: `JobResource`, `JobCollection`
- Enums over magic strings for `role`, `status` fields (Laravel 13 has stronger native enum support — use PHP backed enums, not string constants)

**Hard rule:** No business logic in controllers beyond orchestration (validate → authorize → call service/model → return resource). No raw DB queries via `DB::select` unless justified and parameter-bound.

---

## 5. Database Design (ERD)

### 5.1 Tables

**users**
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar | |
| email | varchar, unique | |
| password | varchar | hashed (bcrypt/argon2) |
| role | enum/string | `job_seeker`, `company`, `admin` |
| email_verified_at | timestamp, nullable | |
| phone | varchar, nullable | |
| avatar_path | varchar, nullable | private storage path |
| is_active | boolean, default true | for admin ban/suspend |
| created_at / updated_at | timestamp | |

**companies**
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | bigint FK → users, unique | 1-to-1 with a `role=company` user |
| company_name | varchar | |
| description | text, nullable | |
| logo_path | varchar, nullable | |
| website | varchar, nullable | |
| address | varchar, nullable | |
| is_verified | boolean, default false | admin-verified company badge |

**jobs**
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| company_id | bigint FK → companies | |
| category_id | bigint FK → categories, nullable | |
| title | varchar | |
| description | text | |
| location | varchar | |
| salary_min / salary_max | integer, nullable | |
| employment_type | enum | full_time, part_time, contract, internship |
| status | enum | `draft`, `pending_approval`, `published`, `rejected`, `closed` |
| published_at | timestamp, nullable | |
| created_at / updated_at | timestamp | |

**applications**
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| job_id | bigint FK → jobs | |
| user_id | bigint FK → users (job seeker) | |
| cv_path | varchar | private storage path, never public URL |
| cover_letter | text, nullable | |
| status | enum | `submitted`, `reviewed`, `accepted`, `rejected` |
| applied_at | timestamp | |
| **unique constraint** | (job_id, user_id) | prevent duplicate applications — logic-flaw prevention |

**categories**
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar, unique | |
| slug | varchar, unique | |

### 5.2 Relationships
- `User` 1—1 `Company` (only when role = company)
- `Company` 1—N `Job`
- `Job` N—1 `Category`
- `Job` 1—N `Application`
- `User` (job seeker) 1—N `Application`

### 5.3 Indexing plan
- `jobs`: index on `status`, `company_id`, `category_id`; full-text index on `title` + `description` (MySQL `FULLTEXT` for MyISAM/InnoDB 5.6+) for search.
- `applications`: composite unique index `(job_id, user_id)`.
- `users`: unique index on `email`.

---

## 6. Migration Order (dependency-safe)

1. `users`
2. `categories`
3. `companies` (depends on users)
4. `jobs` (depends on companies, categories)
5. `applications` (depends on jobs, users)

---

## 7. API Response Standards

**Success envelope:**
```json
{
  "success": true,
  "data": { ... },
  "meta": { "page": 1, "per_page": 15, "total": 42 }
}
```

**Error envelope:**
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": { "email": ["The email field is required."] }
}
```

**Rules:**
- Never leak stack traces, SQL errors, or file paths in error responses (`APP_DEBUG=false` in production is mandatory — see PRD-Security).
- All list endpoints paginated (`per_page` default 15, max 50, client-controlled but capped server-side).
- All model output goes through an API Resource — never `return $model` directly (prevents accidental field leakage, e.g. `password`, internal IDs).

---

## 8. Environment & Configuration

- `.env` never committed; `.env.example` maintained with all required keys blank/dummy.
- Separate `.env` values per environment (local/staging/production).
- `APP_DEBUG=false`, `APP_ENV=production` enforced in production checklist.
- Config caching (`php artisan config:cache`) as part of deployment step.

---

## 9. Non-Functional Requirements

- Response time target: <300ms for simple reads (p95), excluding search-heavy queries.
- Logging: structured JSON logs in production (Laravel's daily/stack channel), separate security-audit log channel (detailed in PRD-Security).
- All destructive actions (delete job, reject application, suspend user) must be soft-deletes where reasonable, not hard deletes, to preserve audit trail.

---

## 10. Out of Scope for PRD-01

- Detailed auth flow → **PRD-02**
- File upload validation detail → **PRD-04**
- Admin moderation logic → **PRD-05**
- Security hardening detail → **PRD-06**

---

## Open Questions / Assumptions Log

- Assumed MySQL 8.0+ available (needed for `FULLTEXT` performance and JSON column support if used later).
- Assumed no multi-tenancy needed (one company = one set of jobs, no agency-managing-multiple-companies scenario).
- Assumed soft-delete (`deleted_at`) added to `jobs` and `applications` for audit purposes — confirm if you want this.
