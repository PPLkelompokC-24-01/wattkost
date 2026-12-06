<?php

namespace App\Http\Requests\Akun;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Validasi hapus akun sendiri (PBI 32, UC-32 A3). Nama field `password_hapus` (bukan `password`)
 * supaya errornya tidak ikut tampil di kartu Ganti Kata Sandi pada halaman yang sama.
 */
class HapusAkunRequest extends FormRequest
{
    /** Gagal validasi: kembali TANPA input, supaya `password_hapus` tidak tertulis ulang di HTML lewat old(). */
    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator, redirect($this->getRedirectUrl())->withErrors($validator, $this->errorBag));
    }

    public function authorize(): bool
    {
        return true; // selalu akun yang login ($request->user()), tanpa id di route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password_hapus' => ['required', 'current_password'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password_hapus.current_password' => 'Kata sandi salah.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'password_hapus' => 'kata sandi',
        ];
    }
}
