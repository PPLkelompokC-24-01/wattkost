<?php

namespace Tests\Unit;

use App\Models\PesertaTantangan;
use App\Models\Tantangan;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI 21 — contoh angka dari docs/pbi/PBI-21-leaderboard.md (hari ini Kamis 15 Okt 2026, Senin minggu ini 12 Okt).
 * A: 250 (10 Okt) + 100 (1 Okt) · B: 250 (12 Okt) · C: 250 (14 Sep) · D (penonton): 100 (13 Okt).
 */
class LeaderboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private LeaderboardService $service;

    private User $a;

    private User $b;

    private User $c;

    private User $d;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->service = app(LeaderboardService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_periode_bulan_sesuai_contoh(): void
    {
        $this->siapkanContoh();

        $hasil = $this->service->peringkat($this->d, 'bulan');

        // C (14 Sep) di luar Oktober → tidak muncul
        $this->assertSame('bulan', $hasil->periode);
        $this->assertSame([[1, 350], [2, 250], [3, 100]], $this->peringkatDanPoin($hasil->baris));
        $this->assertSame($this->service->namaSamaran($this->a), $hasil->baris[0]['nama']);
        $this->assertSame(2, $hasil->baris[0]['jumlahBerhasil']);
        $this->assertSame('Saya', $hasil->baris[2]['nama']);
        $this->assertTrue($hasil->baris[2]['adalahSaya']);
        $this->assertSame(3, $hasil->totalPeserta);
    }

    public function test_periode_semua_peringkat_sama_untuk_poin_sama(): void
    {
        $this->siapkanContoh();

        $hasil = $this->service->peringkat($this->d, 'semua');

        // B dan C sama-sama 250 → peringkat 2, D lompat ke 4. B tampil dulu (user_id lebih kecil).
        $this->assertSame([[1, 350], [2, 250], [2, 250], [4, 100]], $this->peringkatDanPoin($hasil->baris));
        $this->assertSame($this->service->namaSamaran($this->b), $hasil->baris[1]['nama']);
        $this->assertSame($this->service->namaSamaran($this->c), $hasil->baris[2]['nama']);
        $this->assertSame(4, $hasil->posisiSaya['peringkat']);
        $this->assertSame(4, $hasil->totalPeserta);
    }

    public function test_periode_minggu_mulai_senin(): void
    {
        $this->siapkanContoh();

        $hasil = $this->service->peringkat($this->d, 'minggu');

        // 12–15 Okt: B 250 (12 Okt), D 100 (13 Okt). A (10 Okt, Sabtu minggu lalu) tidak masuk.
        $this->assertSame([[1, 250], [2, 100]], $this->peringkatDanPoin($hasil->baris));
        $this->assertSame($this->service->namaSamaran($this->b), $hasil->baris[0]['nama']);
        $this->assertSame(['peringkat' => 2, 'nama' => 'Saya', 'poin' => 100, 'jumlahBerhasil' => 1, 'adalahSaya' => true], $hasil->posisiSaya);
    }

    public function test_hari_ini_sampai_akhir_hari_dan_periode_default_bulan(): void
    {
        $user = User::factory()->create();
        $this->berhasil($user, 100, '2026-10-15 23:30:00'); // masih hari ini → masuk
        $this->berhasil($user, 50, '2026-10-16 08:00:00');  // besok → tidak masuk minggu/bulan

        $this->assertSame(100, $this->service->peringkat($user)->posisiSaya['poin']);
        $this->assertSame(100, $this->service->peringkat($user, 'minggu')->posisiSaya['poin']);
        $this->assertSame(150, $this->service->peringkat($user, 'semua')->posisiSaya['poin']);
    }

    public function test_periode_tidak_dikenal_dianggap_bulan(): void
    {
        $this->siapkanContoh();

        $hasil = $this->service->peringkat($this->d, 'tahun');

        $this->assertSame('bulan', $hasil->periode);
        $this->assertSame([[1, 350], [2, 250], [3, 100]], $this->peringkatDanPoin($hasil->baris));
    }

    public function test_admin_yang_punya_poin_tidak_muncul(): void
    {
        $this->siapkanContoh();
        $admin = User::factory()->admin()->create();
        $this->berhasil($admin, 1000, '2026-10-14 09:00:00');

        $hasil = $this->service->peringkat($this->d, 'bulan');

        $this->assertSame([[1, 350], [2, 250], [3, 100]], $this->peringkatDanPoin($hasil->baris));
        $this->assertNotContains($this->service->namaSamaran($admin), $hasil->baris->pluck('nama'));
    }

    public function test_admin_sebagai_penonton_tidak_tampil_sebagai_saya(): void
    {
        $this->siapkanContoh();
        $admin = User::factory()->admin()->create();
        $this->berhasil($admin, 1000, '2026-10-14 09:00:00');

        $hasil = $this->service->peringkat($admin, 'bulan');

        $this->assertNull($hasil->posisiSaya);
        $this->assertFalse($hasil->baris->contains('adalahSaya', true));
        $this->assertNotContains('Saya', $hasil->baris->pluck('nama'));
        $this->assertCount(3, $hasil->baris);
    }

    public function test_poin_sama_urut_jumlah_berhasil_tapi_peringkat_tetap_sama(): void
    {
        $y = User::factory()->create(); // id lebih kecil
        $x = User::factory()->create();
        $this->berhasil($y, 200, '2026-10-05 09:00:00');
        $this->berhasil($x, 100, '2026-10-05 09:00:00');
        $this->berhasil($x, 100, '2026-10-06 09:00:00');

        $hasil = $this->service->peringkat($x, 'bulan');

        // X (2 tantangan) tampil di atas Y (1 tantangan), tetapi keduanya peringkat 1 (Keputusan no. 2).
        $this->assertSame([[1, 200], [1, 200]], $this->peringkatDanPoin($hasil->baris));
        $this->assertSame('Saya', $hasil->baris[0]['nama']);
        $this->assertSame(2, $hasil->baris[0]['jumlahBerhasil']);
        $this->assertSame($this->service->namaSamaran($y), $hasil->baris[1]['nama']);
    }

    public function test_maksimal_sepuluh_baris_dan_posisi_saya_di_luar_sepuluh_besar(): void
    {
        foreach (range(1, 11) as $i) {
            $this->berhasil(User::factory()->create(), 100 + $i * 10, '2026-10-05 09:00:00');
        }
        $saya = User::factory()->create();
        $this->berhasil($saya, 50, '2026-10-05 09:00:00');

        $hasil = $this->service->peringkat($saya, 'bulan');

        $this->assertCount(10, $hasil->baris);
        $this->assertFalse($hasil->baris->contains('adalahSaya', true));
        $this->assertSame(12, $hasil->posisiSaya['peringkat']);
        $this->assertSame('Saya', $hasil->posisiSaya['nama']);
        $this->assertSame(12, $hasil->totalPeserta);
    }

    public function test_hanya_status_berhasil_yang_dihitung(): void
    {
        $user = User::factory()->create();
        $tantangan = Tantangan::factory()->create(['poin' => 100]);
        PesertaTantangan::factory()->gagal()->create(['user_id' => $user->id, 'tantangan_id' => $tantangan->id]);
        PesertaTantangan::factory()->create(['user_id' => $user->id, 'tantangan_id' => $tantangan->id]); // berjalan

        $hasil = $this->service->peringkat($user, 'semua');

        $this->assertTrue($hasil->baris->isEmpty());
        $this->assertNull($hasil->posisiSaya);
        $this->assertSame(0, $hasil->totalPeserta);
    }

    public function test_belum_ada_poin_kosong(): void
    {
        $user = User::factory()->create();

        $hasil = $this->service->peringkat($user);

        $this->assertTrue($hasil->baris->isEmpty());
        $this->assertNull($hasil->posisiSaya);
        $this->assertSame(0, $hasil->totalPeserta);
    }

    public function test_menilai_tantangan_yang_sudah_selesai_dulu(): void
    {
        $user = User::factory()->create();
        $tantangan = Tantangan::factory()->create(['jenis_target' => Tantangan::JENIS_MAKS_KWH_HARIAN, 'durasi_hari' => 3]);
        $peserta = PesertaTantangan::factory()->create([
            'user_id' => $user->id, 'tantangan_id' => $tantangan->id, 'mulai' => '2026-10-01',
        ]);

        $this->service->peringkat($user);

        // Selesai 3 Okt < 15 Okt → sudah dinilai (tanpa data pemakaian → gagal "Data kurang").
        $this->assertSame(PesertaTantangan::STATUS_GAGAL, $peserta->refresh()->status);
    }

    public function test_catatan_peringkat_memakai_periode_semua(): void
    {
        $this->siapkanContoh();

        // Periode semua: A 1, B 2, C 2, D 4 dari 4 (C dari September tetap dihitung).
        $this->assertSame('Peringkat 4 dari 4', $this->service->catatanPeringkat($this->d));
        $this->assertSame('Peringkat 2 dari 4', $this->service->catatanPeringkat($this->c));
    }

    public function test_catatan_peringkat_poin_nol_dan_admin(): void
    {
        $this->siapkanContoh();
        $admin = User::factory()->admin()->create();
        $this->berhasil($admin, 1000, '2026-10-14 09:00:00');

        $this->assertSame('Belum masuk peringkat', $this->service->catatanPeringkat(User::factory()->create()));
        $this->assertSame('Belum masuk peringkat', $this->service->catatanPeringkat($admin));
    }

    public function test_catatan_peringkat_tidak_menilai_peserta_user_lain(): void
    {
        $lain = User::factory()->create();
        $tantangan = Tantangan::factory()->create(['durasi_hari' => 3]);
        $peserta = PesertaTantangan::factory()->create([
            'user_id' => $lain->id, 'tantangan_id' => $tantangan->id, 'mulai' => '2026-10-01',
        ]);

        $this->service->catatanPeringkat(User::factory()->create());

        // Halaman Tantangan hanya menilai milik sendiri (PBI 20); user lain dinilai saat Leaderboard dibuka.
        $this->assertSame(PesertaTantangan::STATUS_BERJALAN, $peserta->refresh()->status);
    }

    public function test_nama_samaran_stabil_dan_tidak_membuka_identitas(): void
    {
        $user = User::factory()->create(['name' => 'Nadia Putri', 'email' => 'nadia@wattkost.test']);

        $nama = $this->service->namaSamaran($user);

        $this->assertMatchesRegularExpression('/^Penghuni #[0-9A-F]{4}$/', $nama);
        $this->assertSame($nama, $this->service->namaSamaran($user->fresh()));
        $this->assertStringNotContainsString('Nadia', $nama);
        $this->assertStringNotContainsString('nadia@', $nama);
    }

    public function test_baris_tidak_memuat_nama_asli_email_atau_id(): void
    {
        $this->siapkanContoh();

        $hasil = $this->service->peringkat($this->d, 'semua');

        foreach ($hasil->baris as $baris) {
            $this->assertSame(['peringkat', 'nama', 'poin', 'jumlahBerhasil', 'adalahSaya'], array_keys($baris));
        }
        $this->assertNotContains($this->a->name, $hasil->baris->pluck('nama'));
    }

    private function siapkanContoh(): void
    {
        [$this->a, $this->b, $this->c, $this->d] = User::factory()->count(4)->create()->all();

        $this->berhasil($this->a, 250, '2026-10-10 09:00:00');
        $this->berhasil($this->a, 100, '2026-10-01 09:00:00');
        $this->berhasil($this->b, 250, '2026-10-12 09:00:00');
        $this->berhasil($this->c, 250, '2026-09-14 09:00:00');
        $this->berhasil($this->d, 100, '2026-10-13 09:00:00');
    }

    private function berhasil(User $user, int $poin, string $dinilaiPada): PesertaTantangan
    {
        return PesertaTantangan::factory()->berhasil()->create([
            'user_id' => $user->id,
            'tantangan_id' => Tantangan::factory()->create(['poin' => $poin])->id,
            'mulai' => Carbon::parse($dinilaiPada)->subDays(10)->toDateString(),
            'dinilai_pada' => $dinilaiPada,
        ]);
    }

    /** @return list<array{0: int, 1: int}> */
    private function peringkatDanPoin($baris): array
    {
        return $baris->map(fn (array $b) => [$b['peringkat'], $b['poin']])->all();
    }
}
