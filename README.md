# SINGAWASI Web

**Sistem Informasi Pengawasan Terintegrasi** milik **Inspektorat Daerah Kabupaten Trenggalek** (`https://singawasi.inspektorat.trenggalekkab.go.id`).

Aplikasi ini mengelola seluruh siklus pengawasan internal pemerintah daerah secara terpadu: Perencanaan PKPT (N-1), PKPPT Tahunan, Penugasan Surat Perintah Tugas (SPT), Monitoring Realisasi Kegiatan Pengawasan, Beban Kerja Personil, Matriks Tindak Lanjut Hasil Pengawasan (TLHP), Portal OPD Eksternal (unggah & verifikasi bukti tindak lanjut dua arah), Arsip Digital, Ikhtisar Laporan Hasil Pengawasan (ILHP), serta Bank Regulasi dan FAQ Publik.

---

## Arsitektur & Stack Teknologi

- **Backend:** Laravel 13 (PHP 8.3+), Spatie Laravel Permission (RBAC), Laravel Socialite (Google SSO)
- **Frontend:** Blade, Livewire 4, Alpine.js, Tailwind CSS v4 (Vite 8)
- **Database:** MySQL 8 (produksi) / SQLite in-memory (pengujian PHPUnit)
- **Ekspor Dokumen:** PhpSpreadsheet (`.xlsx`) & PHPWord (`.docx`)
- **Spesifikasi Desain:** [DESIGN.md](DESIGN.md) (Hybrid Institutional Ledger: presisi ledger, kanvas kertas hangat, aksen Emerald Inspektorat, mode terang & gelap, verifikasi WCAG AA)

---

## Ringkasan Penguatan & Perbaikan Keamanan (Tindak Lanjut Audit Diskominfo)

Seluruh temuan pemeriksaan keamanan Diskominfo beserta hasil audit kode OWASP menyeluruh telah ditutup secara berlapis pada aplikasi ini:

### 1. Penutupan Pendaftaran Mandiri Publik & Penguatan Autentikasi
- **Nonaktifkan `/register` publik:** Route bawaan Laravel Breeze `GET /register` dan `POST /register` dihapus dari `routes/auth.php`, dan `RegisteredUserController` dikunci dengan `abort(404)` sebagai *defense-in-depth*. Seluruh akun internal dibuat terpusat oleh Administrator/Sekretariat melalui `/master/users`, sedangkan akun OPD melalui mekanisme undangan resmi `/master/opd-users`.
- **Middleware Gerbang Internal (`internal.active`):** Ditambahkan `App\Http\Middleware\EnsureInternalUser` (didaftarkan di `bootstrap/app.php`) pada seluruh grup route internal `guard: web`. Setiap permintaan wajib berasal dari akun internal aktif (`is_active = true`, bukan akun OPD, dan memiliki minimal satu role resmi dalam `User::INTERNAL_ROLES`). Jika sesi lama milik akun tanpa role (misal hasil self-register) mencoba mengakses halaman apa pun, sesi langsung diputus (`logout` + `session()->invalidate()`) dan dikembalikan `403 Forbidden`.
- **Validasi Login & Google SSO:** `LoginRequest` dan `GoogleController` menolak akun OPD (`tipe_akun = 'opd'`) masuk di `/login` internal, menolak akun tanpa role internal, memverifikasi `Hash::check()` sebelum `Auth::login()`, serta menyamakan pesan kegagalan kredensial (`Email/NIP atau kata sandi yang Anda masukkan tidak valid.`) untuk mencegah *user/NIP enumeration*.

### 2. Penegakan Otorisasi Baca, Ekspor XLSX, Cetak, dan Anti-IDOR
- **Penegakan Middleware Permission di `routes/web.php`:** Seluruh endpoint baca, ekspor, dan cetak dilindungi middleware izin Spatie sesuai matriks `RoleSeeder`:
  - `can:dashboard.view` pada `/dashboard`
  - `can:beban_kerja.view` pada `/beban-kerja`
  - `can:pkppt.view` pada `/pkppt`, `/pkppt/export`, `/kegiatan-pengawasan`
  - `can:penugasan.view` & `can:penugasan.update_status` pada `/penugasan`, `/penugasan/export`, detail, cetak, DOCX, dan unduh berkas ST
  - `can:tindak_lanjut.view` pada `/tindak-lanjut`, `/tindak-lanjut/export/*`, detail LHP, Berita Acara, Matriks PDF, dan Surat Pengantar PDF
  - `can:bukti.verifikasi` pada `/tindak-lanjut/verifikasi-bukti` dan aksi verifikasi bukti
  - `can:arsip.view`, `can:arsip.upload`, `can:arsip.delete` pada seluruh modul `/arsip`
  - `can:perencanaan.*` & `can:pkppt.usulkan|tetapkan` pada aksi POST perencanaan PKPT
  - `can:master.create` pada `/import/template/{type}`
- **Penutupan Bug Bypass `irban_id = NULL`:** Helper `User::canViewAllUnits()` (`admin`, `administrator`, `superadmin`, `super_admin`, `inspektur`, `sekretaris`, `pelaporan`) menggantikan pemeriksaan `if (!$user->isPimpinanOrAdmin() && $user->irban_id)` di `BebanKerjaController`, `KegiatanPengawasanController`, `PkpptController`, `DashboardController`, `ExportController::exportPkppt`, dan `KonsultasiController`. User non-pimpinan tanpa `irban_id` tidak lagi dapat lolos melihat data seluruh Irban.
- **Penutupan IDOR per Dokumen:** Otorisasi `$tindakLanjut->canAccess($user)` dan `accessibleBy($user)` kini ditegakkan pada:
  - `ExportController::exportLhpMatrix` (`/tindak-lanjut/export/lhp/{id}`)
  - `BeritaAcaraTlController::cetakLhp` (baik jalur internal `web` maupun Portal OPD `opd`) dan `cetakOpd`
  - `TindakLanjutController::cetakMatriksPdf` dan `cetakSuratPengantarPdf`
  - `VerifikasiBuktiController::index` dan `verifikasi`

### 3. Proteksi Berkas Audit, Upload, Webhook, dan Rate Limiting
- **Default-Deny & Realpath Confinement di `DokumenStreamController`:** Kebijakan akses berkas diubah menjadi *default-deny*. Hanya folder publik `regulasi/` yang boleh diakses tanpa login. Seluruh folder berkas sensitif (`berkas_lhp/`, `berkas_spt/`, `arsip/`, `arsip_digital/`, `bukti_tl/`, `surat_pengantar/`, `berkas_konsultasi/`, `uat_feedback_screenshots/`, `private/`) wajib autentikasi akun internal/OPD yang valid, disertai validasi `realpath` terhadap root storage dan pemblokiran ekstensi berbahaya (`php`, `svg`, `html`, `js`, `sql`, `env`, dll.).
- **Blokir Akses Langsung `/storage` di Nginx:** `docker/nginx/nginx.conf` memblokir akses langsung (`403`) ke subfolder sensitif di bawah `/storage/` agar tidak dapat melewati middleware Laravel.
- **Validasi Upload Base64 di `UatFeedbackController`:** Input `screenshot_b64` dibatasi maksimal 5 MB, didekode secara ketat (`base64_decode(..., true)`), dan diverifikasi isi binernya via `getimagesizefromstring()` hanya untuk MIME `image/png`, `image/jpeg`, dan `image/webp`; upload file biasa menggunakan ekstensi hasil validasi MIME (`$file->extension()`).
- **Verifikasi Secret Webhook & Rate Limit:** `WhatsAppWebhookController` memverifikasi header `X-Webhook-Secret` / `X-Api-Key` menggunakan `hash_equals` bila `WAHA_WEBHOOK_SECRET` dikonfigurasi; endpoint publik diberi batas laju (`throttle:20,1` pada `/api/ai/ask`, `throttle:60,1` pada `/api/webhook/whatsapp`, `throttle:10,1` pada `/feedback/submit`).

### 4. Security Headers, Permission Folder, dan Integritas Domain
- **HTTP Security Headers Middleware (`App\Http\Middleware\SecurityHeaders`):** Menambahkan header `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, dan `Strict-Transport-Security` (saat HTTPS aktif) pada seluruh respons aplikasi.
- **Perbaikan Permission Storage (`AppServiceProvider`):** Menghapus `chmod(..., 0777)` (*world-writable*) yang berjalan di setiap request dan menggantinya dengan pembuatan direktori aman `0775` hanya saat direktori belum ada.
- **Normalisasi Tautan Notifikasi & Migrasi Domain (`sipanda` ke `singawasi`):** `Notifikasi::normalizeUrlTarget()`, mutator `setUrlTargetAttribute`, dan accessor `resolved_url_target` memastikan seluruh notifikasi lama maupun baru mengarah ke path relatif pada host aktif (`singawasi.inspektorat.trenggalekkab.go.id`), mencegah redirect ke domain lama maupun *open redirect*.

### 5. Pengujian Otomatis Keamanan
- `tests/Feature/KominfoSecurityAuditTest.php`: Memverifikasi penolakan login & blokir `403` + pemutusan sesi akun tanpa role pada seluruh modul baca & ekspor XLSX, pemblokiran akun OPD di area internal, anti-IDOR ekspor/cetak LHP antar tim, kebijakan *default-deny* `DokumenStreamController`, penolakan payload base64 palsu, serta keberadaan HTTP Security Headers.
- `tests/Feature/Auth/RegistrationTest.php`: Memverifikasi `/register` (GET & POST) mengembalikan `404`.
- `tests/Feature/NotifikasiRedirectTest.php`: Memverifikasi normalisasi URL notifikasi domain lama ke host aktif.

---

## Panduan Deployment & Checklist Hardening VPS

### 1. Pull & Deploy Kode Terbaru
```bash
cd /path/ke/sipanda
git pull origin main
bash deploy.sh
php artisan permission:cache-reset
```
*(Jika menggunakan Docker Compose, jalankan dengan awalan `docker compose exec app`.)*

### 2. Audit & Pembersihan Akun Asing / Default di Database Produksi
Jalankan audit berikut pada server produksi setelah deploy:

```bash
# 1. Cek seluruh akun tanpa role resmi (ciri akun hasil self-register)
php artisan tinker --execute="
dump(\App\Models\User::doesntHave('roles')->get(['id','nama','email','nip','tipe_akun','created_at'])->toArray());
"

# 2. Cek akun sampel/default yang masih memakai password bawaan seeder (sipanda2025 / Admin@sipanda2025!)
php artisan tinker --execute="
\$weak = \App\Models\User::get()->filter(fn(\$u) =>
    \Illuminate\Support\Facades\Hash::check('sipanda2025', \$u->password) ||
    \Illuminate\Support\Facades\Hash::check('Admin@sipanda2025!', \$u->password)
)->map(fn(\$u) => \$u->only(['id','nama','email','tipe_akun','is_active']));
dump('AKUN MASIH PAKAI PASSWORD DEFAULT: ' . \$weak->count());
dump(\$weak->values()->toArray());
"

# 3. Hapus akun uji Diskominfo (dan akun asing lain yang terverifikasi bukan pegawai/OPD)
php artisan tinker --execute="\App\Models\User::where('email', 'uji1uxz9i@gmail.com')->delete();"

# 4. Kosongkan seluruh sesi aktif lama
php artisan tinker --execute="\Illuminate\Support\Facades\DB::table('sessions')->truncate();"
rm -f storage/framework/sessions/*
```

> **Tindak Lanjut Password Default:** Jika perintah #2 menemukan akun sampel (seperti `pic.dinkes@trenggalek.go.id`) yang tidak dipakai di produksi, nonaktifkan atau hapus. Untuk akun pegawai aktif yang masih memakai password awal `sipanda2025`, wajib segera dilakukan reset kata sandi.

### 3. Checklist `.env` & Web Server Produksi (VPS)
Pastikan konfigurasi berikut aktif di `.env` produksi:
```env
APP_NAME="SINGAWASI"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://singawasi.inspektorat.trenggalekkab.go.id

SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
WAHA_WEBHOOK_SECRET="ganti_dengan_string_acak_minimal_32_karakter"
```

Jika VPS menggunakan Nginx/Apache di luar Docker, tambahkan aturan blokir akses langsung ke folder audit di bawah `/storage/`:
```nginx
location ~* ^/storage/(arsip|arsip_digital|bukti_tl|berkas_lhp|berkas_spt|berkas_konsultasi|surat_pengantar|uat_feedback_screenshots)/ {
    deny all;
    return 403;
}
```

### 4. Verifikasi Pasca-Deploy
```bash
# Wajib 404 (self-register tertutup)
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/register | head -n 1

# Wajib 302 ke /login
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/beban-kerja | grep -iE "HTTP/|location:"

# Wajib 403 (default-deny dokumen audit)
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/dokumen/berkas/berkas_lhp/test.pdf | head -n 1

# Cek HTTP Security Headers
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/ | grep -iE "x-frame-options|x-content-type-options|referrer-policy|permissions-policy|strict-transport-security"

# Jalankan suite test keamanan (menggunakan SQLite :memory: sesuai phpunit.xml)
php artisan test --filter="KominfoSecurityAuditTest|RegistrationTest|NotifikasiRedirectTest|RolePermissionsAndAccessControlTest|TindakLanjutExportScopeTest"
```

---

## Dokumentasi Terkait
- [DESIGN.md](DESIGN.md) : Spesifikasi Sistem Desain Hybrid SINGAWASI (token warna, tipografi, aksesibilitas WCAG AA)
- [anti-slop/audit-001-followup-2026-11-23.md](anti-slop/audit-001-followup-2026-11-23.md) : Laporan audit kualitas antarmuka & aksesibilitas seluruh 81 view Blade
- `docs/` : Blueprint teknis, PRD, ERD, panduan pengujian, dan buku panduan pengguna
