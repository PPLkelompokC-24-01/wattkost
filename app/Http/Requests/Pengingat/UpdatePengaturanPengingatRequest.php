<?php

namespace App\Http\Requests\Pengingat;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pengaturan pengingat token (PBI 09). Form mengirim hidden "0" sebelum toggle/checkbox,
 * karena checkbox yang tidak dicentang tidak mengirim apa pun.
 */
class UpdatePengaturanPengingatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pengingat_aktif' => ['boolean'],
            'pengingat_batas_hari' => ['required', 'integer', 'min:1', 'max:14'],
            'pengingat_email' => ['boolean'],
        ];
    }

    /**
     * Data siap simpan; field boolean yang tidak terkirim sama sekali dianggap false.
     *
     * @return array{pengingat_aktif: bool, pengingat_batas_hari: int, pengingat_email: bool}
     */
    public function dataPengaturan(): array
    {
        return [
            'pengingat_aktif' => $this->boolean('pengingat_aktif'),
            'pengingat_batas_hari' => $this->integer('pengingat_batas_hari'),
            'pengingat_email' => $this->boolean('pengingat_email'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'pengingat_aktif' => 'aktifkan pengingat',
            'pengingat_batas_hari' => 'batas hari',
            'pengingat_email' => 'email',
        ];
    }
}
