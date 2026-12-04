<?php

namespace App\Http\Requests\Akun;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi ganti kata sandi sendiri (PBI 32). Sandi lama wajib benar (UC-32 A2). */
class UpdateSandiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // selalu akun yang login ($request->user()), tanpa id di route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sandi_lama' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:sandi_lama'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sandi_lama.current_password' => 'Kata sandi lama salah.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi lama.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'sandi_lama' => 'kata sandi lama',
            'password' => 'kata sandi baru',
            'password_confirmation' => 'konfirmasi kata sandi baru',
        ];
    }
}
