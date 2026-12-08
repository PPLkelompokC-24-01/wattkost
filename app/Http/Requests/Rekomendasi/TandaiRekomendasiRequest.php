<?php

namespace App\Http\Requests\Rekomendasi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi tandai/batalkan rekomendasi (PBI 12). */
class TandaiRekomendasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // alat dibatasi milik user login lewat rule exists di bawah
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tips_hemat_id' => ['required', 'integer', Rule::exists('tips_hemat', 'id')],
            // Hanya alat milik user login yang belum dihapus
            'alat_listrik_id' => ['required', 'integer', Rule::exists('alat_listrik', 'id')
                ->where('user_id', $this->user()->id)
                ->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tips_hemat_id.exists' => 'Tips hemat tidak ditemukan.',
            'alat_listrik_id.exists' => 'Alat listrik tidak ditemukan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'tips_hemat_id' => 'tips hemat',
            'alat_listrik_id' => 'alat listrik',
        ];
    }
}
