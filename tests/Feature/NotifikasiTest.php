<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\NotifikasiSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\NotifikasiUji;
use Tests\TestCase;

/** PBI 31 Kelola notifikasi. PBI ini tanpa input form, jadi "simpan valid/tidak valid" diganti aksi baca/hapus & id tidak valid. */
class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
    }

    private function buat(User $user, string $judul = 'Token hampir habis', bool $dibaca = false, ?string $url = null, ?Carbon $pada = null): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NotifikasiUji::class,
            'data' => ['jenis' => 'uji', 'judul' => $judul, 'pesan' => "Pesan {$judul}", 'url' => $url],
            'read_at' => $dibaca ? now() : null,
            'created_at' => $pada ?? now(),
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $id = $this->buat($this->penghuni)->id;

        $this->get(route('notifikasi.index'))->assertRedirect(route('login'));
        $this->patch(route('notifikasi.baca', $id))->assertRedirect(route('login'));
        $this->patch(route('notifikasi.baca-semua'))->assertRedirect(route('login'));
        $this->delete(route('notifikasi.destroy', $id))->assertRedirect(route('login'));
        $this->delete(route('notifikasi.bersihkan'))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->buat($this->penghuni, 'Notif lama', dibaca: true, pada: Carbon::parse('2026-10-14 08:05'));
        $this->buat($this->penghuni, 'Notif baru', pada: Carbon::parse('2026-10-15 19:30'));

        $this->actingAs($this->penghuni)
            ->get(route('notifikasi.index'))
            ->assertOk()
            ->assertSeeInOrder(['15 Okt 2026 19:30', 'Notif baru', 'Pesan Notif baru', 'Baru', '14 Okt 2026 08:05', 'Notif lama', 'Dibaca'])
            ->assertSee('Tandai semua dibaca')
            ->assertSee('Hapus yang sudah dibaca')
            ->assertSee("confirm('Yakin hapus notifikasi ini?')", false)
            ->assertSee("confirm('Yakin hapus semua notifikasi yang sudah dibaca?')", false);
    }

    public function test_empty_state_kalau_belum_ada_notifikasi(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('notifikasi.index'))
            ->assertOk()
            ->assertSee('Belum ada notifikasi')
            ->assertDontSee('Tandai semua dibaca')
            ->assertDontSee('Hapus yang sudah dibaca');
    }

    public function test_tombol_disembunyikan_sesuai_status(): void
    {
        $this->buat($this->penghuni, dibaca: true);

        $this->actingAs($this->penghuni)->get(route('notifikasi.index'))
            ->assertDontSee('Tandai semua dibaca')
            ->assertSee('Hapus yang sudah dibaca');

        $this->penghuni->notifications()->delete();
        $this->buat($this->penghuni);

        $this->actingAs($this->penghuni)->get(route('notifikasi.index'))
            ->assertSee('Tandai semua dibaca')
            ->assertDontSee('Hapus yang sudah dibaca');
    }

    public function test_daftar_dipaginasi_15(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->buat($this->penghuni, "Notif ke-{$i}", pada: now()->subMinutes(20 - $i));
        }

        $this->actingAs($this->penghuni)->get(route('notifikasi.index'))
            ->assertSee('Notif ke-16')->assertDontSee('Notif ke-1<', false)->assertSee('Berikutnya');

        $this->actingAs($this->penghuni)->get(route('notifikasi.index', ['page' => 2]))
            ->assertSee('Notif ke-1<', false)->assertSee('Sebelumnya');
    }

    public function test_tandai_satu_dibaca_dan_redirect_ke_url(): void
    {
        $notifikasi = $this->buat($this->penghuni, url: route('analisis.prediksi'));

        $this->actingAs($this->penghuni)
            ->patch(route('notifikasi.baca', $notifikasi->id))
            ->assertRedirect(route('analisis.prediksi'));

        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_tandai_dibaca_tanpa_url_kembali_ke_daftar(): void
    {
        $notifikasi = $this->buat($this->penghuni);

        $this->actingAs($this->penghuni)
            ->patch(route('notifikasi.baca', $notifikasi->id))
            ->assertRedirect(route('notifikasi.index'));

        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_tandai_dibaca_url_luar_tidak_diikuti(): void
    {
        $notifikasi = $this->buat($this->penghuni, url: 'https://contoh-jahat.test/masuk');

        $this->actingAs($this->penghuni)
            ->patch(route('notifikasi.baca', $notifikasi->id))
            ->assertRedirect(route('notifikasi.index'));
    }

    public function test_tandai_semua_dibaca(): void
    {
        $this->buat($this->penghuni);
        $this->buat($this->penghuni);
        $this->buat($this->penghuni, dibaca: true);
        $lain = User::factory()->create();
        $milikLain = $this->buat($lain);

        $this->actingAs($this->penghuni)
            ->patch(route('notifikasi.baca-semua'))
            ->assertRedirect(route('notifikasi.index'))
            ->assertSessionHas('sukses', 'Semua notifikasi ditandai dibaca.');

        $this->assertSame(0, $this->penghuni->unreadNotifications()->count());
        $this->assertNull($milikLain->fresh()->read_at);
    }

    public function test_hapus_notifikasi(): void
    {
        $notifikasi = $this->buat($this->penghuni);

        $this->actingAs($this->penghuni)
            ->delete(route('notifikasi.destroy', $notifikasi->id))
            ->assertRedirect(route('notifikasi.index'))
            ->assertSessionHas('sukses', 'Notifikasi dihapus.');

        $this->assertNull($notifikasi->fresh());
    }

    public function test_hapus_yang_sudah_dibaca(): void
    {
        $this->buat($this->penghuni, dibaca: true);
        $this->buat($this->penghuni, dibaca: true);
        $this->buat($this->penghuni, dibaca: true);
        $belum = $this->buat($this->penghuni);
        $milikLain = $this->buat(User::factory()->create(), dibaca: true);

        $this->actingAs($this->penghuni)
            ->delete(route('notifikasi.bersihkan'))
            ->assertRedirect(route('notifikasi.index'))
            ->assertSessionHas('sukses', '3 notifikasi yang sudah dibaca dihapus.');

        $this->assertSame([$belum->id], $this->penghuni->notifications()->pluck('id')->all());
        $this->assertNotNull($milikLain->fresh());
    }

    public function test_notifikasi_user_lain_404(): void
    {
        $milikLain = $this->buat(User::factory()->create());

        $this->actingAs($this->penghuni)->patch(route('notifikasi.baca', $milikLain->id))->assertNotFound();
        $this->actingAs($this->penghuni)->delete(route('notifikasi.destroy', $milikLain->id))->assertNotFound();

        $this->assertNull($milikLain->fresh()->read_at);
        $this->assertNotNull($milikLain->fresh());
    }

    public function test_notifikasi_user_lain_tidak_tampil_di_daftar(): void
    {
        $this->buat(User::factory()->create(), 'Rahasia penghuni dua');

        $this->actingAs($this->penghuni)->get(route('notifikasi.index'))
            ->assertDontSee('Rahasia penghuni dua')
            ->assertSee('Belum ada notifikasi');
    }

    public function test_id_bukan_uuid_404(): void
    {
        $this->actingAs($this->penghuni)->patch('/notifikasi/123/baca')->assertNotFound();
        $this->actingAs($this->penghuni)->delete('/notifikasi/bukan-uuid')->assertNotFound();
    }

    public function test_lonceng_menampilkan_jumlah_belum_dibaca(): void
    {
        // Contoh spesifikasi: 3 notifikasi, 2 belum dibaca → lonceng 2
        $this->buat($this->penghuni);
        $this->buat($this->penghuni);
        $this->buat($this->penghuni, dibaca: true);

        $html = $this->actingAs($this->penghuni)->get(route('beranda'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-badge-notifikasi[^>]*>\s*2\s*<\/span>/', $html);

        $this->actingAs($this->penghuni)->patch(route('notifikasi.baca-semua'));

        $this->actingAs($this->penghuni)->get(route('notifikasi.index'))
            ->assertSee('data-lonceng-notifikasi', false)
            ->assertDontSee('data-badge-notifikasi', false);
    }

    public function test_admin_boleh_membuka_halaman_notifikasi(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get(route('notifikasi.index'))->assertOk()->assertSee('Belum ada notifikasi');
    }

    public function test_notifikasi_seeder_selalu_membuat_2_belum_dibaca_untuk_penghuni1(): void
    {
        $this->seed(UserSeeder::class);
        $penghuni1 = UserSeeder::userDemo();
        $this->buat($penghuni1, 'Sisa lama', dibaca: true);

        $this->seed(NotifikasiSeeder::class);
        $this->seed(NotifikasiSeeder::class); // diulang tetap 2

        $this->assertSame(2, $penghuni1->notifications()->count());
        $this->assertSame(2, $penghuni1->unreadNotifications()->count());
        $this->assertEqualsCanonicalizing(['pengingat_token', 'lonjakan'],
            $penghuni1->notifications()->get()->pluck('data.jenis')->all());

        // URL relatif → tetap diikuti saat dibuka, apa pun host server-nya
        $pengingat = $penghuni1->notifications()->get()->firstWhere('data.jenis', 'pengingat_token');
        $this->actingAs($penghuni1)->patch(route('notifikasi.baca', $pengingat->id))
            ->assertRedirect(route('analisis.prediksi'));
    }

    public function test_turunan_notifikasi_wattkost_tersimpan_dan_email_opsional(): void
    {
        // Cara PBI 09 & 22 mengirim: $user->notify(new TurunanNotifikasiWattKost(...))
        $this->penghuni->notify(new NotifikasiUji('Token hampir habis', route('analisis.prediksi')));

        $tersimpan = $this->penghuni->notifications()->sole();
        $this->assertSame('Token hampir habis', $tersimpan->data['judul']);
        $this->assertSame(route('analisis.prediksi'), $tersimpan->data['url']);

        Notification::fake();
        $this->penghuni->notify(new NotifikasiUji(denganEmail: true));
        $this->penghuni->notify(new NotifikasiUji('Tanpa email'));

        Notification::assertSentTo($this->penghuni, NotifikasiUji::class,
            fn ($n, array $channels) => $channels === ['database', 'mail']);
        Notification::assertSentTo($this->penghuni, NotifikasiUji::class,
            fn ($n, array $channels) => $channels === ['database'] && $n->judul() === 'Tanpa email');
    }
}
