# SINGAWASI Web

**Sistem Informasi Pengawasan Terintegrasi** milik Inspektorat Daerah Kabupaten Trenggalek (`https://singawasi.inspektorat.trenggalekkab.go.id`).

## Modul Utama

- **Perencanaan & PKPPT:** Siklus perencanaan PKPT (N-1), PKPPT tahunan, dan monitoring realisasi kegiatan pengawasan.
- **Penugasan (SPT):** Manajemen Surat Perintah Tugas, verifikasi berjenjang, beban kerja personil, cetak naskah dinas, dan ekspor `.docx`/`.xlsx`.
- **Tindak Lanjut (TLHP) & Portal OPD:** Pemantauan rekomendasi LHP, unggah bukti dan verifikasi dua arah bersama Perangkat Daerah, setoran kas daerah, serta cetak Berita Acara dan Matriks TLHP.
- **Pelaporan & Arsip:** Ikhtisar Laporan Hasil Pengawasan (ILHP), Arsip Digital terpusat, Bank Regulasi, dan FAQ Publik.

## Stack Teknologi

- **Backend:** Laravel 13 (PHP 8.3+), Spatie Laravel Permission, Laravel Socialite (Google SSO)
- **Frontend:** Blade, Livewire 4, Alpine.js, Tailwind CSS v4 (Vite 8)
- **Database:** MySQL 8 (produksi) / SQLite in-memory (pengujian)
- **Dokumen:** PhpSpreadsheet (`.xlsx`) & PHPWord (`.docx`)

## Instalasi Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
```

## Deployment Produksi

```bash
git pull origin main
bash deploy.sh
php artisan permission:cache-reset
```

## Penguatan Keamanan

Seluruh temuan audit keamanan Diskominfo dan penguatan OWASP telah diterapkan pada aplikasi:

- Pendaftaran mandiri publik (`/register`) dinonaktifkan; seluruh akun internal dikelola oleh Admin/Sekretariat.
- Middleware `internal.active` dan izin `can:*` ditegakkan pada seluruh route baca, mutasi, cetak, dan ekspor `.xlsx`.
- Penutupan celah bypass wilayah (`irban_id = null`) dan IDOR pada ekspor LHP, Berita Acara, Matriks PDF, serta verifikasi bukti.
- Proteksi berkas audit secara *default-deny* di `DokumenStreamController`, blokir akses langsung `/storage` di Nginx, validasi ketat upload base64, verifikasi secret webhook, rate limiting, dan HTTP Security Headers.
- Normalisasi tautan notifikasi ke path relatif untuk migrasi domain ke `singawasi.inspektorat.trenggalekkab.go.id`.

Detail lengkap perbaikan, checklist `.env` produksi, dan langkah audit/pembersihan di VPS tersedia di [SECURITY.md](SECURITY.md).

## Pengujian

```bash
php artisan test --filter="KominfoSecurityAuditTest|RegistrationTest|NotifikasiRedirectTest|RolePermissionsAndAccessControlTest|TindakLanjutExportScopeTest"
```

## Dokumentasi Terkait

- [SECURITY.md](SECURITY.md) : Rincian penguatan keamanan, checklist VPS, dan panduan verifikasi audit
- [DESIGN.md](DESIGN.md) : Spesifikasi Sistem Desain Hybrid SINGAWASI (WCAG AA, mode terang & gelap)
- `docs/` : Blueprint teknis, PRD, ERD, panduan pengujian, dan buku panduan pengguna
