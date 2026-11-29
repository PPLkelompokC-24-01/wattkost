<?php

namespace App\Notifications;

/**
 * Pengingat token hampir/sudah habis (PBI 09). Judul & pesan disusun PengingatTokenService.
 * via(), toArray(), toMail() diwarisi dari NotifikasiWattKost (PBI 31).
 */
class PengingatTokenNotification extends NotifikasiWattKost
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
}
