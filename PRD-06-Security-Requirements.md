# PRD-06: Security Requirements
**Project:** Task Management (Job Portal — Job Seeker / Company / Admin)
**Stack:** Laravel 13, MySQL, Laravel Sanctum
**Dependensi:** PRD-01 (Core & Architecture), PRD-02 (Auth & Role), PRD-03 (Job & Application Flow), PRD-04 (File Upload & Storage), PRD-05 (Admin & Moderation)
**Status deployment target:** Belum ditentukan (shared hosting / VPS / Docker) — bagian yang terpengaruh diberi catatan opsi di §11.
**Kepatuhan data sensitif:** Enkripsi penuh AES-256 mengikuti semangat UU PDP (UU No. 27/2022).

---

## 1. Tujuan & Ruang Lingkup

Dokumen ini adalah spesifikasi keamanan yang mengikat (binding) untuk seluruh implementasi backend. Setiap PR/merge yang menyentuh auth, file upload, query dinamis, atau data pribadi **wajib** melewati checklist di §10 sebelum di-deploy ke production.

Tujuan utama:
- Menutup celah OWASP Top 10 yang relevan untuk arsitektur role-based job portal.
- Memberi spesifikasi teknis konkret (bukan sekadar prinsip) agar bisa langsung diterjemahkan ke kode Laravel 13.
- Menjadi acuan code review khusus security.

### 1.1 Peta OWASP Top 10 → Bagian Dokumen

| OWASP Top 10 (2021) | Bagian PRD-06 | Risiko Spesifik di Project Ini |
|---|---|---|
| A01: Broken Access Control | §4 | Job seeker akses `applications` milik user lain via IDOR |
| A02: Cryptographic Failures | §7.2 | NIK/no. HP tersimpan plaintext |
| A03: Injection | §5 | Raw query di filter pencarian lowongan |
| A04: Insecure Design | §4.1, §4.4 | Status lamaran bisa di-set ilegal (submitted → accepted tanpa reviewed) |
| A05: Security Misconfiguration | §9.2 | `APP_DEBUG=true` di production, stack trace bocor |
| A07: Auth Failures | §3 | Brute force login, token tidak pernah expire |
| A08: Software/Data Integrity | §9.3 | Dependency dengan CVE aktif |
| A09: Logging & Monitoring Failures | §8 | Login gagal berulang tidak tercatat |
| A10 (custom): Unrestricted File Upload | §6 | CV palsu berisi payload (webshell, polyglot file) |

---

## 2. Authentication & Session Security

### 2.1 Rate Limiting (Brute Force Protection)

- Gunakan Laravel `RateLimiter` facade, bukan hanya default `throttle` middleware bawaan.
- Konfigurasi named limiter di `AppServiceProvider`:
  - `login`: 5 percobaan / menit per kombinasi **email + IP** (bukan IP saja, agar tidak bisa di-bypass rotating IP untuk 1 akun target, dan tidak bisa di-bypass ganti email dari 1 IP tanpa limit).
  - `register`: 3 percobaan / 10 menit per IP.
  - `password.email` (forgot password): 3 percobaan / 10 menit per email.
- Response saat limit tercapai: HTTP 429, jangan bocorkan sisa waktu lockout dalam pesan yang membantu enumerasi ("terlalu banyak percobaan, coba lagi nanti" — tanpa detail).
- Setelah 5x gagal berturut-turut pada 1 akun, kirim notifikasi email "percobaan login mencurigakan" ke pemilik akun (bukan blocking permanen, cukup alert).

### 2.2 Password Hashing Policy

- Hashing: `bcrypt` (default Laravel) dengan **cost factor minimum 12** (naikkan dari default 10). Set di `config/hashing.php` → `'bcrypt' => ['rounds' => 12]`.
- Alternatif yang lebih disarankan jika server mendukung: `argon2id` (`'driver' => 'argon2id'`), dengan `memory: 65536, threads: 2, time: 4`.
- Validasi kompleksitas password saat register/reset, minimum:
  - Panjang ≥ 10 karakter
  - Kombinasi huruf besar, kecil, angka
  - Cek terhadap breached password list via `Password::min(10)->uncompromised()` (Laravel built-in, memakai k-anonymity model Have I Been Pwned — tidak mengirim password asli keluar).
- Password lama tidak boleh dipakai ulang untuk 3 pergantian terakhir (opsional, catat di tabel `password_histories` jika fitur ini diaktifkan).

### 2.3 Token Expiry & Rotation (Sanctum)

Karena auth memakai **Sanctum (API token)**, kebijakan berikut wajib:

- Set `expiration` di `config/sanctum.php` — **jangan biarkan `null`** (default = token hidup selamanya). Rekomendasi: `60 * 24 * 7` (7 hari) untuk mobile/API client, `60 * 2` (2 jam) untuk sesi web SPA jika dipakai sebagai cookie-based SPA auth.
- Setiap token diberi **ability/scope** eksplisit sesuai role saat dibuat, contoh:
  ```php
  $token = $user->createToken('job-seeker-session', ['job-seeker:*'])->plainTextToken;
  ```
  Middleware endpoint company **wajib** cek `$request->user()->tokenCan('company:*')`, bukan hanya cek `auth:sanctum` saja.
- **Token rotation on privilege change**: jika role/permission user berubah (misal admin approve upgrade akun), revoke semua token lama (`$user->tokens()->delete()`) dan paksa re-login.
- **Logout wajib revoke token aktif** (`$request->user()->currentAccessToken()->delete()`), bukan hanya menghapus token di client side.
- Simpan `last_used_at` (kolom bawaan Sanctum) dan tampilkan di halaman "Active Sessions" milik user agar user bisa revoke device lain.
- Batasi jumlah token aktif per user (misal maksimum 5 device), token tertua otomatis di-revoke saat melebihi batas.

### 2.4 Session Fixation Protection

- Untuk login berbasis web (bukan pure API token), **regenerate session ID** setelah login berhasil: `$request->session()->regenerate();` (wajib, mencegah session fixation di mana attacker set session ID sebelum korban login).
- Regenerate CSRF token juga: `$request->session()->regenerateToken();`
- Set cookie session: `Secure=true`, `HttpOnly=true`, `SameSite=Lax` (atau `Strict` jika tidak ada kebutuhan cross-site redirect dari payment gateway dsb).

---

## 3. Authorization & Logic Flaw Prevention

### 3.1 Policy Matrix Eksplisit (Role × Resource × Action)

| Resource | Action | Job Seeker | Company | Admin |
|---|---|---|---|---|
| `jobs` | create | ❌ | ✅ (miliknya sendiri) | ✅ |
| `jobs` | update | ❌ | ✅ (hanya `company_id` miliknya) | ✅ |
| `jobs` | delete | ❌ | ✅ (hanya miliknya, jika belum ada applicant aktif — lihat catatan) | ✅ |
| `jobs` | approve/publish | ❌ | ❌ | ✅ |
| `jobs` | view (list/detail) | ✅ | ✅ | ✅ |
| `applications` | create (apply) | ✅ (hanya untuk diri sendiri) | ❌ | ❌ |
| `applications` | view own | ✅ (hanya milik sendiri) | ✅ (hanya untuk `jobs` miliknya) | ✅ |
| `applications` | update status | ❌ | ✅ (hanya untuk applicant di jobs miliknya) | ✅ |
| `companies` (profile) | update | ❌ | ✅ (hanya profil sendiri) | ✅ |
| `users` | manage (ban/delete) | ❌ | ❌ | ✅ |
| Audit log | view | ❌ | ❌ | ✅ |

> Catatan: `jobs.delete` sebaiknya diblok (soft-block via validasi) jika `applications` untuk job tersebut sudah ada minimal 1 — gunakan soft delete + status `closed` daripada hard delete, agar data lamaran tidak orphan.

Implementasi wajib pakai **Laravel Policy class** per model (`JobPolicy`, `ApplicationPolicy`, `CompanyPolicy`), didaftarkan di `AuthServiceProvider`, dan dipanggil eksplisit di controller (`$this->authorize('update', $job)`) — **bukan** hanya mengandalkan pengecekan role di middleware saja, karena middleware tidak tahu kepemilikan resource per-row.

### 3.2 IDOR Prevention (Insecure Direct Object Reference)

Ini adalah risiko tertinggi di project ini karena struktur URL job portal sangat rawan (`/applications/{id}`, `/jobs/{id}/applicants`).

- **Setiap query berbasis ID dari route wajib di-scope ke owner**, contoh yang **salah**:
  ```php
  $application = Application::findOrFail($id); // ❌ tidak cek kepemilikan
  ```
  Contoh yang **benar**:
  ```php
  $application = Application::where('id', $id)
      ->where('user_id', auth()->id()) // job seeker hanya bisa akses miliknya
      ->firstOrFail();
  ```
  Atau lebih baik lagi, gunakan **Policy** agar konsisten dan testable:
  ```php
  $application = Application::findOrFail($id);
  $this->authorize('view', $application); // ApplicationPolicy cek user_id / company_id
  ```
- Gunakan **Route Model Binding** dikombinasikan dengan Policy (`Route::apply(...)` + `authorizeResource`) agar tidak ada endpoint yang lupa di-guard.
- Pertimbangkan mengganti ID auto-increment yang predictable dengan **UUID** untuk resource sensitif (`applications`, `cv` file path) agar ID tidak bisa ditebak/diurut (`/applications/1, 2, 3...`). Ini defense-in-depth, bukan pengganti authorization check.
- Wajib ada **test case otomatis** khusus IDOR: login sebagai job seeker A, coba akses `applications` milik job seeker B via manipulasi ID → harus return 403/404, tidak boleh 200.

### 3.3 Mass Assignment Protection

- Setiap Eloquent model **wajib** deklarasi eksplisit `$fillable` (whitelist), **jangan** pakai `$guarded = []`.
- Field yang **tidak boleh** pernah masuk `$fillable`: `role`, `is_admin`, `status` (pada model yang statusnya harus melalui state machine terkontrol, lihat §3.4), `company_id` (pada `jobs` — harus di-set dari `auth()->id()` di controller/service, bukan dari request body).
- Contoh kasus kritis: endpoint update profil job seeker **tidak boleh** menerima field `role` dari request meskipun tidak sengaja dikirim client — validasi via Form Request `$request->validated()` yang hanya mendaftarkan field yang memang diizinkan, jangan pernah `$model->update($request->all())`.

### 3.4 Validasi Status Transition (State Machine)

Status lamaran: `submitted → reviewed → accepted | rejected`. Company **tidak boleh** bisa set status ke state ilegal (misal langsung `submitted → accepted` tanpa `reviewed`, atau set balik `accepted → submitted`).

- Implementasi via helper/enum method, bukan sekadar `update(['status' => $request->status])`:
  ```php
  enum ApplicationStatus: string {
      case Submitted = 'submitted';
      case Reviewed  = 'reviewed';
      case Accepted  = 'accepted';
      case Rejected  = 'rejected';

      public function canTransitionTo(self $next): bool {
          return match($this) {
              self::Submitted => in_array($next, [self::Reviewed, self::Rejected]),
              self::Reviewed  => in_array($next, [self::Accepted, self::Rejected]),
              default => false, // Accepted & Rejected = final state
          };
      }
  }
  ```
- Validasi transisi ini dijalankan di dalam `ApplicationPolicy` atau dedicated `ApplicationStatusService`, dan **wajib direturn 422** dengan pesan jelas jika transisi ilegal, bukan silent-fail.
- Setiap perubahan status **wajib** tercatat di audit log (lihat §8.1) termasuk `from_status`, `to_status`, `changed_by`.

---

## 4. Injection & Input Validation

### 4.1 Query Builder / Eloquent Only

- **Dilarang** menggunakan `DB::raw()` atau raw SQL string untuk query yang menyertakan input user, kecuali untuk kasus full-text search MySQL (`MATCH ... AGAINST`) yang **wajib** pakai parameter binding:
  ```php
  // ✅ Benar — parameter binding, bukan concatenation
  Job::whereRaw('MATCH(title, description) AGAINST(? IN BOOLEAN MODE)', [$searchTerm])->get();

  // ❌ Salah — rawan SQL injection
  Job::whereRaw("MATCH(title, description) AGAINST('$searchTerm')")->get();
  ```
- Jika terpaksa raw query kompleks (report/analytics), wajib review tambahan oleh 1 orang lain (peer review) sebelum merge, dicatat sebagai exception di PR description.

### 4.2 Form Request Validation (Wajib, Bukan Opsional)

- Semua endpoint yang menerima input **wajib** menggunakan `FormRequest` class terpisah (`StoreJobRequest`, `UpdateApplicationStatusRequest`, dll), **tidak boleh** validasi manual `$request->input()` tanpa `rules()` di controller.
- Setiap `FormRequest` wajib override `authorize()` untuk memastikan hanya role yang tepat yang bisa memakai request tersebut (defense-in-depth di atas Policy).
- Validasi tipe data ketat: `numeric`, `integer`, `in:` untuk enum (jangan hanya `string`), `exists:` untuk foreign key (`category_id => 'exists:categories,id'`) agar tidak ada orphan reference.

### 4.3 Sanitasi Input Search/Filter

- Parameter filter (`location`, `salary_min`, `salary_max`, `category`) divalidasi tipe & range-nya di Form Request sebelum masuk ke query builder — jangan pernah interpolasi langsung ke `whereRaw`.
- Untuk filter dinamis multi-kolom, gunakan `when()` chaining Eloquent (aman by design karena parameter binding otomatis):
  ```php
  Job::query()
      ->when($request->location, fn($q, $v) => $q->where('location', 'like', "%{$v}%"))
      ->when($request->salary_min, fn($q, $v) => $q->where('salary', '>=', $v))
      ->get();
  ```
- Escape wildcard karakter (`%`, `_`) pada input `LIKE` search agar user tidak bisa memakai wildcard untuk brute-force enumerasi data (`str_replace(['%', '_'], ['\%', '\_'], $input)`).

---

## 5. File Upload Security (CV Upload)

### 5.1 Validasi MIME Type Real

- **Jangan** percaya `$request->file('cv')->getClientMimeType()` (nilai ini dikirim client, bisa dipalsukan). Wajib validasi via `finfo` (membaca magic byte file):
  ```php
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $realMime = $finfo->file($file->getRealPath());
  if (!in_array($realMime, ['application/pdf'])) {
      abort(422, 'File harus berupa PDF valid.');
  }
  ```
- Laravel validation rule `mimes:pdf` sudah menggunakan deteksi berbasis konten (bukan ekstensi semata) — tetap kombinasikan dengan `finfo` check di atas sebagai defense-in-depth kedua, karena beberapa polyglot file bisa lolos satu lapis validasi saja.
- Batas ukuran file: maksimum **2MB** untuk CV (`max:2048` dalam KB di rule Laravel), ditolak di level web server juga (`upload_max_filesize` PHP, `client_max_body_size` Nginx jika VPS) agar tidak membebani server sebelum sampai ke aplikasi.

### 5.2 Filename & Path Traversal Prevention

- **Jangan pernah** pakai nama file asli dari user (`$file->getClientOriginalName()`) sebagai nama file tersimpan — rawan path traversal (`../../etc/passwd`) dan collision.
- Generate nama file random: `Str::uuid() . '.' . $file->extension()`, simpan nama asli hanya sebagai metadata display (`original_filename` kolom terpisah di tabel `applications`, di-escape saat ditampilkan agar tidak XSS).
- Simpan mapping UUID filename ↔ application record di database, jangan expose UUID filename langsung sebagai URL publik (lihat §5.3).

### 5.3 Storage & Access Control

- Disk storage: `local` (private), **bukan** `public` disk — file CV **tidak boleh** memiliki URL yang bisa diakses langsung tanpa autentikasi.
- Path: `storage/app/private/cv/{year}/{month}/{uuid}.pdf` (partisi per bulan agar direktori tidak terlalu penuh).
- Download **hanya** lewat route terautentikasi + authorized:
  ```php
  Route::get('/applications/{application}/cv', function (Application $application) {
      abort_unless(
          auth()->user()->can('viewCv', $application), 403
      );
      return Storage::disk('local')->download($application->cv_path, $application->original_filename);
  })->middleware('auth:sanctum');
  ```
- `viewCv` di `ApplicationPolicy`: hanya job seeker pemilik lamaran atau company pemilik job yang bersangkutan (atau admin) yang boleh download.
- Jika butuh temporary link (misal untuk preview di frontend tanpa auth header, seperti `<iframe>`), gunakan **Signed URL** Laravel (`URL::temporarySignedRoute()`) dengan masa berlaku pendek (misal 5 menit), bukan link permanen.

### 5.4 Virus/Malware Scanning

> Deployment target belum ditentukan — pilih salah satu opsi berikut saat environment sudah fix, dan update dokumen ini (§11).

| Opsi | Cocok untuk | Catatan |
|---|---|---|
| ClamAV (self-hosted, via `clamd` daemon + package `clamav` PHP wrapper) | VPS/Docker (kontrol penuh server) | Gratis, tapi butuh resource RAM tambahan (~1GB) & maintenance signature update |
| Cloud API scanning (misal VirusTotal API, Cloudmersive Virus Scan) | Shared hosting (tidak bisa install daemon) | Berbayar setelah quota gratis habis, ada latency tambahan saat upload, tapi zero maintenance |
| Skip scanning, andalkan validasi MIME + sandboxed storage (private disk, tidak pernah di-execute sebagai script) | MVP awal / budget terbatas | Risiko diterima jika CV hanya PDF dan tidak pernah di-render langsung oleh server (bukan di-convert pakai library yang rawan RCE) |

Minimum requirement untuk MVP: **wajib** opsi ketiga (validasi ketat + private storage) sebagai baseline, opsi ClamAV/cloud scanning ditambahkan sebagai hardening fase berikutnya begitu hosting env fix.

### 5.5 Rate Limiting Upload

- Batasi upload CV: maksimum 10 kali submit lamaran per jam per user (mencegah spam apply / disk-fill attack), pakai named rate limiter terpisah dari login (`RateLimiter::for('apply', ...)`).

---

## 6. Data Protection & Leak Prevention

### 6.1 API Response Field Hiding

- Setiap model **wajib** deklarasi `$hidden` untuk field sensitif: `password`, `remember_token`, dan untuk model `users`: `nik`, `phone_number` **tidak** otomatis di-hide total (masih perlu ditampilkan ke pemilik akun sendiri), sehingga wajib pakai **API Resource class** (`UserResource`), bukan return model langsung:
  ```php
  public function toArray($request) {
      return [
          'id' => $this->id,
          'name' => $this->name,
          'email' => $this->email,
          // NIK/phone hanya ditampilkan jika request user == resource owner atau admin
          'phone_number' => $this->when(
              $request->user()?->id === $this->id || $request->user()?->isAdmin(),
              fn() => $this->phone_number // otomatis ter-decrypt via cast, lihat §6.2
          ),
      ];
  }
  ```
- **Semua** endpoint publik/listing (misal daftar lowongan, profil perusahaan publik) **wajib** direview agar tidak accidentally menyertakan relasi yang membawa data sensitif (misal `Job::with('company.owner')` yang ikut expose email/phone owner company).

### 6.2 Enkripsi Data Sensitif (AES-256, sesuai UU PDP)

Kategori data yang **wajib** dienkripsi at-rest: `nik`, `phone_number` (jika disimpan sebagai data profil job seeker), dan field serupa yang tergolong data pribadi spesifik menurut UU PDP.

- Gunakan Laravel **encrypted cast** (memakai `APP_KEY`, AES-256-CBC dengan HMAC untuk integritas — ini adalah implementasi enkripsi Laravel secara default):
  ```php
  protected $casts = [
      'nik' => 'encrypted',
      'phone_number' => 'encrypted',
  ];
  ```
- **Trade-off penting**: kolom yang di-cast `encrypted` **tidak bisa** di-query langsung (`WHERE nik = ?` tidak akan match karena ciphertext berbeda tiap kali generate meski plaintext sama, akibat random IV). Jika butuh lookup by NIK/phone (misal cek duplikat saat register), buat kolom tambahan **blind index**: hash deterministik (`hash_hmac('sha256', $value, config('app.key'))`) disimpan di kolom terpisah (`nik_hash`), dipakai untuk `WHERE nik_hash = ?`, sedangkan kolom `nik` tetap encrypted untuk data aslinya.
- **Manajemen `APP_KEY` adalah kritikal**: jika `APP_KEY` hilang/berubah tanpa proses re-encryption, seluruh data terenkripsi menjadi tidak bisa didekripsi permanen. Wajib:
  - Backup `APP_KEY` di secret manager terpisah dari `.env` (misal password manager tim, bukan hanya di server).
  - Dokumentasikan prosedur key rotation (`php artisan key:rotate` — perlu custom command karena Laravel tidak punya built-in re-encrypt existing data, jadi butuh script migrasi manual saat rotasi).
- Data yang dikirim ke pihak ketiga (misal email notifikasi ke company berisi ringkasan pelamar) **tidak boleh** menyertakan NIK; cukup nama & CV attachment.

### 6.3 CORS & HTTPS Enforcement

- `config/cors.php`: whitelist origin eksplisit sesuai domain frontend production, **jangan** `'allowed_origins' => ['*']` terutama untuk endpoint yang pakai Sanctum cookie-based auth (kombinasi wildcard origin + credentials adalah kesalahan konfigurasi CORS yang serius).
- Force HTTPS di production: middleware `App\Http\Middleware\TrustProxies` dikonfigurasi benar (jika di belakang load balancer/reverse proxy), dan `URL::forceScheme('https')` di `AppServiceProvider` boot method.
- HSTS header (`Strict-Transport-Security`) ditambahkan via middleware atau level web server (Nginx) setelah HTTPS dipastikan stabil di production.

### 6.4 Error Handling — Jangan Expose Stack Trace

- `.env` production: `APP_DEBUG=false` (**wajib**, ini adalah salah satu penyebab kebocoran data paling umum di Laravel — stack trace bisa membocorkan query SQL, path server, bahkan `.env` value dalam beberapa kasus exception).
- Custom exception handler (`bootstrap/app.php` di Laravel 13 / `Handler.php`) agar response error production berupa pesan generik + kode error internal untuk tracing, bukan raw exception message, contoh:
  ```json
  { "message": "Terjadi kesalahan pada server.", "error_id": "a1b2c3d4" }
  ```
  `error_id` dicatat di log server (lihat §7) untuk keperluan debugging tanpa expose ke client.

---

## 7. Logging & Monitoring

### 7.1 Audit Log — Aktivitas Kritikal

Tabel `audit_logs`: `id, user_id (nullable, untuk aksi anonim/gagal login), action, auditable_type, auditable_id, old_values (json), new_values (json), ip_address, user_agent, created_at`.

Aksi yang **wajib** dicatat:
- Login gagal (termasuk email yang dicoba, untuk deteksi brute force per akun).
- Login berhasil (device/IP baru → trigger alert email ke user, lihat §2.1).
- Perubahan role/permission user (siapa yang mengubah, dari role apa ke apa).
- Approval/rejection lowongan oleh admin.
- Perubahan status lamaran (`from_status`, `to_status`, `changed_by`).
- Penghapusan data (job, user, company) — termasuk soft delete.
- Perubahan `APP_KEY`/rotasi kredensial (dicatat manual di runbook, bukan otomatis).

### 7.2 Larangan Data Sensitif di Log

- Log **tidak boleh** menyimpan: password (plaintext maupun hash), token Sanctum, isi field yang di-encrypt (`nik`, `phone_number`), isi file CV.
- Laravel log context otomatis (`Log::info()` dengan array) wajib direview agar tidak accidentally dump seluruh `$request->all()` yang bisa memuat password field saat form login gagal — gunakan `$request->except(['password', 'password_confirmation'])` jika perlu log payload request.
- Aktifkan log scrubbing di level exception handler untuk field bernama `password`, `token`, `secret`, `nik` — mask otomatis jadi `***REDACTED***` jika ikut ter-log dari exception context.

### 7.3 Monitoring & Alerting (Rekomendasi)

- Minimal: email alert ke admin untuk (a) lebih dari 10 login gagal dari 1 IP dalam 5 menit (indikasi brute force terdistribusi), (b) exception rate tinggi (indikasi serangan atau bug production).
- Jika budget memungkinkan, integrasi log ke layanan eksternal (Laravel Pail untuk lokal, atau layanan seperti Sentry/Log management) — bersifat opsional, bukan blocker MVP.

---

## 8. Dependency & Configuration Security

### 8.1 Secret Management

- `.env` **wajib** masuk `.gitignore` (verifikasi tidak pernah ter-commit di history — jika pernah ke-commit, `APP_KEY` dan seluruh credential dianggap bocor dan **wajib** rotasi total, bukan hanya hapus dari commit terbaru).
- `.env.example` hanya berisi key name tanpa value asli.
- Kredensial production (DB password, mail API key, `APP_KEY`) disimpan di secret manager platform hosting (environment variables di dashboard hosting), bukan di-hardcode di file config manapun.

### 8.2 Production Config Checklist

Checklist wajib sebelum go-live (lihat juga §10 untuk versi lengkap):
- `APP_DEBUG=false`
- `APP_ENV=production`
- `SESSION_SECURE_COOKIE=true`
- `SANCTUM_STATEFUL_DOMAINS` diisi domain frontend yang benar (bukan `localhost`)
- Rate limiter aktif di semua route sensitif (§2.1, §5.5)
- HTTPS enforced, certificate valid

### 8.3 Dependency Scanning

- Jalankan `composer audit` sebagai bagian dari CI pipeline (GitHub Actions) sebelum merge ke `main` — build gagal jika ada CVE severity high/critical pada dependency.
- Update dependency berkala (minimal review bulanan untuk security patch), terutama package `laravel/sanctum`, `laravel/framework` itu sendiri.
- Jika pakai package pihak ketiga untuk PDF processing/preview CV, pastikan versi terbaru (library parsing file rawan RCE, misalnya kasus historis di library image/PDF processing).

---

## 9. Security Testing & Verification Checklist

Checklist ini dijalankan **sebelum setiap release ke production**, idealnya sebagian otomatis via test suite (Pest/PHPUnit):

- [ ] Test IDOR: user A tidak bisa akses/modify resource user B via manipulasi ID (§3.2)
- [ ] Test mass assignment: field `role`/`status` tidak bisa di-inject via request body (§3.3)
- [ ] Test status transition ilegal ditolak (422) (§3.4)
- [ ] Test file upload: non-PDF (renamed `.pdf`) ditolak oleh `finfo` check (§5.1)
- [ ] Test file upload: path traversal filename (`../../file.pdf`) tidak menghasilkan file di luar folder target (§5.2)
- [ ] Test download CV tanpa auth → 401/403 (§5.3)
- [ ] Test rate limiting login (6x percobaan → 429) (§2.1)
- [ ] Test token expired tidak bisa dipakai lagi (§2.3)
- [ ] Test logout benar-benar revoke token (request setelah logout → 401) (§2.3)
- [ ] Test field `nik`/`phone_number` ter-enkripsi di database (query manual ke MySQL, pastikan bukan plaintext) (§6.2)
- [ ] Test response API tidak menyertakan `password`/`remember_token` (§6.1)
- [ ] `composer audit` clean dari CVE high/critical (§8.3)
- [ ] `APP_DEBUG=false` terverifikasi di environment production (§6.4, §8.2)
- [ ] CORS tidak mengizinkan `*` origin dengan credentials (§6.3)

---

## 10. Catatan Deployment-Dependent (Update Setelah Hosting Fix)

Karena target deployment **belum ditentukan**, bagian berikut perlu di-finalisasi begitu keputusan dibuat, dan dokumen ini di-update (bukan asumsi tersembunyi):

| Item | Shared Hosting (cPanel) | VPS (Ubuntu + Nginx) | Docker/Container |
|---|---|---|---|
| Virus scanning CV | Cloud API (Cloudmersive/VirusTotal) | ClamAV daemon lokal | ClamAV sebagai sidecar container |
| Queue untuk email notifikasi (PRD-05) | Queue driver `database` (cron-based worker terbatas) | `redis`/`database` dengan `supervisor` untuk worker persisten | `redis` + worker container terpisah |
| HTTPS/HSTS | Biasanya via cPanel AutoSSL | Certbot manual + Nginx config | Reverse proxy (Traefik/Nginx) + Certbot |
| File storage private disk | Pastikan folder di luar `public_html` | Bebas set path di luar webroot | Volume terpisah, tidak di image build |

---

## 11. Sign-off

| Kategori | Ditinjau oleh | Status |
|---|---|---|
| Auth & Session (§2) | | ☐ Belum |
| Authorization/IDOR (§3) | | ☐ Belum |
| Injection/Validation (§4) | | ☐ Belum |
| File Upload (§5) | | ☐ Belum |
| Data Protection/Enkripsi (§6) | | ☐ Belum |
| Logging (§7) | | ☐ Belum |
| Config/Dependency (§8) | | ☐ Belum |

*Dokumen ini adalah living document — update §10 begitu deployment target fix, dan re-run checklist §9 setiap release.*
