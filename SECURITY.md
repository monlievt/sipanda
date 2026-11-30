# Keamanan & Penguatan Aplikasi (SINGAWASI Web)

Dokumen ini merangkum seluruh perbaikan dan penguatan keamanan yang diterapkan pada SINGAWASI Web sebagai tindak lanjut pemeriksaan keamanan Diskominfo serta audit kode OWASP menyeluruh.

---

## 1. Penutupan Pendaftaran Mandiri Publik & Penguatan Autentikasi

- **Nonaktifkan `/register` publik:** Route bawaan Laravel Breeze `GET /register` dan `POST /register` dihapus dari `routes/auth.php`, dan `RegisteredUserController` dikunci dengan `abort(404)` sebagai *defense-in-depth*. Seluruh akun internal dibuat terpusat oleh Administrator/Sekretariat melalui `/master/users`, sedangkan akun OPD melalui undangan resmi `/master/opd-users`.
- **Middleware Gerbang Internal (`internal.active`):** `App\Http\Middleware\EnsureInternalUser` (terdaftar di `bootstrap/app.php`) diterapkan pada seluruh grup route internal `guard: web`. Setiap permintaan wajib berasal dari akun internal aktif (`is_active = true`, bukan akun OPD, dan memiliki minimal satu role resmi di `User::INTERNAL_ROLES`). Sesi lama milik akun tanpa role langsung diputus (`logout` + `session()->invalidate()`) dengan respons `403 Forbidden`.
- **Validasi Login & Google SSO:** `LoginRequest` dan `GoogleController` menolak akun OPD masuk di `/login` internal, menolak akun tanpa role internal, memeriksa `Hash::check()` sebelum `Auth::login()`, serta menyamakan pesan kegagalan login untuk mencegah *user/NIP enumeration*.

## 2. Penegakan Otorisasi Baca, Ekspor XLSX, Cetak, dan Anti-IDOR

- **Middleware Permission di `routes/web.php`:** Seluruh route baca, ekspor, dan cetak dilindungi izin Spatie sesuai `RoleSeeder`:
  - `can:dashboard.view` pada `/dashboard`
  - `can:beban_kerja.view` pada `/beban-kerja`
  - `can:pkppt.view` pada `/pkppt`, `/pkppt/export`, `/kegiatan-pengawasan`
  - `can:penugasan.view` & `can:penugasan.update_status` pada `/penugasan`, `/penugasan/export`, detail, cetak, DOCX, dan unduh berkas ST
  - `can:tindak_lanjut.view` pada `/tindak-lanjut`, `/tindak-lanjut/export/*`, detail LHP, Berita Acara, Matriks PDF, dan Surat Pengantar PDF
  - `can:bukti.verifikasi` pada `/tindak-lanjut/verifikasi-bukti` dan verifikasi bukti
  - `can:arsip.view`, `can:arsip.upload`, `can:arsip.delete` pada seluruh modul `/arsip`
  - `can:perencanaan.*` & `can:pkppt.usulkan|tetapkan` pada aksi perencanaan PKPT
  - `can:master.create` pada `/import/template/{type}`
- **Penutupan Bypass `irban_id = NULL`:** Helper `User::canViewAllUnits()` menggantikan pola `if (!$user->isPimpinanOrAdmin() && $user->irban_id)` di `BebanKerjaController`, `KegiatanPengawasanController`, `PkpptController`, `DashboardController`, `ExportController::exportPkppt`, dan `KonsultasiController`.
- **Penutupan IDOR per Dokumen:** Validasi `$tindakLanjut->canAccess($user)` dan `accessibleBy($user)` ditegakkan pada `ExportController::exportLhpMatrix`, `BeritaAcaraTlController::cetakLhp` (internal & Portal OPD) dan `cetakOpd`, `TindakLanjutController::cetakMatriksPdf` dan `cetakSuratPengantarPdf`, serta `VerifikasiBuktiController::index` dan `verifikasi`.

## 3. Proteksi Berkas Audit, Upload, Webhook, dan Rate Limiting

- **Default-Deny & Realpath Confinement (`DokumenStreamController`):** Hanya folder publik `regulasi/` yang boleh diakses tanpa login. Seluruh folder audit (`berkas_lhp/`, `berkas_spt/`, `arsip/`, `arsip_digital/`, `bukti_tl/`, `surat_pengantar/`, `berkas_konsultasi/`, `uat_feedback_screenshots/`, `private/`) wajib akun internal/OPD yang valid, disertai verifikasi `realpath` dan pemblokiran ekstensi berbahaya (`php`, `svg`, `html`, `js`, `sql`, `env`, dll.).
- **Blokir Akses Langsung `/storage` di Nginx:** `docker/nginx/nginx.conf` memblokir akses langsung (`403`) ke subfolder sensitif di bawah `/storage/`.
- **Validasi Upload Base64 (`UatFeedbackController`):** Input `screenshot_b64` dibatasi maksimal 5 MB, didekode ketat (`base64_decode(..., true)`), dan diverifikasi biner gambar nyata via `getimagesizefromstring()` (hanya PNG, JPEG, WebP); upload biasa memakai `$file->extension()`.
- **Secret Webhook & Rate Limit:** `WhatsAppWebhookController` memverifikasi header `X-Webhook-Secret` / `X-Api-Key` via `hash_equals`; endpoint publik dibatasi `throttle:20,1` (`/api/ai/ask`), `throttle:60,1` (`/api/webhook/whatsapp`), dan `throttle:10,1` (`/feedback/submit`).

## 4. Security Headers, Permission Folder, dan Integritas Domain

- **HTTP Security Headers (`App\Http\Middleware\SecurityHeaders`):** Menambahkan `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, serta `Strict-Transport-Security` pada HTTPS.
- **Perbaikan Permission Storage (`AppServiceProvider`):** Menghapus `chmod(..., 0777)` per request menjadi pembuatan direktori `0775` hanya saat belum ada.
- **Normalisasi Tautan Notifikasi (`sipanda` ke `singawasi`):** `Notifikasi::normalizeUrlTarget()`, mutator, dan accessor `resolved_url_target` menormalkan seluruh tautan notifikasi lama maupun baru ke path relatif pada host aktif.

---

## Checklist Operasional & Pembersihan VPS

### 1. Audit Akun Tanpa Role & Password Default di Database Produksi

```bash
# Cek seluruh akun tanpa role resmi (ciri akun self-register)
php artisan tinker --execute="
dump(\App\Models\User::doesntHave('roles')->get(['id','nama','email','nip','tipe_akun','created_at'])->toArray());
"

# Cek akun sampel/pegawai yang masih memakai password default seeder
php artisan tinker --execute="
\$weak = \App\Models\User::get()->filter(fn(\$u) =>
    \Illuminate\Support\Facades\Hash::check('sipanda2025', \$u->password) ||
    \Illuminate\Support\Facades\Hash::check('Admin@sipanda2025!', \$u->password)
)->map(fn(\$u) => \$u->only(['id','nama','email','tipe_akun','is_active']));
dump('AKUN MASIH PAKAI PASSWORD DEFAULT: ' . \$weak->count());
dump(\$weak->values()->toArray());
"

# Hapus akun uji Diskominfo (dan akun asing lain yang terkonfirmasi)
php artisan tinker --execute="\App\Models\User::where('email', 'uji1uxz9i@gmail.com')->delete();"

# Kosongkan seluruh sesi aktif lama
php artisan tinker --execute="\Illuminate\Support\Facades\DB::table('sessions')->truncate();"
rm -f storage/framework/sessions/*
```

### 2. Konfigurasi `.env` & Nginx Produksi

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

Aturan Nginx untuk memblokir akses langsung ke folder audit di bawah `/storage/`:
```nginx
location ~* ^/storage/(arsip|arsip_digital|bukti_tl|berkas_lhp|berkas_spt|berkas_konsultasi|surat_pengantar|uat_feedback_screenshots)/ {
    deny all;
    return 403;
}
```

### 3. Verifikasi Pasca-Deploy

```bash
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/register | head -n 1
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/beban-kerja | grep -iE "HTTP/|location:"
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/dokumen/berkas/berkas_lhp/test.pdf | head -n 1
curl -I -s https://singawasi.inspektorat.trenggalekkab.go.id/ | grep -iE "x-frame-options|x-content-type-options|referrer-policy|permissions-policy|strict-transport-security"
```
