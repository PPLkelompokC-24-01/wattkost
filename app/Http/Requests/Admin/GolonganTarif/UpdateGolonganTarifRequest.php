<?php

namespace App\Http\Requests\Admin\GolonganTarif;

use Illuminate\Validation\Rule;

/** Validasi ubah golongan tarif: sama dengan tambah, tetapi nama milik golongan itu sendiri tidak dianggap duplikat. */
class UpdateGolonganTarifRequest extends StoreGolonganTarifRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'nama' => ['required', 'string', 'max:40', Rule::unique('golongan_tarif', 'nama')->ignore($this->route('golongan'))],
        ];
    }
}
