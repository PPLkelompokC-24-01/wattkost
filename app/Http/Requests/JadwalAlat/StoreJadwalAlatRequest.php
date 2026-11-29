<?php

namespace App\Http\Requests\JadwalAlat;

use App\Services\JadwalAlatService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi tambah jadwal alat (PBI 28). Aturan yang sama dipakai UpdateJadwalAlatRequest. */
class StoreJadwalAlatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // kepemilikan jadwal dicek JadwalAlatPolicy, kepemilikan alat dicek rule exists
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Hanya alat aktif milik user login (alat orang lain / sudah dihapus → ditolak)
            'alat_listrik_id' => ['required', 'integer', Rule::exists('alat_listrik', 'id')
                ->where('user_id', $this->user()->id)
                ->whereNull('deleted_at')],
            'hari' => ['required', 'integer', 'between:1,7'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            // Tidak boleh melewati tengah malam (22:00–02:00 ditolak), lihat spesifikasi PBI 28
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
        ];
    }

    /** Cek tabrakan dengan jadwal lain untuk alat & hari yang sama, hanya kalau isian lain sudah valid. */
    public function after(JadwalAlatService $jadwalService): array
    {
        return [
            function (Validator $validator) use ($jadwalService) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $ditabrak = $jadwalService->jadwalBertabrakan(
                    $this->user(),
                    $this->integer('alat_listrik_id'),
                    $this->integer('hari'),
                    $this->input('jam_mulai'),
                    $this->input('jam_selesai'),
                    $this->kecualiId(),
                );

                if ($ditabrak) {
                    $validator->errors()->add('jam_mulai', sprintf(
                        'Jadwal bertabrakan dengan jadwal %s hari %s %s–%s.',
                        $ditabrak->alatListrik->nama_alat,
                        JadwalAlatService::NAMA_HARI[$ditabrak->hari],
                        substr($ditabrak->jam_mulai, 0, 5),
                        substr($ditabrak->jam_selesai, 0, 5),
                    ));
                }
            },
        ];
    }

    /**
     * Data siap simpan: jam "H:i" → "H:i:s" (format sama di MySQL & SQLite, lihat docs/DATABASE.md).
     *
     * @return array{alat_listrik_id:int, hari:int, jam_mulai:string, jam_selesai:string}
     */
    public function dataJadwal(): array
    {
        $data = $this->validated();

        return [
            'alat_listrik_id' => (int) $data['alat_listrik_id'],
            'hari' => (int) $data['hari'],
            'jam_mulai' => $data['jam_mulai'].':00',
            'jam_selesai' => $data['jam_selesai'].':00',
        ];
    }

    /** Jadwal yang tidak ikut dicek tabrakan. Tambah: tidak ada. */
    protected function kecualiId(): ?int
    {
        return null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hari.between' => 'Pilih hari antara Senin sampai Minggu.',
            'jam_mulai.date_format' => 'Jam mulai harus berupa jam, contoh 20:00.',
            'jam_selesai.date_format' => 'Jam selesai harus berupa jam, contoh 23:00.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai di hari yang sama. Jadwal yang melewati tengah malam belum didukung, jadi pisahkan menjadi dua jadwal (mis. 22:00–23:59 dan 00:00–02:00 hari berikutnya).',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'alat_listrik_id' => 'alat',
            'hari' => 'hari',
            'jam_mulai' => 'jam mulai',
            'jam_selesai' => 'jam selesai',
        ];
    }
}
