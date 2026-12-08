<?php

namespace App\Services;

use App\Data\EstimasiAlat;
use App\Data\Rekomendasi;
use App\Models\AlatListrik;
use App\Models\RekomendasiDitandai;
use App\Models\TipsHemat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekomendasi hemat (PBI 12): tips yang cocok dengan alat paling boros + potensi hematnya.
 * Urutan boros dari PeringkatAlatService (PBI 4), rumus kWh dari KonsumsiService (PBI 3), tarif dari TarifService (PBI 15).
 */
final class RekomendasiService
{
    private const JUMLAH_ALAT = 3;

    private const MAKS_TIPS_PER_ALAT = 2;

    private const KATEGORI_UMUM = 'Umum';

    /** Potensi hemat dihitung dari pengurangan 1 jam per hari. */
    private const JAM_DIKURANGI = 1.0;

    public function __construct(
        private PeringkatAlatService $peringkat,
        private KonsumsiService $konsumsi,
        private TarifService $tarif,
    ) {}

    /** @return Collection<int, Rekomendasi> urut alat paling boros */
    public function daftar(User $user, int $tahun, int $bulan): Collection
    {
        $alatBoros = $this->alatBoros($user, $tahun, $bulan);
        $tips = TipsHemat::query()->latest()->latest('id')->get()->groupBy('kategori');
        $tipsUmum = $tips->get(self::KATEGORI_UMUM, collect());

        // A1: belum ada alat/pemakaian → semua tips umum tanpa alat & tanpa angka
        if ($alatBoros->isEmpty()) {
            return $tipsUmum->map(fn (TipsHemat $t) => new Rekomendasi($t->id, null, null, $t->judul, $t->isi, null, null, false))->values();
        }

        $hariDalamBulan = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        $tarif = $this->tarif->tarifPerKwh($user);
        $ditandai = $user->rekomendasiDitandai()->get()
            ->mapWithKeys(fn (RekomendasiDitandai $r) => ["{$r->tips_hemat_id}-{$r->alat_listrik_id}" => true]);

        return $alatBoros->flatMap(function (EstimasiAlat $alat) use ($tips, $tipsUmum, $hariDalamBulan, $tarif, $ditandai) {
            // A3: kategori alat tidak punya tips → 1 tips umum
            $tipsAlat = $tips->get($alat->kategori)?->take(self::MAKS_TIPS_PER_ALAT) ?? $tipsUmum->take(1);

            $jamDikurangi = min(self::JAM_DIKURANGI, $alat->rataJamPerHari);
            $kwhHemat = $this->konsumsi->hitungKwh($alat->dayaWatt, $alat->jumlah, $jamDikurangi) * $hariDalamBulan;
            $rupiahHemat = $tarif === null ? null : (int) round($kwhHemat * $tarif); // A2

            return $tipsAlat->map(fn (TipsHemat $t) => new Rekomendasi(
                tipsId: $t->id,
                alatId: $alat->alatId,
                namaAlat: $alat->namaAlat,
                judul: $t->judul,
                isi: $t->isi,
                kwhHematPerBulan: $kwhHemat,
                rupiahHematPerBulan: $rupiahHemat,
                sudahDilakukan: $ditandai->has("{$t->id}-{$alat->alatId}"),
                jamDikurangi: $jamDikurangi,
            ));
        })->values();
    }

    /** Pasang/batalkan tanda: true kalau sekarang tertanda, false kalau tanda dihapus. */
    public function tandai(User $user, TipsHemat $tips, AlatListrik $alat): bool
    {
        $kunci = ['tips_hemat_id' => $tips->id, 'alat_listrik_id' => $alat->id];

        if ($user->rekomendasiDitandai()->where($kunci)->delete() > 0) {
            return false;
        }

        $user->rekomendasiDitandai()->firstOrCreate($kunci);

        return true;
    }

    /**
     * 3 alat AKTIF paling boros. Peringkat diambil tanpa batas karena masih memuat alat terhapus yang punya
     * catatan bulan itu; alat terhapus dibuang dulu (tidak bisa ditandai), baru diambil 3 teratas.
     *
     * @return Collection<int, EstimasiAlat>
     */
    private function alatBoros(User $user, int $tahun, int $bulan): Collection
    {
        $idAktif = $user->alatListrik()->pluck('id');

        return $this->peringkat->peringkat($user, $tahun, $bulan)
            ->pluck('estimasi')
            ->filter(fn (EstimasiAlat $alat) => $idAktif->contains($alat->alatId))
            ->take(self::JUMLAH_ALAT)
            ->values();
    }
}
