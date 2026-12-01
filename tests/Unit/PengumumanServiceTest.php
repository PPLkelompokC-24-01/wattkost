<?php

namespace Tests\Unit;

use App\Models\Pengumuman;
use App\Models\User;
use App\Services\PengumumanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** PBI 29 — contoh dari docs/pbi/PBI-29-pengumuman.md. "Hari ini" = 15 Okt 2026. */
class PengumumanServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_aktif_sesuai_contoh_spesifikasi(): void
    {
        $this->contohSpesifikasi();

        $aktif = $this->service()->aktif();

        // urut tampil_mulai terbaru: 14 Okt lalu 1 Okt
        $this->assertSame(['Pemadaman bergilir', 'Tarif triwulan IV'], $aktif->pluck('judul')->all());
    }

    public function test_status_sesuai_contoh_spesifikasi(): void
    {
        $data = $this->contohSpesifikasi();

        $this->assertSame('aktif', $this->service()->status($data['pemadaman']));
        $this->assertSame('aktif', $this->service()->status($data['tarif']));
        $this->assertSame('terjadwal', $this->service()->status($data['libur']));
        $this->assertSame('berakhir', $this->service()->status($data['pemeliharaan']));
    }

    public function test_batas_tanggal_mulai_dan_sampai_ikut_aktif(): void
    {
        $mulaiHariIni = $this->buat('Mulai hari ini', '2026-10-15', '2026-10-20');
        $selesaiHariIni = $this->buat('Selesai hari ini', '2026-10-10', '2026-10-15');
        $mulaiBesok = $this->buat('Mulai besok', '2026-10-16', null);
        $selesaiKemarin = $this->buat('Selesai kemarin', '2026-10-01', '2026-10-14');

        $this->assertSame(['Mulai hari ini', 'Selesai hari ini'], $this->service()->aktif()->pluck('judul')->all());

        $this->assertSame('aktif', $this->service()->status($mulaiHariIni));
        $this->assertSame('aktif', $this->service()->status($selesaiHariIni));
        $this->assertSame('terjadwal', $this->service()->status($mulaiBesok));
        $this->assertSame('berakhir', $this->service()->status($selesaiKemarin));
    }

    public function test_aktif_dibatasi_3_secara_bawaan(): void
    {
        foreach (range(1, 5) as $i) {
            $this->buat("Pengumuman {$i}", "2026-10-0{$i}", null);
        }

        $this->assertSame(['Pengumuman 5', 'Pengumuman 4', 'Pengumuman 3'], $this->service()->aktif()->pluck('judul')->all());
        $this->assertCount(5, $this->service()->aktif(batas: 10));
    }

    public function test_tanggal_mulai_sama_urut_id_terbaru(): void
    {
        $this->buat('Dibuat duluan', '2026-10-10', null);
        $this->buat('Dibuat belakangan', '2026-10-10', null);

        $this->assertSame(['Dibuat belakangan', 'Dibuat duluan'], $this->service()->aktif()->pluck('judul')->all());
    }

    public function test_hari_ini_bisa_diganti_lewat_parameter(): void
    {
        $data = $this->contohSpesifikasi();
        $tanggal = Carbon::parse('2026-12-25');

        // 25 Des: libur akhir tahun (20–31 Des) mulai aktif, pemadaman (14–16 Okt) sudah berakhir
        $this->assertSame(['Libur akhir tahun', 'Tarif triwulan IV'], $this->service()->aktif($tanggal)->pluck('judul')->all());
        $this->assertSame('aktif', $this->service()->status($data['libur'], $tanggal));
        $this->assertSame('berakhir', $this->service()->status($data['pemadaman'], $tanggal));
    }

    public function test_tidak_ada_pengumuman_aktif_hasil_kosong(): void
    {
        $this->buat('Pemeliharaan server', '2026-10-01', '2026-10-10');

        $this->assertTrue($this->service()->aktif()->isEmpty());
    }

    /** @return array{pemadaman: Pengumuman, tarif: Pengumuman, libur: Pengumuman, pemeliharaan: Pengumuman} */
    private function contohSpesifikasi(): array
    {
        return [
            'pemadaman' => $this->buat('Pemadaman bergilir', '2026-10-14', '2026-10-16'),
            'tarif' => $this->buat('Tarif triwulan IV', '2026-10-01', null),
            'libur' => $this->buat('Libur akhir tahun', '2026-12-20', '2026-12-31'),
            'pemeliharaan' => $this->buat('Pemeliharaan server', '2026-10-01', '2026-10-10'),
        ];
    }

    private function buat(string $judul, string $mulai, ?string $sampai): Pengumuman
    {
        return Pengumuman::factory()->create([
            'judul' => $judul,
            'tampil_mulai' => $mulai,
            'tampil_sampai' => $sampai,
            'dibuat_oleh' => $this->admin->id,
        ]);
    }

    private function service(): PengumumanService
    {
        return app(PengumumanService::class);
    }
}
