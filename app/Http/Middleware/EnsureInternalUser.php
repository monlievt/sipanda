<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureInternalUser
{
    /**
     * Pastikan pengguna pada area internal (guard: web) adalah akun pegawai internal
     * yang aktif dan memiliki role resmi Inspektorat.
     * Memutus sesi lama milik akun tanpa role (misal hasil self-register) atau akun OPD.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user || ! $user->isValidInternalUser()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akses ditolak: akun Anda tidak memiliki otorisasi internal Inspektorat.',
                ], 403);
            }

            abort(403, 'Akses ditolak: akun Anda tidak memiliki otorisasi internal Inspektorat. Silakan hubungi Administrator.');
        }

        return $next($request);
    }
}
