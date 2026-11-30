<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class DokumenStreamController extends Controller
{
    /**
     * Satu-satunya prefix folder yang diizinkan diakses publik tanpa login.
     * Seluruh direktori lain (berkas_lhp, berkas_spt, arsip, bukti_tl, konsultasi, dsb.)
     * dilindungi secara default-deny dan wajib autentikasi resmi.
     */
    private const PUBLIC_PREFIXES = [
        'regulasi',
    ];

    /**
     * Stream / Tampilkan file dokumen secara inline (PDF / Gambar) tanpa terkena Apache 403 Forbidden.
     */
    public function stream(Request $request): Response
    {
        $path = $request->query('path');
        $download = $request->boolean('download', false);

        return $this->resolveAndServe($path, $download);
    }

    /**
     * Stream berdasarkan path parameter URL: /dokumen/berkas/{path}
     */
    public function streamPath(Request $request, string $path): Response
    {
        $download = $request->boolean('download', false);

        return $this->resolveAndServe($path, $download);
    }

    /**
     * Cari file fisik di direktori storage yang diizinkan lalu sajikan dengan header keamanan inline.
     */
    protected function resolveAndServe(?string $rawPath, bool $forceDownload): Response
    {
        if (! $rawPath) {
            abort(404, 'Path dokumen tidak diberikan.');
        }

        // Bersihkan prefix /storage/ atau storage/
        $cleanPath = ltrim($rawPath, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        // 1. Mencegah directory traversal attack & null bytes
        if (str_contains($cleanPath, '..') || str_contains($cleanPath, "\0") || str_contains($cleanPath, '\\')) {
            abort(403, 'Akses path tidak valid.');
        }

        // 2. Blokir ekstensi file berbahaya yang tidak boleh di-stream
        $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
        $blockedExtensions = ['php', 'phtml', 'phar', 'exe', 'sh', 'bat', 'env', 'sql', 'key', 'pem', 'log', 'sqlite', 'sqlite3', 'htaccess', 'svg', 'html', 'htm', 'js'];
        if ($ext === '' || in_array($ext, $blockedExtensions, true)) {
            abort(403, 'Format berkas tidak diizinkan untuk diakses langsung.');
        }

        // 3. Kebijakan Otorisasi Default-Deny: hanya folder publik terdaftar yang boleh tanpa login
        $isPublicAllowed = false;
        foreach (self::PUBLIC_PREFIXES as $prefix) {
            if (str_starts_with($cleanPath, $prefix . '/')) {
                $isPublicAllowed = true;
                break;
            }
        }

        if (! $isPublicAllowed) {
            $webUser = auth('web')->user();
            $opdUser = auth('opd')->user();
            $hasValidWeb = $webUser && $webUser->isValidInternalUser();
            $hasValidOpd = $opdUser && (bool) $opdUser->is_active && $opdUser->isOpd();

            if (! $hasValidWeb && ! $hasValidOpd) {
                abort(403, 'Akses ditolak: Anda tidak memiliki otorisasi untuk mengakses dokumen ini.');
            }
        }

        // 4. Batasi pencarian file dengan verifikasi realpath confinement terhadap root yang sah
        $allowedRoots = array_filter([
            realpath(Storage::disk('public')->path('')),
            realpath(storage_path('app/public')),
            realpath(storage_path('app/private')),
            realpath(public_path('storage')),
        ]);

        $candidates = [
            Storage::disk('public')->path($cleanPath),
            storage_path('app/public/' . $cleanPath),
            storage_path('app/private/' . $cleanPath),
            public_path('storage/' . $cleanPath),
        ];

        $targetFile = null;
        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if (! $real || ! is_file($real)) {
                continue;
            }

            foreach ($allowedRoots as $root) {
                if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    $targetFile = $real;
                    break 2;
                }
            }
        }

        if (! $targetFile) {
            abort(404, 'Berkas dokumen fisik tidak ditemukan di server.');
        }

        $mimeType = mime_content_type($targetFile) ?: 'application/octet-stream';
        $filename = basename($targetFile);

        if ($ext === 'pdf') {
            $mimeType = 'application/pdf';
        }

        $headers = [
            'Content-Type'           => $mimeType,
            'Content-Disposition'    => ($forceDownload ? 'attachment' : 'inline') . '; filename="' . addslashes($filename) . '"',
            'Cache-Control'          => $isPublicAllowed ? 'public, max-age=3600' : 'private, no-store, no-transform',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
        ];

        if ($forceDownload) {
            return response()->download($targetFile, $filename, $headers);
        }

        return response()->file($targetFile, $headers);
    }
}
