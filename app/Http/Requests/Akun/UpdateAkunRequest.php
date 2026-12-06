<?php

namespace App\Http\Requests\Akun;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi ubah nama & email akun sendiri (PBI 32). `role` tidak ada di sini, jadi tidak pernah diterima. */
class UpdateAkunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // selalu akun yang login ($request->user()), tanpa id di route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // Email boleh sama dengan email sendiri, tapi tidak boleh dipakai akun lain (UC-32 A1)
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => 'Email ini sudah dipakai akun lain.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
        ];
    }
}
