<?php

namespace Tests\Unit;

use App\Models\Faq;
use App\Services\FaqService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI 30 — urutan & pencarian FAQ, contoh dari docs/pbi/PBI-30-faq-bantuan.md. */
class FaqServiceTest extends TestCase
{
    use RefreshDatabase;

    private FaqService $service;

    private Faq $faqPemakaian;

    private Faq $faqToken;

    private Faq $faqTarif;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new FaqService;

        // Contoh spesifikasi: (1) urutan 1, (2) urutan 2, (3) urutan 0
        $this->faqPemakaian = Faq::factory()->create([
            'pertanyaan' => 'Bagaimana cara mencatat pemakaian harian?',
            'jawaban' => 'Buka menu Pemakaian Harian lalu isi jam pemakaian.',
            'urutan' => 1,
        ]);
        $this->faqToken = Faq::factory()->create([
            'pertanyaan' => 'Apa arti prediksi token habis?',
            'jawaban' => 'Perkiraan tanggal sisa kWh habis.',
            'urutan' => 2,
        ]);
        $this->faqTarif = Faq::factory()->create([
            'pertanyaan' => 'Bagaimana mengisi tarif listrik?',
            'jawaban' => 'Isi golongan tarif di Profil Kost.',
            'urutan' => 0,
        ]);
    }

    public function test_tanpa_kata_kunci_semua_faq_urut_berdasarkan_urutan(): void
    {
        // urutan 0 (FAQ 3) → 1 (FAQ 1) → 2 (FAQ 2)
        $this->assertSame(
            [$this->faqTarif->id, $this->faqPemakaian->id, $this->faqToken->id],
            $this->service->cari(null)->pluck('id')->all(),
        );
    }

    public function test_kata_kunci_kosong_atau_spasi_dianggap_semua(): void
    {
        $this->assertCount(3, $this->service->cari(''));
        $this->assertCount(3, $this->service->cari('   '));
    }

    public function test_pencarian_tidak_membedakan_huruf_besar_kecil(): void
    {
        // "TOKEN" hanya ada di pertanyaan FAQ 2 ("prediksi token")
        $this->assertSame([$this->faqToken->id], $this->service->cari('TOKEN')->pluck('id')->all());
    }

    public function test_kata_kunci_juga_dicari_di_jawaban(): void
    {
        // "Profil Kost" hanya muncul di jawaban FAQ 3
        $this->assertSame([$this->faqTarif->id], $this->service->cari('profil kost')->pluck('id')->all());
    }

    public function test_kata_kunci_dirapikan_spasinya(): void
    {
        $this->assertSame([$this->faqToken->id], $this->service->cari('  token  ')->pluck('id')->all());
    }

    public function test_kata_kunci_tidak_ditemukan_menghasilkan_kosong(): void
    {
        $this->assertTrue($this->service->cari('meteran')->isEmpty());
    }

    public function test_urutan_sama_diurutkan_berdasarkan_id(): void
    {
        $kedua = Faq::factory()->create(['pertanyaan' => 'FAQ urutan nol kedua?', 'urutan' => 0]);

        $this->assertSame(
            [$this->faqTarif->id, $kedua->id],
            $this->service->cari(null)->take(2)->pluck('id')->all(),
        );
    }

    public function test_query_bisa_dipaginasi_dengan_aturan_yang_sama(): void
    {
        $halaman = $this->service->query('token')->paginate(10);

        $this->assertSame(1, $halaman->total());
        $this->assertSame($this->faqToken->id, $halaman->first()->id);
    }
}
