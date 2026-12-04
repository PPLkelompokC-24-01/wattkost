<?php

namespace App\Http\Requests\Admin\GolonganTarif;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi tambah golongan tarif PLN (PBI 26). Aturan yang sama dipakai UpdateGolonganTarifRequest. */
class StoreGolonganTarifRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** Checkbox subsidi yang tidak dicentang tidak terkirim → anggap false. */
    protected function prepareForValidation(): void
    {
        $this->merge(['subsidi' => $this->boolean('subsidi')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:40', Rule::unique('golongan_tarif', 'nama')],
            'daya_va' => ['required', 'integer', 'between:1,200000'],
            // max:5000 sama dengan batas tarif di form Profil Kost (UpdateProfilKostRequest, PBI 15)
            'tarif_per_kwh' => ['required', 'numeric', 'gt:0', 'max:5000'],
            'subsidi' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nama' => 'nama golongan',
            'daya_va' => 'daya (VA)',
            'tarif_per_kwh' => 'tarif per kWh',
            'subsidi' => 'subsidi',
        ];
    }
}
