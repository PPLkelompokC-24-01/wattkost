<?php

namespace App\Http\Requests\Simulasi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi parameter simulasi hemat (PBI 16). Dipakai di method GET, hasil simulasi tidak disimpan. */
class HitungSimulasiRequest extends FormRequest
{
    /**
     * Gagal validasi → kembali ke form kosong (bukan URL sebelumnya yang bisa jadi berisi query tidak valid).
     * Pesan error & input lama tetap dibawa lewat session.
     */
    protected $redirectRoute = 'simulasi.index';

    public function authorize(): bool
    {
        return true; // kepemilikan alat dicek rule exists
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Hanya alat aktif milik user login (alat orang lain / sudah dihapus → ditolak)
            'alat' => ['nullable', 'integer', Rule::exists('alat_listrik', 'id')
                ->where('user_id', $this->user()->id)
                ->whereNull('deleted_at')],
            // nullable: tanpa alat, kolom kosong tidak dianggap error (required_with tetap jalan kalau alat diisi)
            'kurangi_jam' => ['nullable', 'required_with:alat', 'numeric', 'min:0', 'max:24', 'multiple_of:0.5'],
            'bulan' => ['nullable', 'date_format:Y-m'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'kurangi_jam.required_with' => 'Isi pengurangan jam per hari.',
            'kurangi_jam.min' => 'Pengurangan jam harus antara 0 sampai 24 jam.',
            'kurangi_jam.max' => 'Pengurangan jam harus antara 0 sampai 24 jam.',
            'kurangi_jam.multiple_of' => 'Pengurangan jam harus kelipatan 0,5 jam.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'alat' => 'alat',
            'kurangi_jam' => 'pengurangan jam',
            'bulan' => 'bulan',
        ];
    }
}
