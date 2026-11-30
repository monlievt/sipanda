<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    /**
     * Daftar role internal resmi Inspektorat yang diizinkan mengakses area internal (guard: web).
     */
    public const INTERNAL_ROLES = [
        'admin',
        'administrator',
        'superadmin',
        'super_admin',
        'inspektur',
        'sekretaris',
        'pelaporan',
        'sekretariat',
        'irban',
        'admin_irban',
        'auditor',
        'ppupd',
    ];

    /**
     * Daftar role pimpinan/monitoring yang berhak melihat data lintas Irban se-Kabupaten.
     */
    public const ALL_UNITS_ROLES = [
        'admin',
        'administrator',
        'superadmin',
        'super_admin',
        'inspektur',
        'sekretaris',
        'pelaporan',
    ];

    protected $fillable = [
        'nama', 'nama_tanpa_gelar', 'nip', 'email', 'no_hp',
        'password', 'google_id', 'jabatan', 'status_jabatan', 'pangkat', 'golongan',
        'irban_id', 'is_active', 'tipe_akun', 'objek_penugasan_id',
        'status_undangan', 'token_undangan', 'token_kedaluwarsa',
    ];

    protected $hidden = ['password', 'remember_token', 'token_undangan'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'token_kedaluwarsa' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
    ];

    // ─── Relasi ───────────────────────────────────────────

    public function irban()
    {
        return $this->belongsTo(Irban::class);
    }

    public function objekPenugasan()
    {
        return $this->belongsTo(ObjekPenugasan::class);
    }

    public function penugasanSebagaiTim()
    {
        return $this->belongsToMany(Penugasan::class, 'penugasan_tim', 'user_id', 'penugasan_id')
                    ->withPivot('peran');
    }

    public function penugasanDibuat()
    {
        return $this->hasMany(Penugasan::class, 'dibuat_oleh');
    }

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class);
    }

    // ─── Scope & Helper ───────────────────────────────────

    public function scopeAktif($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInternal($query)
    {
        return $query->where('tipe_akun', 'internal');
    }

    public function scopeOpd($query)
    {
        return $query->where('tipe_akun', 'opd');
    }

    /** Scope otomatis filter per Irban untuk role irban & admin_irban */
    public function scopeScopedByIrban($query, ?int $irbanId = null)
    {
        $id = $irbanId ?? auth()->user()?->irban_id;
        if ($id) {
            $query->where('irban_id', $id);
        }
        return $query;
    }

    public function isPimpinanOrAdmin(): bool
    {
        return $this->hasAnyRole(['admin', 'administrator', 'superadmin', 'super_admin', 'inspektur', 'sekretaris']);
    }

    public function canViewAllUnits(): bool
    {
        return $this->hasAnyRole(self::ALL_UNITS_ROLES);
    }

    public function isValidInternalUser(): bool
    {
        return (bool) $this->is_active
            && ! $this->isOpd()
            && $this->hasAnyRole(self::INTERNAL_ROLES);
    }

    public function isOpd(): bool
    {
        return $this->tipe_akun === 'opd';
    }

    public function getNameAttribute(): string
    {
        return $this->nama ?? '';
    }

    public function getNamaDisplayAttribute(): string
    {
        return $this->nama ?? ($this->nama_tanpa_gelar ?? '');
    }

    public function getPrefixStatusJabatanAttribute(): string
    {
        return match (strtolower($this->status_jabatan ?? 'definitif')) {
            'plt' => 'Plt. ',
            'plh' => 'Plh. ',
            'pj'  => 'Pj. ',
            default => '',
        };
    }

    public function getStatusJabatanBadgeAttribute(): string
    {
        return match (strtolower($this->status_jabatan ?? 'definitif')) {
            'plt' => 'Plt.',
            'plh' => 'Plh.',
            'pj'  => 'Pj.',
            default => 'Definitif',
        };
    }

    public function getJabatanLengkapAttribute(): string
    {
        $definitif = $this->jabatan ?: 'Pegawai';
        $status = strtolower($this->status_jabatan ?? 'definitif');

        if ($this->hasRole('inspektur')) {
            if ($status !== 'definitif') {
                $prefix = $this->prefix_status_jabatan;
                return "{$definitif} ({$prefix}Inspektur Daerah)";
            }
            return 'Inspektur Daerah';
        }

        if ($this->hasRole('irban') && $this->irban) {
            if ($status !== 'definitif') {
                $prefix = $this->prefix_status_jabatan;
                return "{$definitif} ({$prefix}{$this->irban->nama_irban})";
            }
            return $this->irban->nama_irban;
        }

        return $definitif;
    }

    public function routeNotificationForWhatsApp(): ?string
    {
        return $this->no_hp;
    }
}
