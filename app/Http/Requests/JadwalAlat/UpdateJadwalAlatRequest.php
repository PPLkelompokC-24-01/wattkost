<?php

namespace App\Http\Requests\JadwalAlat;

/** Validasi ubah jadwal: aturannya sama dengan tambah, tetapi jadwal yang sedang diubah tidak dihitung tabrakan. */
class UpdateJadwalAlatRequest extends StoreJadwalAlatRequest
{
    protected function kecualiId(): ?int
    {
        return $this->route('jadwal')?->id;
    }
}
