<?php

namespace Tests\Unit;

use App\Models\AnggotaPatungan;
use App\Models\PatunganToken;
use App\Models\PembelianToken;
use App\Models\User;
use App\Services\PatunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Contoh angka dari docs/pbi/PBI-19-patungan-token.md. */
class PatunganServiceTest extends TestCase
{
    use RefreshDatabase;

    private PatunganService $service;

    private User $user;

    private AnggotaPatungan $budi;

    private AnggotaPatungan $alya;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(PatunganService::class);
        $this->user = User::factory()->create();
        // Sengaja dibuat tidak urut abjad: service harus mengurutkan A–Z.
        $this->budi = AnggotaPatungan::factory()->for($this->user)->create(['nama' => 'Budi', 'kamar' => 'A03']);
        $this->alya = AnggotaPatungan::factory()->for($this->user)->create(['nama' => 'Alya', 'kamar' => 'A02']);
    }

    private function pembelian(int $nominal): PembelianToken
    {
        return PembelianToken::factory()->for($this->user)->create(['nominal' => $nominal]);
    }

    /** Patungan Rp150.000: Saya + Alya + Budi, masing-masing Rp50.000. */
    private function patungan150Ribu(): PatunganToken
    {
        return $this->service->buat($this->user, $this->pembelian(150000), collect([$this->budi, $this->alya]));
    }

    public function test_bagi_rata_150000_untuk_3_orang(): void
    {
        $this->assertSame([50000, 50000, 50000], $this->service->bagiRata(150000, 3));
    }

    public function test_sisa_pembulatan_masuk_ke_orang_pertama(): void
    {
        $hasil = $this->service->bagiRata(100000, 3);

        $this->assertSame([33334, 33333, 33333], $hasil);
        $this->assertSame(100000, array_sum($hasil));
    }

    public function test_buat_saya_ikut_dan_2_teman(): void
    {
        $patungan = $this->patungan150Ribu();
        $bagian = $patungan->patunganBagian()->orderBy('id')->get();

        $this->assertSame($this->user->id, $patungan->user_id);
        $this->assertCount(3, $bagian);
        $this->assertSame([50000, 50000, 50000], $bagian->pluck('nominal')->all());
        // Urutan: Saya (null), lalu teman A–Z.
        $this->assertSame([null, $this->alya->id, $this->budi->id], $bagian->pluck('anggota_patungan_id')->all());
        $this->assertNotNull($bagian[0]->lunas_pada);
        $this->assertNull($bagian[1]->lunas_pada);
        $this->assertNull($bagian[2]->lunas_pada);
    }

    public function test_ringkasan_setelah_dibuat(): void
    {
        $ringkasan = $this->service->ringkasan($this->patungan150Ribu());

        $this->assertSame(50000, $ringkasan['terkumpul']);
        $this->assertSame(100000, $ringkasan['sisa']);
        $this->assertEqualsWithDelta(33.3, $ringkasan['persen'], 0.05);
    }

    public function test_tandai_satu_teman_lunas(): void
    {
        $patungan = $this->patungan150Ribu();
        $bagianAlya = $patungan->patunganBagian()->where('anggota_patungan_id', $this->alya->id)->first();

        $this->service->tandaiLunas($bagianAlya);
        $ringkasan = $this->service->ringkasan($patungan);

        $this->assertSame(100000, $ringkasan['terkumpul']);
        $this->assertSame(50000, $ringkasan['sisa']);
        $this->assertEqualsWithDelta(66.7, $ringkasan['persen'], 0.05);
    }

    public function test_tandai_lunas_dua_kali_membatalkan(): void
    {
        $patungan = $this->patungan150Ribu();
        $bagianBudi = $patungan->patunganBagian()->where('anggota_patungan_id', $this->budi->id)->first();

        $this->assertTrue($this->service->tandaiLunas($bagianBudi));
        $this->assertNotNull($bagianBudi->fresh()->lunas_pada);

        $this->assertFalse($this->service->tandaiLunas($bagianBudi));
        $this->assertNull($bagianBudi->fresh()->lunas_pada);
    }

    public function test_saya_tidak_ikut_2_teman_50000(): void
    {
        $patungan = $this->service->buat(
            $this->user, $this->pembelian(50000), collect([$this->budi, $this->alya]), sayaIkut: false
        );
        $bagian = $patungan->patunganBagian()->orderBy('id')->get();

        $this->assertSame([25000, 25000], $bagian->pluck('nominal')->all());
        $this->assertSame([$this->alya->id, $this->budi->id], $bagian->pluck('anggota_patungan_id')->all());
        $this->assertSame(0, $this->service->ringkasan($patungan)['terkumpul']);
    }

    public function test_ubah_bagian_total_sama_diterima(): void
    {
        $patungan = $this->patungan150Ribu();
        $ids = $patungan->patunganBagian()->orderBy('id')->pluck('id')->all();

        $this->service->ubahBagian($patungan, [$ids[0] => 60000, $ids[1] => 50000, $ids[2] => 40000], 'Dibagi sesuai pemakaian');

        $this->assertSame([60000, 50000, 40000], $patungan->patunganBagian()->orderBy('id')->pluck('nominal')->all());
        $this->assertSame('Dibagi sesuai pemakaian', $patungan->fresh()->catatan);
        // Status lunas tidak di-reset: bagian Saya tetap lunas.
        $this->assertSame(60000, $this->service->ringkasan($patungan)['terkumpul']);
    }

    public function test_ubah_bagian_total_beda_ditolak(): void
    {
        $patungan = $this->patungan150Ribu();
        $ids = $patungan->patunganBagian()->orderBy('id')->pluck('id')->all();

        try {
            $this->service->ubahBagian($patungan, [$ids[0] => 60000, $ids[1] => 50000, $ids[2] => 30000], null);
            $this->fail('Total yang tidak sama harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Total bagian harus Rp150.000.', $e->errors()['bagian'][0]);
        }

        // Tidak ada yang berubah.
        $this->assertSame([50000, 50000, 50000], $patungan->patunganBagian()->orderBy('id')->pluck('nominal')->all());
    }

    public function test_ubah_bagian_id_bukan_milik_patungan_ditolak(): void
    {
        $patungan = $this->patungan150Ribu();
        $lain = $this->service->buat($this->user, $this->pembelian(150000), collect([$this->alya, $this->budi]));
        $ids = $patungan->patunganBagian()->orderBy('id')->pluck('id')->all();
        $idLain = $lain->patunganBagian()->value('id');

        $this->expectException(ValidationException::class);

        // Total tetap 150.000, tetapi satu id milik patungan lain.
        $this->service->ubahBagian($patungan, [$ids[0] => 50000, $ids[1] => 50000, $idLain => 50000], null);
    }
}
