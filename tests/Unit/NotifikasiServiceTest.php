<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\NotifikasiService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotifikasiServiceTest extends TestCase
{
    use RefreshDatabase;

    private NotifikasiService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new NotifikasiService;
    }

    private function buat(User $user, bool $dibaca = false, array $data = [], ?Carbon $pada = null): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\Support\\NotifikasiUji',
            'data' => ['jenis' => 'uji', 'judul' => 'Uji', 'pesan' => 'Pesan uji', 'url' => null, ...$data],
            'read_at' => $dibaca ? now() : null,
            'created_at' => $pada ?? now(),
        ]);
    }

    public function test_contoh_spesifikasi_3_notifikasi_2_belum_dibaca(): void
    {
        // penghuni1: 3 notifikasi, 2 belum dibaca → lonceng 2
        $penghuni = User::factory()->create();
        $this->buat($penghuni);
        $this->buat($penghuni);
        $this->buat($penghuni, dibaca: true);

        $this->assertSame(2, $this->service->jumlahBelumDibaca($penghuni));

        // Tandai semua dibaca → 2 yang diubah, angka lonceng hilang (0)
        $this->assertSame(2, $this->service->tandaiSemuaDibaca($penghuni));
        $this->assertSame(0, $this->service->jumlahBelumDibaca($penghuni));

        // Hapus yang sudah dibaca → ketiganya terhapus, tersisa 0
        $this->assertSame(3, $this->service->hapusYangSudahDibaca($penghuni));
        $this->assertSame(0, $penghuni->notifications()->count());
    }

    public function test_hitungan_dan_aksi_massal_tidak_menyentuh_notifikasi_user_lain(): void
    {
        $penghuni = User::factory()->create();
        $lain = User::factory()->create();
        $this->buat($penghuni);
        $this->buat($lain);
        $this->buat($lain, dibaca: true);

        $this->assertSame(1, $this->service->jumlahBelumDibaca($penghuni));
        $this->assertSame(0, $this->service->jumlahSudahDibaca($penghuni));
        $this->assertSame(1, $this->service->tandaiSemuaDibaca($penghuni));
        $this->assertSame(1, $this->service->hapusYangSudahDibaca($penghuni));

        $this->assertSame(1, $this->service->jumlahBelumDibaca($lain));
        $this->assertSame(2, $lain->notifications()->count());
    }

    public function test_daftar_terbaru_dulu_15_per_halaman(): void
    {
        $penghuni = User::factory()->create();
        for ($i = 1; $i <= 17; $i++) {
            $this->buat($penghuni, data: ['judul' => "Notif {$i}"], pada: now()->subMinutes(20 - $i));
        }

        $daftar = $this->service->daftar($penghuni);

        $this->assertSame(17, $daftar->total());
        $this->assertCount(15, $daftar->items());
        $this->assertSame('Notif 17', $daftar->items()[0]->data['judul']);
        $this->assertSame('Notif 3', $daftar->items()[14]->data['judul']);
    }

    public function test_tandai_dibaca_mengisi_read_at(): void
    {
        $penghuni = User::factory()->create();
        $notifikasi = $this->buat($penghuni);

        $hasil = $this->service->tandaiDibaca($penghuni, $notifikasi->id);

        $this->assertNotNull($hasil->read_at);
        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_tandai_dibaca_notifikasi_user_lain_gagal(): void
    {
        $milikLain = $this->buat(User::factory()->create());

        $this->expectException(ModelNotFoundException::class);
        $this->service->tandaiDibaca(User::factory()->create(), $milikLain->id);
    }

    public function test_hapus_notifikasi_user_lain_gagal_dan_data_tetap(): void
    {
        $milikLain = $this->buat(User::factory()->create());

        try {
            $this->service->hapus(User::factory()->create(), $milikLain->id);
            $this->fail('Seharusnya ModelNotFoundException.');
        } catch (ModelNotFoundException) {
            $this->assertNotNull($milikLain->fresh());
        }
    }

    public function test_hapus_satu(): void
    {
        $penghuni = User::factory()->create();
        $notifikasi = $this->buat($penghuni);

        $this->service->hapus($penghuni, $notifikasi->id);

        $this->assertNull($notifikasi->fresh());
    }

    public function test_url_tujuan_hanya_host_aplikasi(): void
    {
        $penghuni = User::factory()->create();
        $cek = fn (?string $url) => $this->service->urlTujuan($this->buat($penghuni, data: ['url' => $url]));

        $this->assertSame(url('/prediksi-token'), $cek(url('/prediksi-token')));
        $this->assertSame('/token-listrik', $cek('/token-listrik'));
        $this->assertNull($cek(null));
        $this->assertNull($cek(''));
        $this->assertNull($cek('https://contoh-jahat.test/login'));
        $this->assertNull($cek('//contoh-jahat.test/login'));
        $this->assertNull($cek('javascript:alert(1)'));
    }
}
