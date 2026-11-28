<?php

namespace Tests\Unit;

use App\Models\AlatListrik;
use App\Models\JadwalAlat;
use App\Models\User;
use App\Services\JadwalAlatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Contoh angka dari docs/pbi/PBI-28-jadwal-alat.md. */
class JadwalAlatServiceTest extends TestCase
{
    use RefreshDatabase;

    private JadwalAlatService $service;

    private User $user;

    private AlatListrik $kipas;

    private AlatListrik $lampu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(JadwalAlatService::class);
        $this->user = User::factory()->create();
        $this->kipas = $this->buatAlat($this->user, 'Kipas', 45, 1);
        $this->lampu = $this->buatAlat($this->user, 'Lampu LED', 10, 2);
    }

    public function test_durasi_jam_dari_satu_jadwal(): void
    {
        // 20:00–23:30 = 210 menit = 3,5 jam
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:30:00');

        $this->assertEqualsWithDelta(3.5, $this->service->durasiJam($jadwal), 0.0001);
    }

    public function test_ringkasan_mingguan_kipas_sesuai_contoh(): void
    {
        // Senin 20:00–23:00 (3 jam) + Selasa 21:00–23:30 (2,5 jam) = 5,5 jam/minggu
        // 45 W × 1 × 5,5 jam ÷ 1000 = 0,2475 kWh/minggu
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $this->buatJadwal($this->kipas, 2, '21:00:00', '23:30:00');

        $kipas = $this->service->ringkasanMingguan($this->user)->firstWhere('alatId', $this->kipas->id);

        $this->assertSame('Kipas', $kipas['namaAlat']);
        $this->assertEqualsWithDelta(5.5, $kipas['jamPerMinggu'], 0.0001);
        $this->assertEqualsWithDelta(0.2475, $kipas['kwhPerMinggu'], 0.0001);
    }

    public function test_ringkasan_mingguan_lampu_dan_total(): void
    {
        // Lampu LED 10 W × 2, Senin–Jumat 18:00–22:00 → 5 × 4 jam = 20 jam
        // 10 × 2 × 20 ÷ 1000 = 0,4 kWh/minggu
        foreach (range(1, 5) as $hari) {
            $this->buatJadwal($this->lampu, $hari, '18:00:00', '22:00:00');
        }
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00'); // 3 jam → 0,135 kWh

        $ringkasan = $this->service->ringkasanMingguan($this->user);
        $lampu = $ringkasan->firstWhere('alatId', $this->lampu->id);

        $this->assertSame(['Kipas', 'Lampu LED'], $ringkasan->pluck('namaAlat')->all());
        $this->assertEqualsWithDelta(20, $lampu['jamPerMinggu'], 0.0001);
        $this->assertEqualsWithDelta(0.4, $lampu['kwhPerMinggu'], 0.0001);
        // Total: 20 + 3 = 23 jam; 0,4 + 0,135 = 0,535 kWh
        $this->assertEqualsWithDelta(23, $ringkasan->sum('jamPerMinggu'), 0.0001);
        $this->assertEqualsWithDelta(0.535, $ringkasan->sum('kwhPerMinggu'), 0.0001);
    }

    public function test_ringkasan_kosong_tanpa_jadwal(): void
    {
        $this->assertTrue($this->service->ringkasanMingguan($this->user)->isEmpty());
    }

    public function test_ringkasan_hanya_milik_user_dan_abaikan_alat_yang_dihapus(): void
    {
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $this->buatJadwal($this->lampu, 1, '18:00:00', '22:00:00');
        $this->lampu->delete(); // soft delete: jadwalnya tetap ada di tabel, tapi tidak dihitung

        $lain = User::factory()->create();
        $this->buatJadwal($this->buatAlat($lain, 'AC', 500, 1), 1, '08:00:00', '10:00:00');

        $ringkasan = $this->service->ringkasanMingguan($this->user);

        $this->assertSame(['Kipas'], $ringkasan->pluck('namaAlat')->all());
        $this->assertDatabaseCount('jadwal_alat', 3);
    }

    public function test_bertabrakan_sesuai_contoh(): void
    {
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        // Senin 22:00–23:30 alat sama → 22:00 < 23:00 dan 23:30 > 20:00 → bertabrakan
        $this->assertTrue($this->service->bertabrakan($this->user, $this->kipas->id, 1, '22:00', '23:30'));
        // Alat lain di jam yang sama → boleh
        $this->assertFalse($this->service->bertabrakan($this->user, $this->lampu->id, 1, '22:00', '23:30'));
        // Senin 23:00–23:30 bersambung → 23:00 < 23:00 salah → boleh
        $this->assertFalse($this->service->bertabrakan($this->user, $this->kipas->id, 1, '23:00', '23:30'));
        // Bersambung di depan: 19:00–20:00 → 20:00 > 20:00 salah → boleh
        $this->assertFalse($this->service->bertabrakan($this->user, $this->kipas->id, 1, '19:00', '20:00'));
        // Hari lain → boleh
        $this->assertFalse($this->service->bertabrakan($this->user, $this->kipas->id, 2, '22:00', '23:30'));
        // Rentang yang melingkupi seluruh jadwal lama → bertabrakan
        $this->assertTrue($this->service->bertabrakan($this->user, $this->kipas->id, 1, '19:00', '23:59'));
    }

    public function test_jadwal_bertabrakan_mengembalikan_jadwal_yang_ditabrak(): void
    {
        $lama = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $ditabrak = $this->service->jadwalBertabrakan($this->user, $this->kipas->id, 1, '22:00', '23:30');

        $this->assertTrue($ditabrak->is($lama));
        $this->assertNull($this->service->jadwalBertabrakan($this->user, $this->kipas->id, 1, '23:00', '23:30'));
    }

    public function test_bertabrakan_mengabaikan_kecuali_id(): void
    {
        $lama = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        // Saat mengubah jadwal itu sendiri jadi 20:00–22:00, dirinya tidak dihitung
        $this->assertFalse($this->service->bertabrakan($this->user, $this->kipas->id, 1, '20:00', '22:00', $lama->id));
    }

    public function test_bertabrakan_mengabaikan_user_lain_dan_alat_yang_dihapus(): void
    {
        $lain = User::factory()->create();
        $jadwalLain = $this->buatJadwal($this->buatAlat($lain, 'Kipas', 45, 1), 1, '20:00:00', '23:00:00');

        // alat_listrik_id milik user lain dipakai dengan user ini → tidak ada jadwal user ini → false
        $this->assertFalse($this->service->bertabrakan($this->user, $jadwalLain->alat_listrik_id, 1, '20:00', '23:00'));

        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $this->kipas->delete();

        $this->assertFalse($this->service->bertabrakan($this->user, $this->kipas->id, 1, '20:00', '23:00'));
    }

    public function test_label_jam(): void
    {
        $this->assertSame('2 jam', $this->service->labelJam(2));
        $this->assertSame('3,5 jam', $this->service->labelJam(3.5));
        $this->assertSame('2,25 jam', $this->service->labelJam(2.25));
        $this->assertSame('20 jam', $this->service->labelJam(20));
        $this->assertSame('0 jam', $this->service->labelJam(0));
    }

    public function test_format_jam(): void
    {
        $this->assertSame('20:00:00', $this->service->formatJam('20:00'));
        $this->assertSame('20:00:00', $this->service->formatJam('20:00:00'));
    }

    private function buatAlat(User $user, string $nama, int $daya, int $jumlah): AlatListrik
    {
        return AlatListrik::factory()->for($user)->create([
            'nama_alat' => $nama,
            'daya_watt' => $daya,
            'jumlah' => $jumlah,
        ]);
    }

    private function buatJadwal(AlatListrik $alat, int $hari, string $mulai, string $selesai): JadwalAlat
    {
        return JadwalAlat::factory()->create([
            'user_id' => $alat->user_id,
            'alat_listrik_id' => $alat->id,
            'hari' => $hari,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
        ]);
    }
}
