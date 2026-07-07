# PRD-04: File Upload & Storage

**Project:** Task Management (Job Portal) Backend
**Stack:** Laravel 13 + MySQL
**Status:** Draft v1.0
**Terkait:** PRD-01 (Core & Architecture), PRD-02 (Auth & Role), PRD-03 (Job & Application Flow), PRD-06 (Security)

---

## 1. Tujuan & Ruang Lingkup

Dokumen ini mendefinisikan spesifikasi teknis untuk fitur upload CV oleh Job Seeker saat melamar pekerjaan, meliputi:

- Validasi file (MIME type, ekstensi, ukuran)
- Strategi penyimpanan (local disk, private)
- Konvensi penamaan file
- Mekanisme akses file (signed/authenticated route)
- Retention policy (kebijakan penyimpanan & penghapusan)
- Rate limiting upload

Keputusan konfirmasi: **storage menggunakan local disk (Laravel private storage)**, bukan cloud storage (S3/Spaces), untuk versi ini.

Di luar ruang lingkup: virus/malware scanning otomatis (dicatat sebagai future consideration, lihat bagian 10).

---

## 2. Storage Architecture

### 2.1 Disk Configuration

Buat disk khusus di `config/filesystems.php`, terpisah dari disk `public` dan `local` default, supaya jelas tujuannya dan mudah diaudit:

```php
'disks' => [
    // ...
    'cv_storage' => [
        'driver' => 'local',
        'root' => storage_path('app/private/cv'),
        'serve' => false,
        'throw' => true,
    ],
],
```

Poin penting:

- Root path berada di `storage/app/private/cv`, **bukan** `storage/app/public`. Direktori ini **tidak** boleh di-symlink ke `public/` (jangan dimasukkan ke `php artisan storage:link`).
- `serve => false` memastikan disk ini tidak diekspos otomatis lewat URL publik.
- Jika di kemudian hari pindah ke cloud storage, cukup ganti driver di disk ini tanpa mengubah kode aplikasi (asal API storage yang dipakai konsisten pakai `Storage::disk('cv_storage')`).

### 2.2 Struktur Folder

```
storage/app/private/cv/
  └── {tahun}/{bulan}/{uuid}.{ext}
```

Contoh: `storage/app/private/cv/2026/07/9f2c1e2a-....pdf`

Alasan partisi per tahun/bulan: memudahkan maintenance, backup parsial, dan retention cleanup berbasis tanggal tanpa perlu scan seluruh folder.

---

## 3. Spesifikasi Validasi File

### 3.1 Aturan Validasi

| Aturan | Nilai |
|---|---|
| Ekstensi diizinkan | `pdf`, `doc`, `docx` |
| MIME type diizinkan | `application/pdf`, `application/msword`, `application/vnd.openxmlformats-officedocument.wordprocessingml.document` |
| Ukuran maksimum | 2 MB (2048 KB) |
| Jumlah file per lamaran | 1 file CV (cover letter tetap teks, bukan file) |

### 3.2 Form Request Validation

Semua validasi lewat **Form Request class**, bukan validasi manual di controller (konsisten dengan PRD-06 poin Injection & Input Validation).

```php
// app/Http/Requests/StoreApplicationRequest.php
public function rules(): array
{
    return [
        'job_id' => ['required', 'exists:jobs,id'],
        'cover_letter' => ['nullable', 'string', 'max:3000'],
        'cv_file' => [
            'required',
            'file',
            'max:2048', // KB
            'mimes:pdf,doc,docx',
        ],
    ];
}
```

`mimes:` di Laravel sudah memeriksa MIME berdasarkan isi file (lewat Symfony `finfo`), bukan hanya ekstensi nama file — ini sudah cukup kuat, **tetapi** tetap ditambah pengecekan eksplisit di service layer sebagai defense-in-depth (lihat 3.3), karena `$_FILES['type']`/nama asli tidak pernah dipercaya begitu saja.

### 3.3 Defense-in-Depth: Verifikasi MIME Real

Selain validasi Laravel, tambahkan pengecekan manual sebelum file disimpan permanen, menggunakan ekstensi PHP `fileinfo` (`finfo_file`) terhadap byte konten file yang sudah diupload ke lokasi temporary — bukan header MIME yang dikirim browser:

```php
// app/Services/CvUploadService.php
protected function assertRealMimeType(UploadedFile $file): void
{
    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $realMime = $finfo->file($file->getRealPath());

    $allowed = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    if (! in_array($realMime, $allowed, true)) {
        throw new InvalidCvFileException("Tipe file tidak valid: {$realMime}");
    }
}
```

Ini mencegah trik upload file `.exe`/`.php` yang di-rename ekstensinya menjadi `.pdf`.

### 3.4 Penolakan File

Jika validasi gagal:
- Response `422 Unprocessable Entity` dengan pesan generik (`"File CV tidak valid. Gunakan PDF/DOC/DOCX maksimal 2MB."`), **tidak** menampilkan detail internal (real MIME terdeteksi, path, dsb).
- Dicatat di log level `warning` (bukan `error`) untuk monitoring pola upaya upload mencurigakan.

---

## 4. Naming Convention

### 4.1 Format Nama File di Disk

```
{uuid}.{ext}
```

- `uuid`: `Str::uuid()` — random, tidak bisa ditebak, mencegah path traversal maupun enumerasi file (`../../etc/passwd` style attack tidak relevan karena nama asli user **tidak pernah** dipakai untuk membentuk path).
- `ext`: diambil dari ekstensi yang sudah divalidasi di whitelist (bukan dari nama asli file mentah-mentah), contoh: `pdf`.
- Nama asli file (misal `CV_John_Doe_2026.pdf`) **disimpan terpisah di database** sebagai `original_filename`, hanya untuk keperluan tampilan/download, tidak pernah dipakai sebagai path fisik.

### 4.2 Tabel Pendukung: `file_uploads`

Untuk keperluan audit dan reuse (misal 1 CV dipakai untuk banyak lamaran), disarankan tabel terpisah dari `applications`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `user_id` | FK → users | pemilik file |
| `disk` | string | contoh: `cv_storage` |
| `path` | string | `2026/07/{uuid}.pdf` |
| `original_filename` | string | nama asli untuk ditampilkan |
| `mime_type` | string | hasil deteksi real MIME |
| `size` | unsigned int | dalam bytes |
| `checksum` | string (sha256) | untuk deteksi duplikat/tamper |
| `created_at`, `updated_at` | timestamp | |

Tabel `applications` menyimpan `cv_file_id` (FK ke `file_uploads.id`) alih-alih path string langsung, supaya kontrol akses dan retention lebih terpusat.

---

## 5. Alur Upload (Flow)

1. Job Seeker submit form apply (job_id, cover_letter, cv_file) → route `POST /applications`, middleware `auth`, `role:job_seeker`.
2. `StoreApplicationRequest` menjalankan validasi dasar (ukuran, mimes, required).
3. `CvUploadService::store()`:
   a. Verifikasi real MIME (`finfo`).
   b. Generate UUID filename.
   c. Simpan file ke `Storage::disk('cv_storage')->putFileAs(...)`.
   d. Hitung checksum (`hash_file('sha256', ...)`).
   e. Insert row `file_uploads`.
4. Insert row `applications` dengan status awal `submitted`, relasi ke `file_uploads.id`.
5. Trigger event `ApplicationSubmitted` (dipakai PRD-05 untuk notifikasi email ke company & audit log).
6. Response `201 Created` ke Job Seeker.

Semua langkah 3–4 dibungkus dalam **DB transaction**, supaya jika insert `applications` gagal, file yang sudah terlanjur tersimpan bisa di-rollback/dihapus (cleanup) — mencegah orphan file.

---

## 6. Akses File (Download CV)

### 6.1 Prinsip

File CV **tidak pernah** diakses lewat URL publik statis. Semua akses melalui route yang:

1. Wajib login (`auth` middleware, via Sanctum token/session sesuai PRD-02).
2. Dicek lewat **Policy** (`FileUploadPolicy` / logic di `ApplicationPolicy`):
   - Job Seeker: hanya boleh download CV miliknya sendiri.
   - Company: hanya boleh download CV dari applications yang masuk ke job miliknya sendiri (`jobs.company_id === auth()->user()->company_id`).
   - Admin: boleh download semua (untuk moderasi/investigasi).
3. Response memakai **temporary signed URL** atau streaming langsung lewat controller (lihat 6.2).

### 6.2 Implementasi

Opsi yang direkomendasikan: **streaming lewat controller terautentikasi**, bukan signed URL yang expose langsung ke publik (karena signed URL Laravel default masih bisa diakses tanpa login selama tanda tangan & waktu valid; untuk data sensitif seperti CV pelamar kerja, kombinasi dengan auth check lebih aman):

```php
Route::middleware(['auth:sanctum'])->get(
    '/applications/{application}/cv',
    [ApplicationCvController::class, 'download']
)->name('applications.cv.download');
```

```php
public function download(Application $application)
{
    $this->authorize('downloadCv', $application); // ApplicationPolicy

    $file = $application->fileUpload;

    return Storage::disk($file->disk)->response(
        $file->path,
        $file->original_filename,
        ['Content-Type' => $file->mime_type]
    );
}
```

Jika suatu saat butuh akses sementara tanpa login penuh (misal share link terbatas ke pihak ketiga), baru gunakan `URL::temporarySignedRoute()` dengan masa berlaku pendek (misal 15 menit) **dan** tetap dibungkus policy check di controller-nya.

### 6.3 IDOR Protection

Karena `{application}` di-resolve via route model binding, wajib ada explicit `authorize()` call — **jangan** mengandalkan asumsi bahwa ID yang valid pasti milik user yang benar (ini poin IDOR di PRD-06). Policy method contoh:

```php
public function downloadCv(User $user, Application $application): bool
{
    return match ($user->role) {
        'admin' => true,
        'job_seeker' => $application->user_id === $user->id,
        'company' => $application->job->company_id === $user->company_id,
        default => false,
    };
}
```

---

## 7. Rate Limiting Upload

Untuk mencegah abuse (spam upload, DoS lewat file besar berulang):

```php
Route::middleware(['auth:sanctum', 'throttle:cv-upload'])
    ->post('/applications', [ApplicationController::class, 'store']);
```

```php
// RouteServiceProvider / AppServiceProvider
RateLimiter::for('cv-upload', function (Request $request) {
    return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
});
```

Batas disarankan: **5 upload per menit per user**, dan tambahan batas harian (misal 20/hari) jika diperlukan, dicek di service layer terhadap tabel `applications`/`file_uploads`.

---

## 8. Retention Policy

| Kondisi | Aksi |
|---|---|
| Lamaran masih aktif (`submitted`, `reviewed`) | File disimpan tanpa batas waktu |
| Lamaran `rejected`/`accepted` | File disimpan minimal 6 bulan (kebutuhan audit/dispute), setelah itu masuk antrian purge |
| User menghapus akun | File dihapus permanen dalam 30 hari (selaras kebijakan retensi data personal) |
| File orphan (upload gagal tapi row `file_uploads` sempat kebuat) | Dibersihkan oleh scheduled job harian |

### 8.1 Scheduled Job

```php
// app/Console/Kernel.php atau routes/console.php (Laravel 13 style)
Schedule::command('cv:purge-expired')->daily();
Schedule::command('cv:purge-orphans')->daily();
```

- `cv:purge-expired`: hapus file + row `file_uploads` untuk applications yang sudah final state > 6 bulan.
- `cv:purge-orphans`: hapus file fisik yang tidak punya row `file_uploads`/`applications` terkait (misal karena proses upload terputus).

Setiap penghapusan dicatat di **audit log** (lihat PRD-05) dengan detail: file id, ukuran, alasan (`expired` / `orphan` / `user_deleted`).

---

## 9. Error Handling & Logging

- Semua exception terkait upload (`InvalidCvFileException`, `FileTooLargeException`, dsb) di-catch di `app/Exceptions/Handler.php` (atau `bootstrap/app.php` untuk Laravel 13) dan diubah jadi response JSON generik di production (`APP_DEBUG=false` — tidak menampilkan stack trace).
- Log yang dicatat (level `info`): upload sukses (user_id, file_id, size, mime — **tanpa** isi file).
- Log yang dicatat (level `warning`): upload ditolak (alasan validasi, user_id, IP).
- **Tidak** mencatat konten file atau data pribadi berlebihan dalam log (selaras PRD-06 poin Logging & Monitoring).

---

## 10. Future Consideration (Out of Scope v1)

- Virus/malware scanning (misal integrasi ClamAV via queue job async sebelum file dianggap "clean").
- Migrasi ke cloud storage (S3/DigitalOcean Spaces) jika aplikasi perlu horizontal scaling multi-server.
- Preview CV di browser (PDF viewer) tanpa perlu download eksplisit.

---

## 11. Checklist Implementasi

- [ ] Disk `cv_storage` dikonfigurasi, root di luar `public`
- [ ] `StoreApplicationRequest` dengan validasi mimes + size
- [ ] `CvUploadService` dengan real MIME check (finfo)
- [ ] UUID filename generation, original filename disimpan terpisah di DB
- [ ] Tabel `file_uploads` dengan checksum
- [ ] Route download CV terautentikasi + policy check (anti-IDOR)
- [ ] Rate limiting upload (5/menit)
- [ ] Scheduled job purge expired & orphan files
- [ ] Logging upload sukses/gagal tanpa data sensitif
- [ ] Error response generik di production (no stack trace)
