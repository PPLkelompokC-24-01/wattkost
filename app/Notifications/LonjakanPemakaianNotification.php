<?php

namespace App\Notifications;

/**
 * Peringatan lonjakan pemakaian harian (PBI 22). Pesan disusun DeteksiLonjakanService.
 * via(), toArray(), toMail() diwarisi dari NotifikasiWattKost (PBI 31).
 */
class LonjakanPemakaianNotification extends NotifikasiWattKost
{
    public function __construct(
        private string $pesan,
        private bool $denganEmail,
    ) {}

    public function jenis(): string
    {
        return 'lonjakan';
    }

    public function judul(): string
    {
        return 'Pemakaian listrik melonjak';
    }

    public function pesan(): string
    {
        return $this->pesan;
    }

    public function url(): ?string
    {
        return route('lonjakan.index');
    }

    /** Mengikuti pengingat_email milik user saat peringatan dibuat. */
    public function kirimEmail(object $notifiable): bool
    {
        return $this->denganEmail;
    }
}
