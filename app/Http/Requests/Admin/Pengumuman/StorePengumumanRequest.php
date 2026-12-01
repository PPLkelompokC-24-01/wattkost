<?php

namespace App\Http\Requests\Admin\Pengumuman;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi tambah pengumuman (PBI 29). `dibuat_oleh` diisi controller, bukan dari form. */
class StorePengumumanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:150'],
            'isi' => ['required', 'string', 'max:2000'],
            'tampil_mulai' => ['required', 'date'],
            'tampil_sampai' => ['nullable', 'date', 'after_or_equal:tampil_mulai'], // kosong = tampil terus
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'judul' => 'judul',
            'isi' => 'isi pengumuman',
            'tampil_mulai' => 'tampil mulai',
            'tampil_sampai' => 'tampil sampai',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tampil_sampai.after_or_equal' => 'Tanggal tampil sampai tidak boleh sebelum tanggal tampil mulai.', // UC-29 A1
        ];
    }
}
