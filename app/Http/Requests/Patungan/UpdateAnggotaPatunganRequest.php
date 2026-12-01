<?php

namespace App\Http\Requests\Patungan;

use Illuminate\Validation\Rules\Unique;

/** Validasi ubah teman patungan: aturannya sama dengan tambah, tetapi nama milik anggota itu sendiri diabaikan. */
class UpdateAnggotaPatunganRequest extends StoreAnggotaPatunganRequest
{
    protected function aturanNamaUnik(): Unique
    {
        return parent::aturanNamaUnik()->ignore($this->route('anggota'));
    }
}
