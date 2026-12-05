<?php

namespace Tests\Feature;

use App\Models\AnggotaPatungan;
use App\Models\PatunganToken;
use App\Models\PembelianToken;
use App\Models\User;
use App\Services\PatunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatunganTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    private PembelianToken $pembelian;

    private AnggotaPatungan $alya;

    private AnggotaPatungan $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
        $this->pembelian = PembelianToken::factory()->for($this->penghuni)->create([
            'tanggal_beli' => '2026-10-08', 'nominal' => 150000,
        ]);
        $this->alya = AnggotaPatungan::factory()->for($this->penghuni)->create(['nama' => 'Alya', 'kamar' => 'A02']);
        $this->budi = AnggotaPatungan::factory()->for($this->penghuni)->create(['nama' => 'Budi', 'kamar' => 'A03']);
    }

    private function dataValid(array $ubahan = []): array
    {
        return [
            '_form' => 'buat',
            'pembelian_token_id' => $this->pembelian->id,
            'anggota' => [$this->alya->id, $this->budi->id],
            'saya_ikut' => '1',
            'catatan' => 'Token Oktober',
            ...$ubahan,
        ];
    }

    /** Patungan Rp150.000: Saya + Alya + Budi = 50.000 × 3, Saya otomatis lunas. */
    private function buatPatungan(): PatunganToken
    {
        return app(PatunganService::class)->buat(
            $this->penghuni, $this->pembelian, collect([$this->alya, $this->budi]),
        );
    }

    private function halaman(?PembelianToken $pembelian = null): string
    {
        return route('patungan.index', ['pembelian' => ($pembelian ?? $this->pembelian)->id]);
    }

    // --- 5 skenario standar -------------------------------------------------------------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $patungan = $this->buatPatungan();
        $bagian = $patungan->patunganBagian()->whereNotNull('anggota_patungan_id')->first();

        $this->get(route('patungan.index'))->assertRedirect(route('login'));
        $this->post(route('patungan.store'), $this->dataValid())->assertRedirect(route('login'));
        $this->put(route('patungan.update', $patungan), ['bagian' => []])->assertRedirect(route('login'));
        $this->delete(route('patungan.destroy', $patungan))->assertRedirect(route('login'));
        $this->patch(route('patungan.lunas', $bagian))->assertRedirect(route('login'));

        $this->assertModelExists($patungan);
        $this->assertNull($bagian->fresh()->lunas_pada);
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->buatPatungan();

        // Contoh angka spesifikasi: terkumpul Rp50.000 (bagian Saya), sisa Rp100.000, 33,3 %
        $this->actingAs($this->penghuni)
            ->get(route('patungan.index'))
            ->assertOk()
            ->assertViewIs('patungan.index')
            ->assertSee('08 Okt 2026 — Rp150.000')
            ->assertSee('Rp50.000 / Rp150.000')
            ->assertSee('33,3 % terkumpul')
            ->assertSee('Rp100.000')
            ->assertSee(route('patungan.anggota.index'), false)
            ->assertSeeInOrder(['Saya', 'Rp50.000', 'Lunas', 'Alya', 'A02', 'Rp50.000', 'Belum', 'Tandai Lunas', 'Budi', 'A03', 'Belum'])
            ->assertDontSee('Buat Patungan');
    }

    public function test_simpan_patungan_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->post(route('patungan.store'), $this->dataValid())
            ->assertRedirect($this->halaman())
            ->assertSessionHas('sukses', 'Patungan berhasil dibuat.');

        $patungan = $this->penghuni->patunganToken()->sole();
        $this->assertSame($this->pembelian->id, $patungan->pembelian_token_id);
        $this->assertSame('Token Oktober', $patungan->catatan);

        // 150.000 / 3 = 50.000 per orang; hanya bagian Saya (anggota null) yang langsung lunas
        $bagian = $patungan->patunganBagian()->orderBy('id')->get();
        $this->assertSame([null, $this->alya->id, $this->budi->id], $bagian->pluck('anggota_patungan_id')->all());
        $this->assertSame([50000, 50000, 50000], $bagian->pluck('nominal')->all());
        $this->assertNotNull($bagian[0]->lunas_pada);
        $this->assertNull($bagian[1]->lunas_pada);
        $this->assertNull($bagian[2]->lunas_pada);
    }

    public function test_simpan_patungan_tidak_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->from($this->halaman())
            ->post(route('patungan.store'), $this->dataValid([
                'anggota' => [],
                'catatan' => str_repeat('x', 256),
            ]))
            ->assertRedirect($this->halaman())
            ->assertSessionHasErrors([
                'anggota' => 'Pilih minimal satu teman patungan.',
                'catatan',
            ]);

        $this->actingAs($this->penghuni)
            ->post(route('patungan.store'), $this->dataValid(['anggota' => [$this->alya->id, $this->alya->id]]))
            ->assertSessionHasErrors('anggota.0');

        $this->assertDatabaseCount('patungan_token', 0);
        $this->assertDatabaseCount('patungan_bagian', 0);
    }

    public function test_tidak_bisa_akses_patungan_user_lain(): void
    {
        $lain = User::factory()->create();
        $pembelianLain = PembelianToken::factory()->for($lain)->create(['nominal' => 100000]);
        $temanLain = AnggotaPatungan::factory()->for($lain)->create();
        $patunganLain = app(PatunganService::class)->buat($lain, $pembelianLain, collect([$temanLain]));
        $bagianSaya = $patunganLain->patunganBagian()->whereNull('anggota_patungan_id')->sole();
        $bagianTeman = $patunganLain->patunganBagian()->whereNotNull('anggota_patungan_id')->sole();

        $this->actingAs($this->penghuni)->get($this->halaman($pembelianLain))->assertNotFound();

        $this->actingAs($this->penghuni)
            ->put(route('patungan.update', $patunganLain), [
                'bagian' => [$bagianSaya->id => 100000, $bagianTeman->id => 0],
            ])
            ->assertForbidden();
        $this->actingAs($this->penghuni)->patch(route('patungan.lunas', $bagianTeman))->assertForbidden();
        $this->actingAs($this->penghuni)->delete(route('patungan.destroy', $patunganLain))->assertForbidden();

        $this->assertModelExists($patunganLain);
        $this->assertSame(50000, $bagianTeman->fresh()->nominal);
        $this->assertNull($bagianTeman->fresh()->lunas_pada);
    }

    // --- Alternatif UC-19 ----------------------------------------------------------------

    public function test_empty_state_belum_ada_pembelian(): void
    {
        $baru = User::factory()->create();

        $this->actingAs($baru)
            ->get(route('patungan.index'))
            ->assertOk()
            ->assertSee('Belum ada pembelian token')
            ->assertSee(route('token.index'), false);
    }

    public function test_empty_state_belum_ada_teman(): void
    {
        $this->alya->delete();
        $this->budi->delete();

        $this->actingAs($this->penghuni)
            ->get(route('patungan.index'))
            ->assertOk()
            ->assertSee('Belum ada teman patungan')
            ->assertSee(route('patungan.anggota.index'), false)
            ->assertDontSee('Buat Patungan');
    }

    public function test_form_buat_tampil_untuk_pembelian_tanpa_patungan(): void
    {
        $this->actingAs($this->penghuni)
            ->get($this->halaman())
            ->assertOk()
            ->assertSee('Buat Patungan')
            ->assertSee('Saya ikut menanggung')
            ->assertSeeInOrder(['Alya (A02)', 'Budi (A03)']);
    }

    public function test_simpan_saya_tidak_ikut(): void
    {
        $pembelian = PembelianToken::factory()->for($this->penghuni)->create(['nominal' => 50000]);

        $this->actingAs($this->penghuni)
            ->post(route('patungan.store'), $this->dataValid([
                'pembelian_token_id' => $pembelian->id,
                'saya_ikut' => '0',
            ]))
            ->assertRedirect($this->halaman($pembelian));

        // Contoh angka spesifikasi: 50.000 / 2 teman = 25.000, terkumpul Rp0
        $patungan = $pembelian->patunganToken()->sole();
        $this->assertSame([25000, 25000], $patungan->patunganBagian()->orderBy('id')->pluck('nominal')->all());
        $this->assertSame(0, $patungan->patunganBagian()->whereNull('anggota_patungan_id')->count());

        $this->actingAs($this->penghuni)
            ->get($this->halaman($pembelian))
            ->assertSee('Rp0 / Rp50.000')
            ->assertSee('0,0 % terkumpul');
    }

    public function test_satu_pembelian_tidak_boleh_dua_patungan(): void
    {
        $this->buatPatungan();

        $this->actingAs($this->penghuni)
            ->post(route('patungan.store'), $this->dataValid(['anggota' => [$this->alya->id]]))
            ->assertSessionHasErrors(['pembelian_token_id' => 'Pembelian ini sudah punya patungan.']);

        $this->assertDatabaseCount('patungan_token', 1);
        $this->assertDatabaseCount('patungan_bagian', 3);
    }

    public function test_anggota_user_lain_ditolak(): void
    {
        $temanOrangLain = AnggotaPatungan::factory()->for(User::factory()->create())->create();
        $temanTerhapus = AnggotaPatungan::factory()->for($this->penghuni)->create(['nama' => 'Citra']);
        $temanTerhapus->delete();

        foreach ([$temanOrangLain, $temanTerhapus] as $teman) {
            $this->actingAs($this->penghuni)
                ->post(route('patungan.store'), $this->dataValid(['anggota' => [$this->alya->id, $teman->id]]))
                ->assertSessionHasErrors(['anggota.1' => 'Teman patungan tidak ditemukan.']);
        }

        $this->assertDatabaseCount('patungan_token', 0);
    }

    public function test_pembelian_user_lain_ditolak(): void
    {
        $pembelianLain = PembelianToken::factory()->create();

        $this->actingAs($this->penghuni)
            ->post(route('patungan.store'), $this->dataValid(['pembelian_token_id' => $pembelianLain->id]))
            ->assertSessionHasErrors(['pembelian_token_id' => 'Pembelian token tidak ditemukan.']);

        $this->assertDatabaseCount('patungan_token', 0);
    }

    public function test_ubah_bagian_total_harus_sama(): void
    {
        $patungan = $this->buatPatungan();
        [$saya, $alya, $budi] = $patungan->patunganBagian()->orderBy('id')->get()->all();
        app(PatunganService::class)->tandaiLunas($alya);

        // 60.000 + 50.000 + 30.000 = 140.000 ≠ 150.000 → ditolak, modal ubah dibuka lagi
        $this->actingAs($this->penghuni)
            ->from($this->halaman())
            ->put(route('patungan.update', $patungan), [
                '_form' => 'ubah',
                'bagian' => [$saya->id => 60000, $alya->id => 50000, $budi->id => 30000],
            ])
            ->assertRedirect($this->halaman())
            ->assertSessionHasErrors(['bagian' => 'Total bagian harus Rp150.000.'])
            ->assertSessionHasInput('_form', 'ubah');
        $this->assertSame(50000, $saya->fresh()->nominal);

        // 60.000 + 50.000 + 40.000 = 150.000 → diterima, status lunas tidak di-reset
        $this->actingAs($this->penghuni)
            ->put(route('patungan.update', $patungan), [
                '_form' => 'ubah',
                'bagian' => [$saya->id => 60000, $alya->id => 50000, $budi->id => 40000],
                'catatan' => 'Budi pakai lebih sedikit',
            ])
            ->assertRedirect($this->halaman())
            ->assertSessionHas('sukses', 'Bagian patungan berhasil diperbarui.');

        $this->assertSame([60000, 50000, 40000], $patungan->patunganBagian()->orderBy('id')->pluck('nominal')->all());
        $this->assertNotNull($alya->fresh()->lunas_pada);
        $this->assertSame('Budi pakai lebih sedikit', $patungan->fresh()->catatan);
    }

    public function test_ubah_bagian_tidak_valid(): void
    {
        $patungan = $this->buatPatungan();
        [$saya, $alya, $budi] = $patungan->patunganBagian()->orderBy('id')->get()->all();

        $this->actingAs($this->penghuni)
            ->put(route('patungan.update', $patungan), [
                'bagian' => [$saya->id => -1, $alya->id => 'abc', $budi->id => 151001],
            ])
            ->assertSessionHasErrors(["bagian.{$saya->id}", "bagian.{$alya->id}"]);

        // Id bagian yang bukan milik patungan ini → ditolak service
        $this->actingAs($this->penghuni)
            ->put(route('patungan.update', $patungan), [
                'bagian' => [$saya->id => 50000, $alya->id => 50000, 999999 => 50000],
            ])
            ->assertSessionHasErrors(['bagian' => 'Daftar bagian tidak sesuai dengan patungan ini.']);

        $this->assertSame([50000, 50000, 50000], $patungan->patunganBagian()->orderBy('id')->pluck('nominal')->all());
    }

    public function test_hapus_patungan(): void
    {
        $patungan = $this->buatPatungan();

        $this->actingAs($this->penghuni)
            ->get($this->halaman())
            ->assertSee('onsubmit="return confirm(', false)
            ->assertSee('Yakin hapus patungan pembelian 08 Okt 2026?');

        $this->actingAs($this->penghuni)
            ->delete(route('patungan.destroy', $patungan))
            ->assertRedirect($this->halaman())
            ->assertSessionHas('sukses', 'Patungan dihapus.');

        $this->assertModelMissing($patungan);
        $this->assertDatabaseCount('patungan_bagian', 0);
        $this->assertModelExists($this->pembelian);

        // Form buat patungan muncul lagi untuk pembelian itu
        $this->actingAs($this->penghuni)->get($this->halaman())->assertSee('Buat Patungan');
    }

    public function test_tandai_lunas_dan_batalkan(): void
    {
        $patungan = $this->buatPatungan();
        $alya = $patungan->patunganBagian()->where('anggota_patungan_id', $this->alya->id)->sole();

        $this->actingAs($this->penghuni)
            ->patch(route('patungan.lunas', $alya))
            ->assertRedirect($this->halaman())
            ->assertSessionHas('sukses', 'Bagian Alya ditandai lunas.');
        $this->assertNotNull($alya->fresh()->lunas_pada);

        // Contoh angka spesifikasi: terkumpul Rp100.000, 66,7 %
        $this->actingAs($this->penghuni)
            ->get($this->halaman())
            ->assertSee('Rp100.000 / Rp150.000')
            ->assertSee('66,7 % terkumpul')
            ->assertSee('Batalkan');

        $this->actingAs($this->penghuni)
            ->patch(route('patungan.lunas', $alya))
            ->assertSessionHas('sukses', 'Tanda lunas Alya dibatalkan.');
        $this->assertNull($alya->fresh()->lunas_pada);
    }

    public function test_bagian_saya_tidak_bisa_dibatalkan(): void
    {
        $patungan = $this->buatPatungan();
        $saya = $patungan->patunganBagian()->whereNull('anggota_patungan_id')->sole();

        $this->actingAs($this->penghuni)
            ->patch(route('patungan.lunas', $saya))
            ->assertRedirect($this->halaman())
            ->assertSessionHas('gagal', 'Bagian Saya selalu lunas.');

        $this->assertNotNull($saya->fresh()->lunas_pada);
    }

    public function test_teman_yang_dihapus_tetap_tampil_di_patungan(): void
    {
        $this->buatPatungan();
        $this->alya->delete();

        $this->actingAs($this->penghuni)
            ->get($this->halaman())
            ->assertOk()
            ->assertSeeInOrder(['Alya', '(sudah dihapus)', 'Budi']);
    }

    public function test_pilih_pembelian_lain_lewat_parameter(): void
    {
        $this->buatPatungan();
        $lain = PembelianToken::factory()->for($this->penghuni)->create(['tanggal_beli' => '2026-09-01', 'nominal' => 20000]);

        $this->actingAs($this->penghuni)
            ->get($this->halaman($lain))
            ->assertOk()
            ->assertSee('Buat Patungan')
            ->assertSee('Rp20.000 dibagi rata', false)
            ->assertDontSee('Rp50.000 / Rp150.000');
    }
}
