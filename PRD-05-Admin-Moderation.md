# PRD-05: Admin & Moderation

**Project:** Task Management (Job Portal) Backend
**Stack:** Laravel 13 + MySQL
**Status:** Draft v1.0
**Terkait:** PRD-01 (Core & Architecture), PRD-02 (Auth & Role), PRD-03 (Job & Application Flow), PRD-04 (File Upload & Storage), PRD-06 (Security)

---

## 1. Tujuan & Ruang Lingkup

Dokumen ini mendefinisikan spesifikasi untuk:

- Approval lowongan & manajemen user oleh Admin
- Audit log aktivitas kritikal (menggunakan **package `spatie/laravel-activitylog`**, sesuai keputusan konfirmasi)
- Notifikasi email (trigger, template, queue strategy) untuk 3 environment: **development → staging → production**

---

## 2. Peran & Kewenangan Admin

Admin adalah role ketiga (selain `company` dan `job_seeker`) pada tabel `users`, atau bisa juga dipisah lewat tabel `admins` — namun untuk konsistensi dengan PRD-02 (single table `users` + kolom `role`), admin tetap pakai `role = 'admin'` dengan middleware `role:admin`.

### 2.1 Kewenangan Admin

| Area | Aksi yang diizinkan |
|---|---|
| User | Lihat daftar user, lihat detail, suspend/ban, aktifkan kembali, ubah role (dengan audit log wajib) |
| Lowongan (Job) | Lihat semua lowongan, approve, reject, suspend lowongan yang sudah tayang, lihat detail lengkap |
| Aplikasi | Lihat semua data lamaran (read-only, untuk investigasi/dispute) |
| Laporan | Lihat dashboard ringkasan (jumlah user, lowongan pending, lamaran per periode) |
| Audit Log | Melihat & memfilter log aktivitas sistem |

Admin **tidak** boleh mengubah status lamaran (`applications.status`) — itu tetap wewenang Company, sesuai PRD-03. Admin hanya observer + moderator di level user/job.

### 2.2 Policy & Middleware

```php
// routes/api.php
Route::middleware(['auth:sanctum', 'role:admin'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::patch('/users/{user}/suspend', [AdminUserController::class, 'suspend']);
        Route::patch('/users/{user}/activate', [AdminUserController::class, 'activate']);
        Route::patch('/jobs/{job}/approve', [AdminJobController::class, 'approve']);
        Route::patch('/jobs/{job}/reject', [AdminJobController::class, 'reject']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
    });
```

Setiap controller action tetap memakai `Gate`/`Policy` eksplisit (bukan hanya mengandalkan middleware role), supaya konsisten dengan pola Policy matrix di PRD-02/PRD-06:

```php
public function approve(Job $job)
{
    $this->authorize('approve', $job); // JobPolicy::approve() -> hanya admin
    // ...
}
```

---

## 3. Job Approval Workflow

### 3.1 State Machine Lowongan

```
draft ──(company submit)──▶ pending_approval ──(admin approve)──▶ published
                                    │
                                    └──(admin reject)──▶ rejected ──(company edit & resubmit)──▶ pending_approval

published ──(admin suspend / company close)──▶ closed
```

| Status | Siapa yang set | Keterangan |
|---|---|---|
| `draft` | Company | Belum di-submit untuk approval, hanya visible ke company sendiri |
| `pending_approval` | Company (submit) | Menunggu review admin |
| `published` | Admin (approve) | Tampil di listing publik, bisa dilamar |
| `rejected` | Admin (reject, wajib isi alasan) | Company bisa edit & submit ulang |
| `closed` | Admin atau Company | Tidak menerima lamaran baru lagi |

### 3.2 Validasi Transisi

Sesuai PRD-06 poin "Validasi status transition", transisi status tidak boleh sembarangan diubah lewat request biasa. Gunakan **state transition guard**, misal lewat method di model atau service:

```php
class JobStatusService
{
    protected array $allowedTransitions = [
        'draft' => ['pending_approval'],
        'pending_approval' => ['published', 'rejected'],
        'rejected' => ['pending_approval'],
        'published' => ['closed'],
    ];

    public function transition(Job $job, string $to, ?string $reason = null): void
    {
        $from = $job->status;
        if (! in_array($to, $this->allowedTransitions[$from] ?? [], true)) {
            throw new InvalidStatusTransitionException("Tidak bisa pindah dari {$from} ke {$to}");
        }

        $job->update(['status' => $to, 'rejection_reason' => $reason]);
        // event JobStatusChanged dipicu di sini -> audit log + notifikasi
    }
}
```

Reject **wajib** menyertakan `rejection_reason` (validasi Form Request), supaya company tahu apa yang perlu diperbaiki.

---

## 4. Manajemen User

### 4.1 Aksi yang Tersedia

- **Suspend**: set kolom `users.status = 'suspended'`. User yang suspended tidak bisa login (dicek di `Authenticatable`/event `Login` atau custom guard check) dan semua lowongan aktif miliknya otomatis disembunyikan dari listing publik (tanpa menghapus data).
- **Activate**: kembalikan `status = 'active'`.
- **Ubah role**: hanya untuk kasus khusus (misal migrasi akun), wajib alasan tertulis di request dan **selalu** tercatat di audit log (ini adalah aksi sensitif berisiko privilege escalation jika disalahgunakan).

### 4.2 Validasi Keamanan

- Admin **tidak bisa** suspend/ubah role admin lain lewat endpoint biasa (cegah lockout/privilege abuse) — perlu approval terpisah atau dibatasi ke super-admin jika ada tingkatan admin.
- Semua aksi manajemen user melalui Form Request tervalidasi, bukan mass update langsung dari input mentah (cegah mass assignment, selaras PRD-06).

---

## 5. Audit Log Specification (spatie/laravel-activitylog)

### 5.1 Instalasi & Konfigurasi Dasar

```bash
composer require spatie/laravel-activitylog
php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"
php artisan migrate
```

Konfigurasi penting di `config/activitylog.php`:

```php
'default_log_name' => 'default',
'delete_records_older_than_days' => 365, // retention log, lihat 5.6
```

### 5.2 Model yang Di-log

Tambahkan trait `LogsActivity` pada model yang aktivitasnya perlu diaudit:

```php
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Job extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'title', 'rejection_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('job');
    }
}
```

Model yang wajib pakai trait ini:

| Model | Atribut yang di-log | Log name |
|---|---|---|
| `Job` | `status`, `title`, `rejection_reason` | `job` |
| `Application` | `status` | `application` |
| `User` | `role`, `status` (aktif/suspended) — **bukan** `password`/`remember_token` | `user` |

### 5.3 Event Kustom (Non-Model)

Selain perubahan atribut model, beberapa event tidak otomatis tertangkap `LogsActivity` (misal login gagal) — dicatat manual lewat `activity()` helper:

```php
// Listener untuk event Illuminate\Auth\Events\Failed
activity('auth')
    ->causedBy($user ?? null)
    ->withProperties(['email' => $request->input('email'), 'ip' => $request->ip()])
    ->log('login_failed');
```

Daftar event kritikal yang wajib dicatat (sesuai PRD-06 poin Logging & Monitoring):

- Login gagal (`login_failed`) — dengan email yang dicoba & IP, **bukan** password
- Login berhasil (`login_success`)
- Perubahan role user (`role_changed`)
- Approval/reject lowongan (`job_approved`, `job_rejected`)
- Suspend/activate user (`user_suspended`, `user_activated`)
- Perubahan status lamaran (`application_status_changed`)

### 5.4 Format Log

Tabel `activity_log` bawaan package menyimpan:

| Kolom | Isi |
|---|---|
| `log_name` | kategori: `job`, `application`, `user`, `auth` |
| `description` | event, misal `job_approved` |
| `subject_type` / `subject_id` | model terkait, misal `Job` #12 |
| `causer_type` / `causer_id` | siapa yang melakukan (biasanya `User` — admin) |
| `properties` | JSON: `old`, `attributes` (diff), plus custom properties (IP, alasan) |
| `created_at` | timestamp |

### 5.5 Larangan Data Sensitif di Log

Wajib memastikan `logOnly()`/`logExcept()` **tidak** menyertakan: `password`, `remember_token`, token API (Sanctum plaintext), nomor CV path mentah yang bisa dipakai bypass akses (path file cukup di-reference via ID, bukan full path). Ini konsisten dengan PRD-06 poin "Log tidak boleh menyimpan data sensitif dalam plaintext".

### 5.6 Retention Log

- Log disimpan minimal 1 tahun (`delete_records_older_than_days = 365`) untuk kebutuhan audit/investigasi.
- Pembersihan otomatis lewat command bawaan package:

```php
Schedule::command('activitylog:clean')->daily();
```

### 5.7 Admin UI untuk Melihat Log

Endpoint `GET /admin/audit-logs` dengan filter: `log_name`, `causer_id`, `subject_type`, rentang tanggal. Response **read-only**, tidak ada endpoint untuk edit/hapus log manual dari UI (integritas audit trail).

---

## 6. Notifikasi Email

### 6.1 Trigger & Penerima

| Event | Penerima | Trigger |
|---|---|---|
| Lamaran baru masuk | Company (pemilik job) | `ApplicationSubmitted` |
| Status lamaran berubah | Job Seeker | `ApplicationStatusChanged` |
| Lowongan disetujui admin | Company | `JobApproved` |
| Lowongan ditolak admin | Company | `JobRejected` (sertakan alasan) |
| Akun disuspend | User terkait | `AccountSuspended` |
| Verifikasi email, reset password | User terkait | Bawaan Laravel (Fortify/Breeze, lihat PRD-02) |

### 6.2 Implementasi

Gunakan Laravel **Notification classes** (bukan `Mail::send` langsung), supaya mudah menambah channel lain (database notification untuk in-app, misalnya) di masa depan:

```php
class ApplicationStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function via($notifiable): array { return ['mail']; }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Status Lamaran Anda Diperbarui')
            ->line("Lamaran Anda untuk posisi {$this->job->title} kini berstatus: {$this->status}.")
            ->action('Lihat Detail', url("/applications/{$this->application->id}"));
    }
}
```

Template email disimpan sebagai Blade Mailable view (`resources/views/emails/...`), bukan hardcoded string, untuk mempermudah maintenance & branding konsisten.

### 6.3 Strategi Queue per Environment

Sesuai arahan, ada 3 tahap environment: **development → staging → production**. Konfigurasi queue & mail disesuaikan bertahap:

| Environment | `QUEUE_CONNECTION` | Mail Driver | Catatan |
|---|---|---|---|
| **Development** | `sync` | Mailtrap (SMTP) atau `log` driver | Email langsung terkirim saat request (memudahkan debug), tidak butuh worker terpisah |
| **Staging** | `database` | Mailtrap/Mailhog (SMTP sandbox) | Mulai simulasi queue asinkron + worker, tapi email tetap ke sandbox (tidak ke email asli) supaya aman untuk testing |
| **Production** | `database` atau `redis` (jika traffic tinggi) | SES / Mailgun (SMTP/API asli) | Wajib worker berjalan via Supervisor (atau Laravel Horizon jika pakai Redis), monitoring failed jobs aktif |

```env
# .env.example - production
QUEUE_CONNECTION=redis
MAIL_MAILER=ses
MAIL_FROM_ADDRESS=noreply@domain.com
```

### 6.4 Failed Job Handling

- Semua notification class implement `ShouldQueue`.
- Gunakan `failed_jobs` table (`php artisan queue:failed-table` sudah bawaan Laravel) untuk mencatat email yang gagal terkirim.
- Retry policy: `tries = 3`, `backoff = [10, 60, 300]` (detik) di class notification/job.
- Di production, failed job dimonitor (misal via Horizon dashboard atau alert Slack/email ke tim engineering — bukan ke user).

### 6.5 Rate Limiting Outgoing Email

Untuk mencegah spam/abuse (misal user memicu banyak perubahan status berturut-turut), batasi notifikasi serupa ke penerima yang sama dalam window waktu tertentu (misal debounce 1 email per event per 1 menit) menggunakan cache lock sebelum dispatch notification.

---

## 7. Admin Dashboard (Ringkasan)

Endpoint `GET /admin/dashboard` mengembalikan agregat read-only:

- Total user (breakdown company vs job_seeker), user baru 7/30 hari terakhir
- Total lowongan per status (`pending_approval`, `published`, `rejected`, `closed`)
- Total lamaran per status, tren mingguan
- Daftar lowongan yang menunggu approval (quick action link)

Data ini **tidak** perlu real-time; boleh di-cache (misal 5 menit) untuk mengurangi beban query agregasi.

---

## 8. Keterkaitan dengan PRD-06 (Security)

| Poin PRD-06 | Implementasi di PRD-05 |
|---|---|
| Audit log aktivitas kritikal | Bagian 5, via spatie/laravel-activitylog |
| Log tidak boleh simpan data sensitif | Bagian 5.5, `logOnly`/`logExcept` eksplisit |
| Policy matrix role × resource × action | Bagian 2.2, 3.2 — semua aksi admin lewat Policy eksplisit |
| Validasi status transition | Bagian 3.2, `JobStatusService` dengan allowed-transition map |
| Mass assignment protection | Bagian 4.2, Form Request khusus untuk update user/job, bukan update mentah |

---

## 9. Checklist Implementasi

- [ ] Middleware `role:admin` + Policy eksplisit di setiap endpoint admin
- [ ] `JobStatusService` dengan state transition guard (draft → pending_approval → published/rejected → closed)
- [ ] Endpoint suspend/activate user, dengan proteksi anti privilege-escalation antar-admin
- [ ] Install & konfigurasi `spatie/laravel-activitylog`, trait `LogsActivity` di `Job`, `Application`, `User`
- [ ] Event manual untuk `login_failed`/`login_success` via listener
- [ ] `logOnly`/`logExcept` dipastikan tidak menyertakan field sensitif
- [ ] Scheduled command `activitylog:clean` (retention 365 hari)
- [ ] Notification classes (`ShouldQueue`) untuk setiap trigger di 6.1
- [ ] Konfigurasi queue & mail per environment (dev: sync/Mailtrap, staging: database queue + sandbox mail, production: redis/database + SES/Mailgun + Supervisor/Horizon)
- [ ] Failed job monitoring aktif di production
- [ ] Endpoint dashboard admin (read-only, cached)
