<?php

namespace Tests\Support;

use App\Notifications\NotifikasiWattKost;

/** Turunan NotifikasiWattKost khusus test PBI 31 (meniru cara PBI 09 & 22 memakainya). */
class NotifikasiUji extends NotifikasiWattKost
{
    public function __construct(
        private readonly string $judulUji = 'Token hampir habis',
        private readonly ?string $urlUji = null,
        private readonly bool $denganEmail = false,
    ) {}

    public function jenis(): string
    {
        return 'uji';
    }

    public function judul(): string
    {
        return $this->judulUji;
    }

    public function pesan(): string
    {
        return 'Sisa token diperkirakan habis dalam 2 hari.';
    }

    public function url(): ?string
    {
        return $this->urlUji;
    }

    public function kirimEmail(object $notifiable): bool
    {
        return $this->denganEmail;
    }
}
