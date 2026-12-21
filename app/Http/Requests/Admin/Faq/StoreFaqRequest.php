<?php

namespace App\Http\Requests\Admin\Faq;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi tambah FAQ (PBI 30). urutan boleh kosong → disimpan 0 oleh controller. */
class StoreFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pertanyaan' => ['required', 'string', 'max:255'],
            'jawaban' => ['required', 'string', 'max:5000'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'pertanyaan' => 'pertanyaan',
            'jawaban' => 'jawaban',
            'urutan' => 'urutan',
        ];
    }
}
