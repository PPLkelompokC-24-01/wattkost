<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pengingat token hampir/sudah habis (PBI 09). Judul & pesan disusun PengingatTokenService.
 * SEMENTARA extends Notification karena NotifikasiWattKost (PBI 31) belum ada di develop.
 * Saat PBI 31 merge: ganti ke `extends NotifikasiWattKost`, lalu hapus via(), toArray(), toMail() di bawah.
 */
class PengingatTokenNotification extends Notification
{
    public function __construct(
        private string $judul,
        private string $pesan,
        private bool $denganEmail,
    ) {}

    public function jenis(): string
    {
        return 'pengingat_token';
    }

    public function judul(): string
    {
        return $this->judul;
    }

    public function pesan(): string
    {
        return $this->pesan;
    }

    public function url(): ?string
    {
        return route('analisis.prediksi');
    }

    /** Nilai pengingat_email milik user saat pengingat dibuat. */
    public function kirimEmail(object $notifiable): bool
    {
        return $this->denganEmail;
    }

    // ---- Sementara (sama dengan kontrak NotifikasiWattKost di docs/pbi/PBI-31-notifikasi.md); hapus saat PBI 31 merge ----

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->kirimEmail($notifiable) ? ['database', 'mail'] : ['database'];
    }

    /** @return array{jenis: string, judul: string, pesan: string, url: ?string} */
    public function toArray(object $notifiable): array
    {
        return [
            'jenis' => $this->jenis(),
            'judul' => $this->judul(),
            'pesan' => $this->pesan(),
            'url' => $this->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = (new MailMessage)->subject($this->judul())->line($this->pesan());

        return $this->url() ? $email->action('Buka WattKost', $this->url()) : $email;
    }
}
