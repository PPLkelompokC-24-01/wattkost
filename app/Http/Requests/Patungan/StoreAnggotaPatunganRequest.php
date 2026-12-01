<?php

namespace App\Http\Requests\Patungan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** Validasi tambah teman patungan (PBI 27). Aturan yang sama dipakai UpdateAnggotaPatunganRequest. */
class StoreAnggotaPatunganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // kepemilikan anggota dicek AnggotaPatunganPolicy
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100', $this->aturanNamaUnik()],
            'kamar' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Nama unik hanya di antara anggota MILIK USER yang belum dihapus.
     * Nama yang sama di daftar user lain, atau milik anggota yang sudah dihapus (soft delete), boleh dipakai.
     */
    protected function aturanNamaUnik(): Unique
    {
        return Rule::unique('anggota_patungan', 'nama')
            ->where('user_id', $this->user()->id)
            ->whereNull('deleted_at');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nama.unique' => 'Nama ini sudah ada di daftar teman patunganmu.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nama' => 'nama',
            'kamar' => 'kamar',
        ];
    }
}
