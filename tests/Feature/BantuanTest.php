<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI 30 — halaman Bantuan (penghuni membaca & mencari FAQ). Halaman admin ada di FaqTest. */
class BantuanTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
    }

    /** Tiga FAQ contoh dari spesifikasi (urutan 1, 2, 0). */
    private function buatFaqContoh(): void
    {
        Faq::factory()->create(['pertanyaan' => 'Bagaimana cara mencatat pemakaian harian?', 'jawaban' => 'Buka menu Pemakaian Harian.', 'urutan' => 1]);
        Faq::factory()->create(['pertanyaan' => 'Apa arti prediksi token habis?', 'jawaban' => 'Perkiraan tanggal sisa kWh habis.', 'urutan' => 2]);
        Faq::factory()->create(['pertanyaan' => 'Bagaimana mengisi tarif listrik?', 'jawaban' => 'Isi golongan di Profil Kost.', 'urutan' => 0]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('bantuan.index'))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni_dengan_urutan_benar(): void
    {
        $this->buatFaqContoh();

        // urutan 0 → 1 → 2, jawaban ikut tercetak di dalam <details>
        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Bagaimana mengisi tarif listrik?',
                'Bagaimana cara mencatat pemakaian harian?',
                'Apa arti prediksi token habis?',
            ])
            ->assertSee('Isi golongan di Profil Kost.')
            ->assertDontSee('Tidak ada jawaban untuk kata kunci itu');
    }

    public function test_cari_faq(): void
    {
        $this->buatFaqContoh();

        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index', ['q' => 'tarif']))
            ->assertOk()
            ->assertSee('Bagaimana mengisi tarif listrik?')
            ->assertDontSee('Apa arti prediksi token habis?')
            ->assertDontSee('Bagaimana cara mencatat pemakaian harian?')
            ->assertDontSee('Tidak ada jawaban untuk kata kunci itu');
    }

    public function test_cari_tidak_membedakan_huruf_besar_kecil(): void
    {
        $this->buatFaqContoh();

        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index', ['q' => 'TOKEN']))
            ->assertOk()
            ->assertSee('Apa arti prediksi token habis?')
            ->assertDontSee('Bagaimana mengisi tarif listrik?');
    }

    /** A1: kata kunci tidak ditemukan → pesan + semua FAQ di bawahnya. */
    public function test_kata_kunci_tidak_ditemukan_menampilkan_pesan_dan_semua_faq(): void
    {
        $this->buatFaqContoh();

        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index', ['q' => 'meteran']))
            ->assertOk()
            ->assertSeeInOrder([
                'Tidak ada jawaban untuk kata kunci itu',
                'Bagaimana mengisi tarif listrik?',
                'Bagaimana cara mencatat pemakaian harian?',
                'Apa arti prediksi token habis?',
            ]);
    }

    /** A2: belum ada FAQ sama sekali → empty state, juga saat ada kata kunci. */
    public function test_belum_ada_faq_menampilkan_empty_state(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index'))
            ->assertOk()
            ->assertSee('Belum ada FAQ');

        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index', ['q' => 'token']))
            ->assertOk()
            ->assertSee('Belum ada FAQ')
            ->assertDontSee('Tidak ada jawaban untuk kata kunci itu');
    }

    public function test_q_berupa_array_dialihkan_bukan_error(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index').'?q[]=x')
            ->assertRedirect(route('bantuan.index'));
    }

    public function test_admin_juga_bisa_membuka_bantuan(): void
    {
        $this->buatFaqContoh();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('bantuan.index'))
            ->assertOk()
            ->assertSee('Apa arti prediksi token habis?');
    }

    public function test_menu_bantuan_muncul_untuk_penghuni(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('bantuan.index'))
            ->assertSee('href="'.route('bantuan.index').'"', false);
    }
}
