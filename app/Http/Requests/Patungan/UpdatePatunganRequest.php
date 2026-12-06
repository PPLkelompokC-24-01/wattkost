<?php

namespace App\Http\Requests\Patungan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi ubah bagian patungan (PBI 19 UC-19 A4). Format: bagian[<patungan_bagian.id>] = nominal.
 * Kecocokan id bagian dan total = nominal pembelian dicek PatunganService::ubahBagian().
 */
class UpdatePatunganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // kepemilikan patungan dicek PatunganTokenPolicy
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'bagian' => ['required', 'array'],
            'bagian.*' => ['required', 'integer', 'min:0', 'max:10000000'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'bagian.*.required' => 'Setiap bagian wajib diisi.',
            'bagian.*.integer' => 'Bagian harus berupa angka rupiah utuh.',
            'bagian.*.min' => 'Bagian tidak boleh kurang dari Rp0.',
            'bagian.*.max' => 'Bagian terlalu besar.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'bagian' => 'bagian',
            'catatan' => 'catatan',
        ];
    }
}
