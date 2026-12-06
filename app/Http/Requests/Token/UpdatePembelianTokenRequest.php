<?php

namespace App\Http\Requests\Token;

use App\Models\PembelianToken;
use Illuminate\Validation\Validator;

/**
 * Validasi ubah pembelian token: aturannya sama dengan catat, ditambah satu aturan PBI 19:
 * nominal pembelian yang dipakai patungan tidak boleh diubah (bagian patungan dihitung dari nominal ini).
 */
class UpdatePembelianTokenRequest extends StorePembelianTokenRequest
{
    /** Hanya dicek kalau isian lain sudah valid dan pembelian milik user login (milik orang lain → 403 dari Policy). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $pembelian = $this->route('pembelian');

                if ($validator->errors()->isNotEmpty()
                    || ! $pembelian instanceof PembelianToken
                    || $pembelian->user_id !== $this->user()->id) {
                    return;
                }

                if ($this->integer('nominal') !== $pembelian->nominal && $pembelian->patunganToken()->exists()) {
                    $validator->errors()->add('nominal', 'Pembelian ini dipakai di patungan. Ubah atau hapus patungannya dulu.');
                }
            },
        ];
    }
}
