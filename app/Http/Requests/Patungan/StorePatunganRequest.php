<?php

namespace App\Http\Requests\Patungan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi buat patungan (PBI 19). Pembagian nominal dihitung PatunganService, bukan di sini. */
class StorePatunganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pembelian & teman dibatasi milik user login lewat rule exists di bawah
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'pembelian_token_id' => ['required', 'integer',
                Rule::exists('pembelian_token', 'id')->where('user_id', $userId),
                // UC-19 A3: satu pembelian maksimal satu patungan
                Rule::unique('patungan_token', 'pembelian_token_id')],
            'anggota' => ['required', 'array', 'min:1'],
            // Hanya teman milik user login yang belum dihapus
            'anggota.*' => ['integer', 'distinct',
                Rule::exists('anggota_patungan', 'id')->where('user_id', $userId)->whereNull('deleted_at')],
            'saya_ikut' => ['boolean'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pembelian_token_id.exists' => 'Pembelian token tidak ditemukan.',
            'pembelian_token_id.unique' => 'Pembelian ini sudah punya patungan.',
            'anggota.required' => 'Pilih minimal satu teman patungan.',
            'anggota.min' => 'Pilih minimal satu teman patungan.',
            'anggota.*.exists' => 'Teman patungan tidak ditemukan.',
            'anggota.*.distinct' => 'Teman patungan dipilih lebih dari sekali.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'pembelian_token_id' => 'pembelian token',
            'anggota' => 'teman patungan',
            'anggota.*' => 'teman patungan',
            'saya_ikut' => 'saya ikut menanggung',
            'catatan' => 'catatan',
        ];
    }
}
