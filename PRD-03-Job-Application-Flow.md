# PRD-03: Job & Application Flow
## Project: Task Management (Job Portal Backend)

---

## 1. Overview

Covers the full lifecycle of a job posting (creation → admin approval → publish → close) and the application lifecycle (apply → review → decision), plus job search/filter for job seekers. Authorization for these resources is defined in PRD-02 §9 — this document focuses on state transitions and endpoint behavior.

---

## 2. Job Status State Machine

```
draft ──(company submits)──> pending_approval ──(admin approves)──> published ──(company/admin closes)──> closed
                                     │
                                     └──(admin rejects)──> rejected ──(company edits & resubmits)──> pending_approval
```

| Status | Set by | Meaning |
|---|---|---|
| `draft` | Company | Not yet submitted for review, editable freely, not visible to job seekers |
| `pending_approval` | Company (on submit) | Awaiting admin decision, not visible to job seekers |
| `published` | Admin (on approve) | Live, visible in search, job seekers can apply |
| `rejected` | Admin | Not visible; company sees rejection reason, can edit and resubmit |
| `closed` | Company or Admin | No longer accepting applications, but kept for historical/audit record (not deleted) |

**Rule:** A job can only be edited freely while in `draft` or `rejected`. Editing a `published` job re-locks it: any edit to core fields (title, description, salary, location) moves it back to `pending_approval` automatically — this prevents a company from getting approval for one job description then silently swapping it for something else (bait-and-switch prevention, also a logic-flaw/security concern).

---

## 3. Job CRUD (Company Side)

### 3.1 Create — `POST /api/v1/company/jobs`
Request: `title`, `description`, `location`, `salary_min`, `salary_max`, `employment_type`, `category_id`

- Created with `status = draft` by default.
- `company_id` is derived server-side from `auth()->user()->company->id` — **never accepted from the request body** (prevents a company from creating a job under another company's ID).

### 3.2 Submit for Approval — `POST /api/v1/company/jobs/{job}/submit`
- Validates all required fields are complete (can't submit an incomplete draft).
- Transitions `draft`/`rejected` → `pending_approval`.
- Authorization: `$this->authorize('update', $job)` — must belong to the authenticated company.

### 3.3 Update — `PUT /api/v1/company/jobs/{job}`
- Allowed in `draft`, `rejected`, and `published` (with auto-revert rule from §2).
- Not allowed in `pending_approval` (avoid a moving-target review for admin) or `closed`.

### 3.4 Delete — `DELETE /api/v1/company/jobs/{job}`
- Soft delete only (per PRD-01 §9). Hard delete not exposed via API.
- Disallowed if the job has existing applications — must `close` instead, to preserve applicant history. Return `409 Conflict` with a clear message if attempted.

### 3.5 List Own Jobs — `GET /api/v1/company/jobs`
- Paginated, filterable by `status`.
- Scoped automatically to `auth()->user()->company_id` — never accepts a `company_id` query param that could leak another company's jobs.

---

## 4. Job Approval (Admin Side — summary; full moderation UX in PRD-05)

- `POST /api/v1/admin/jobs/{job}/approve` → `pending_approval` → `published`, sets `published_at = now()`.
- `POST /api/v1/admin/jobs/{job}/reject` → `pending_approval` → `rejected`, requires `reason` (text) in request body, stored and returned to company.
- Both actions logged to the audit log (PRD-Security / PRD-05) with admin ID, timestamp, job ID, action.

---

## 5. Job Search & Filter (Job Seeker Side)

### 5.1 Endpoint — `GET /api/v1/jobs`
Public-ish (visible to any authenticated user, or even guests if you want an open browse experience — confirm in open questions).

**Query params:**
| Param | Behavior |
|---|---|
| `q` | Searches `title` and `description` via `WHERE title LIKE '%q%' OR description LIKE '%q%'` |
| `location` | `WHERE location LIKE '%value%'` |
| `category_id` | Exact match |
| `employment_type` | Exact match |
| `salary_min` | `WHERE salary_max >= salary_min_param` (job's max pay floor must meet seeker's ask) |
| `sort` | `latest` (default, by `published_at`), `salary_high`, `salary_low` |
| `page`, `per_page` | Standard pagination (PRD-01 §7) |

**Base constraint (always applied, non-negotiable):** `WHERE status = 'published'`. A job seeker must never be able to retrieve `draft`/`pending_approval`/`rejected` jobs through this endpoint regardless of query params passed — this must be enforced at the query-builder level, not just hidden in the frontend.

### 5.2 Performance Note

`LIKE '%...%'` cannot use a standard B-tree index efficiently (leading wildcard). This is acceptable at small/medium scale per your choice, but flag as a known scaling limit:
- Add a plain index on `location` and `employment_type` (exact-match filters benefit normally).
- If job volume grows significantly, migrating `q` search to a MySQL `FULLTEXT` index (PRD-01 mentions this as a future option) is a drop-in upgrade — isolate the search query into a single method (e.g. `JobSearchService::search()`) now, so swapping the implementation later doesn't touch controllers.

### 5.3 Job Detail — `GET /api/v1/jobs/{job}`
- Returns `404` (not `403`) if job is not `published` and requester is not the owning company/admin — avoids confirming to an outsider that a specific non-public job ID exists.

---

## 6. Application Flow (Job Seeker Side)

### 6.1 Apply — `POST /api/v1/jobs/{job}/apply`
Request: `cover_letter` (optional), `cv` (file — handled per PRD-04)

**Validation & guards, in order:**
1. Job must exist and be `status = published` — else `404`/`409`.
2. User must be `role = job_seeker` — else `403`.
3. User must not have already applied to this job — checked via the DB unique constraint `(job_id, user_id)` from PRD-01, **and** a pre-check in the service layer to return a friendly `409 "You have already applied to this job"` rather than a raw DB constraint error leaking to the client.
4. CV file validated per PRD-04 (MIME/size).

On success: create `Application` with `status = submitted`, `applied_at = now()`. Optionally queue a notification email to the company (PRD-05 territory, flagged here for cross-reference).

### 6.2 View Own Applications — `GET /api/v1/me/applications`
- Job seeker sees only their own applications, with current status, scoped by `auth()->id()`.

### 6.3 Withdraw Application — `DELETE /api/v1/applications/{application}`
- Allowed only while `status = submitted` (can't withdraw after company has already reviewed/decided — business rule, confirm if you want this restriction or allow withdrawal anytime).
- Authorization: must be the applying job seeker.

---

## 7. Application Status Lifecycle (Company Side)

```
submitted ──(company marks reviewed)──> reviewed ──(company decides)──> accepted
                                              │
                                              └──────────────────────> rejected
```

- **`submitted` → `reviewed`:** `POST /api/v1/company/applications/{application}/mark-reviewed` — explicit manual action by company, not automatic. Idempotent (calling it again on an already-`reviewed` application is a no-op, not an error).
- **`reviewed` → `accepted` / `rejected`:** `POST /api/v1/company/applications/{application}/decide` with body `{ "decision": "accepted" | "rejected" }`.
- **Guard:** a decision (`accepted`/`rejected`) can only be made from `reviewed` — attempting to decide directly from `submitted` returns `422` with a message prompting to mark reviewed first. (Confirm if you'd rather allow skipping straight to a decision — current design enforces the review step deliberately so there's always a record that the company actually looked at the application before deciding.)
- All status changes scoped to applications belonging to jobs owned by the authenticated company (policy-enforced, per PRD-02 §9 IDOR-prevention pattern).
- Once `accepted` or `rejected`, status is final — no further transitions via API (would need an explicit admin override endpoint if you ever want that; not included here).

### 7.1 List Applicants for a Job — `GET /api/v1/company/jobs/{job}/applications`
- Filterable by `status`.
- Includes CV download link (signed, authenticated route — per PRD-04) and cover letter.

---

## 8. Endpoint Summary (this PRD's scope)

```
# Company
POST   /api/v1/company/jobs
GET    /api/v1/company/jobs
PUT    /api/v1/company/jobs/{job}
DELETE /api/v1/company/jobs/{job}
POST   /api/v1/company/jobs/{job}/submit
GET    /api/v1/company/jobs/{job}/applications
POST   /api/v1/company/applications/{application}/mark-reviewed
POST   /api/v1/company/applications/{application}/decide

# Admin
POST   /api/v1/admin/jobs/{job}/approve
POST   /api/v1/admin/jobs/{job}/reject

# Job Seeker / Public
GET    /api/v1/jobs
GET    /api/v1/jobs/{job}
POST   /api/v1/jobs/{job}/apply
GET    /api/v1/me/applications
DELETE /api/v1/applications/{application}
```

---

## 9. Out of Scope for PRD-03

- CV file storage/validation detail → **PRD-04**
- Admin moderation dashboard/reporting, notification email content → **PRD-05**
- Rate limiting on apply/create-job endpoints, input sanitization detail → **PRD-06**

---

## Open Questions / Assumptions Log

1. **Assumed:** job listing (`GET /api/v1/jobs`) requires authentication (any logged-in role can browse). Confirm if guests (no token) should also be able to browse published jobs.
2. **Assumed:** editing a `published` job reverts it to `pending_approval` for re-review. Confirm this matches your intent — the alternative is allowing minor edits (e.g. fixing a typo) without re-approval, which is simpler but weaker for approval integrity.
3. **Assumed:** withdrawal only allowed while `submitted`. Confirm if job seekers should be able to withdraw at any stage before a final decision.
4. **Assumed:** `accepted`/`rejected` is a final, non-reversible state via the standard API. Confirm if an admin override for correcting mistakes is needed — if so, this belongs in PRD-05.
5. Salary filter behavior (`salary_min` query param compared against job's `salary_max`) is one reasonable interpretation — confirm this matches what you want, since "salary_min" is ambiguous between filtering by the job's floor vs. the seeker's minimum acceptable pay.
