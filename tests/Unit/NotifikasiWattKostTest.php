<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\Support\NotifikasiUji;
use Tests\TestCase;

class NotifikasiWattKostTest extends TestCase
{
    public function test_via_hanya_database_kalau_tidak_kirim_email(): void
    {
        $notifikasi = new NotifikasiUji(denganEmail: false);

        $this->assertSame(['database'], $notifikasi->via(new User));
    }

    public function test_via_database_dan_mail_kalau_kirim_email(): void
    {
        $notifikasi = new NotifikasiUji(denganEmail: true);

        $this->assertSame(['database', 'mail'], $notifikasi->via(new User));
    }

    public function test_to_array_berisi_4_kunci(): void
    {
        $data = (new NotifikasiUji('Token hampir habis', 'http://localhost/prediksi'))->toArray(new User);

        $this->assertSame([
            'jenis' => 'uji',
            'judul' => 'Token hampir habis',
            'pesan' => 'Sisa token diperkirakan habis dalam 2 hari.',
            'url' => 'http://localhost/prediksi',
        ], $data);
    }

    public function test_url_default_null(): void
    {
        $this->assertNull((new NotifikasiUji)->toArray(new User)['url']);
    }

    public function test_to_mail_subject_judul_line_pesan_dan_action_url(): void
    {
        $email = (new NotifikasiUji('Token hampir habis', 'http://localhost/prediksi'))->toMail(new User);

        $this->assertSame('Token hampir habis', $email->subject);
        $this->assertContains('Sisa token diperkirakan habis dalam 2 hari.', $email->introLines);
        $this->assertSame('http://localhost/prediksi', $email->actionUrl);
    }

    public function test_to_mail_tanpa_action_kalau_url_kosong(): void
    {
        $email = (new NotifikasiUji)->toMail(new User);

        $this->assertNull($email->actionUrl);
    }
}
