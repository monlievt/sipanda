<?php

namespace Tests\Feature;

use App\Models\Irban;
use App\Models\ObjekPenugasan;
use App\Models\Penugasan;
use App\Models\PenugasanTim;
use App\Models\TindakLanjut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KominfoSecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            \Database\Seeders\RoleSeeder::class,
            \Database\Seeders\IrbanSeeder::class,
            \Database\Seeders\MasterDataSeeder::class,
        ]);
    }

    public function test_self_registered_user_without_role_cannot_login_or_read_any_module(): void
    {
        // Simulasi akun hasil self-register (seperti temuan Diskominfo)
        $rogueUser = User::create([
            'nama'      => 'Pengawas Self Register',
            'email'     => 'uji1uxz9i@gmail.com',
            'password'  => bcrypt('Trenggalek123!'),
            'is_active' => true,
            'tipe_akun' => 'internal',
        ]);

        // 1. Ditolak saat login melalui /login
        $loginRes = $this->post('/login', [
            'email'    => 'uji1uxz9i@gmail.com',
            'password' => 'Trenggalek123!',
        ]);
        $loginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        // 2. Jika memiliki sesi aktif lama, seluruh modul baca & ekspor XLSX wajib 403 dan sesi diputus
        $protectedUrls = [
            '/dashboard',
            '/beban-kerja',
            '/kegiatan-pengawasan',
            '/penugasan',
            '/penugasan/export',
            '/pkppt',
            '/pkppt/export',
            '/tindak-lanjut',
            '/tindak-lanjut/export/all',
            '/tindak-lanjut/export/kompilasi-daerah',
            '/arsip',
        ];

        foreach ($protectedUrls as $url) {
            $res = $this->actingAs($rogueUser)->get($url);
            $res->assertStatus(403, "Endpoint {$url} seharusnya mengembalikan 403 untuk user tanpa role resmi.");
            $this->assertGuest();
        }
    }

    public function test_opd_user_cannot_login_or_access_internal_modules(): void
    {
        $opdObj = ObjekPenugasan::first() ?? ObjekPenugasan::create(['nama' => 'Dinas Pendidikan', 'kategori' => 'opd', 'is_active' => true]);

        $opdUser = User::create([
            'nama'               => 'PIC OPD Test',
            'email'              => 'pic.opd@trenggalekkab.go.id',
            'password'           => bcrypt('Trenggalek123!'),
            'is_active'          => true,
            'tipe_akun'          => 'opd',
            'objek_penugasan_id' => $opdObj->id,
        ]);
        $opdUser->assignRole('opd');

        $loginRes = $this->post('/login', [
            'email'    => 'pic.opd@trenggalekkab.go.id',
            'password' => 'Trenggalek123!',
        ]);
        $loginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($opdUser)->get('/beban-kerja')->assertStatus(403);
        $this->actingAs($opdUser)->get('/pkppt/export')->assertStatus(403);
    }

    public function test_auditor_cannot_export_or_print_other_teams_lhp_documents(): void
    {
        $irban1 = Irban::find(1);
        $irban2 = Irban::find(2);

        $auditor1 = User::create([
            'nama'      => 'Auditor Tim 1',
            'email'     => 'auditor1@trenggalekkab.go.id',
            'password'  => bcrypt('password'),
            'is_active' => true,
            'tipe_akun' => 'internal',
            'irban_id'  => $irban1->id,
        ]);
        $auditor1->assignRole('auditor');

        $auditor2 = User::create([
            'nama'      => 'Auditor Tim 2',
            'email'     => 'auditor2@trenggalekkab.go.id',
            'password'  => bcrypt('password'),
            'is_active' => true,
            'tipe_akun' => 'internal',
            'irban_id'  => $irban2->id,
        ]);
        $auditor2->assignRole('auditor');

        $penugasan2 = Penugasan::create([
            'no_spt'              => '700/888/406.008/2026',
            'uraian_penugasan'    => 'Audit Rahasia Irban II',
            'tanggal_mulai'       => now()->subDays(5),
            'tanggal_selesai'     => now()->addDays(5),
            'status'              => 'berjalan',
            'status_persetujuan'  => 'disetujui',
            'irban_id'            => $irban2->id,
            'jenis_penugasan_id'  => 1,
            'sumber_penugasan_id' => 1,
            'dibuat_oleh'         => $auditor2->id,
        ]);
        PenugasanTim::create([
            'penugasan_id' => $penugasan2->id,
            'user_id'      => $auditor2->id,
            'peran'        => 'ketua_tim',
        ]);

        $tl2 = TindakLanjut::create([
            'penugasan_id'         => $penugasan2->id,
            'no_lhp'               => '700.1.2.3/888/406.008/2026',
            'uraian_temuan'        => 'Temuan Rahasia',
            'rekomendasi'          => 'Rekomendasi Rahasia',
            'status_tindak_lanjut' => 'belum',
            'status_telaah'        => 'disetujui_inspektur',
            'dibuat_oleh'          => $auditor2->id,
        ]);

        // Auditor Irban 1 wajib ditolak (403) saat mencoba akses ekspor/cetak LHP milik tim Irban 2
        $this->actingAs($auditor1)->get(route('tindak-lanjut.export_lhp', $tl2->id))->assertStatus(403);
        $this->actingAs($auditor1)->get(route('tindak-lanjut.berita_acara', $tl2->id))->assertStatus(403);
        $this->actingAs($auditor1)->get(route('tindak-lanjut.cetak_matriks', $tl2->id))->assertStatus(403);
        $this->actingAs($auditor1)->get(route('tindak-lanjut.cetak_surat_pengantar', $tl2->id))->assertStatus(403);
    }

    public function test_dokumen_stream_enforces_default_deny_for_lhp_and_spt(): void
    {
        $this->get('/dokumen/berkas/berkas_lhp/2026/10/rahasia.pdf')->assertStatus(403);
        $this->get('/dokumen/berkas/berkas_spt/spt_rahasia.pdf')->assertStatus(403);
        $this->get('/dokumen/berkas/arsip/2026/10/bukti.pdf')->assertStatus(403);
        $this->get('/dokumen/berkas/uat_feedback_screenshots/screen.png')->assertStatus(403);
    }

    public function test_uat_feedback_rejects_invalid_base64_image_payload(): void
    {
        $response = $this->postJson(route('feedback.submit'), [
            'judul'          => 'Uji Payload Palsu',
            'deskripsi'      => 'Mengirim skrip bukan gambar pada base64',
            'kategori'       => 'bug',
            'urgensi'        => 'rendah',
            'screenshot_b64' => 'data:image/png;base64,' . base64_encode('<?php echo "not an image"; ?>'),
        ]);

        $response->assertStatus(422);
    }

    public function test_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
