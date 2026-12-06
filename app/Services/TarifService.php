<?php

namespace App\Services;

use App\Models\GolonganTarif;
use App\Models\ProfilKost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tarif listrik penghuni (PBI 15) + golongan tarif PLN dari tabel (PBI 26). Kontrak dikunci di docs/ARSITEKTUR.md. */
final class TarifService
{
    /** Tarif dari profil kost user; null kalau profil belum diisi (dipakai PBI 18 A2). */
    public function tarifPerKwh(User $user): ?float
    {
        $tarif = $user->profilKost?->tarif_per_kwh;

        return $tarif === null ? null : (float) $tarif;
    }

    /**
     * Daftar golongan dari tabel golongan_tarif (PBI 26) untuk dropdown Profil Kost.
     * Bentuk array SAMA seperti versi config Sprint 1, jadi form PBI 15 tidak perlu diubah.
     * Urut daya_va, lalu id (urutan seeder = urutan config lama; 900 VA subsidi sebelum 900 VA-RTM).
     *
     * @return array<string, array{daya_va: int, tarif: float}>
     */
    public function daftarGolongan(): array
    {
        return GolonganTarif::query()
            ->orderBy('daya_va')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (GolonganTarif $golongan) => [
                $golongan->nama => ['daya_va' => $golongan->daya_va, 'tarif' => (float) $golongan->tarif_per_kwh],
            ])
            ->all();
    }

    /** Jumlah profil kost yang memakai golongan ini (dicocokkan lewat nama, tidak ada FK). */
    public function jumlahPemakai(GolonganTarif $golongan): int
    {
        return ProfilKost::query()->where('golongan_tarif', $golongan->nama)->count();
    }

    /**
     * Ubah golongan + sinkronkan profil penghuni yang memakainya, dalam satu transaksi (PBI 26 "Aturan ubah"):
     * - nama diubah  → profil_kost.golongan_tarif ikut ke nama baru;
     * - tarif diubah → profil_kost.tarif_per_kwh ikut tarif baru.
     * profil_kost.daya_va TIDAK diubah: daya bisa diisi sendiri oleh penghuni (golongan R-2 mencakup 3.500–5.500 VA).
     *
     * @param  array{nama: string, daya_va: int, tarif_per_kwh: float|int|string, subsidi: bool}  $data
     */
    public function perbaruiGolongan(GolonganTarif $golongan, array $data): GolonganTarif
    {
        return DB::transaction(function () use ($golongan, $data) {
            $namaLama = $golongan->nama;
            $golongan->update($data);

            $perubahan = [];
            if ($golongan->wasChanged('nama')) {
                $perubahan['golongan_tarif'] = $golongan->nama;
            }
            if ($golongan->wasChanged('tarif_per_kwh')) {
                $perubahan['tarif_per_kwh'] = $golongan->tarif_per_kwh;
            }

            if ($perubahan !== []) {
                ProfilKost::query()->where('golongan_tarif', $namaLama)->update($perubahan);
            }

            return $golongan;
        });
    }
}
