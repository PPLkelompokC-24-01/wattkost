<?php

namespace App\Services;

use App\Models\AnggotaPatungan;
use App\Models\PatunganBagian;
use App\Models\PatunganToken;
use App\Models\PembelianToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * PBI 19 Patungan token: membagi nominal satu pembelian token ke beberapa orang dan mencatat siapa yang sudah lunas.
 *
 * Bagian pembeli sendiri ("Saya") = patungan_bagian.anggota_patungan_id null, selalu lunas sejak dibuat.
 * Urutan orang: Saya (kalau ikut) lalu teman urut nama A–Z. Sisa pembulatan masuk ke orang pertama.
 */
final class PatunganService
{
    /**
     * Bagi rata; sisa pembulatan masuk ke orang PERTAMA (pembeli kalau ikut).
     * Contoh: 100.000 / 3 → [33.334, 33.333, 33.333].
     *
     * @return list<int>
     */
    public function bagiRata(int $nominal, int $jumlahOrang): array
    {
        if ($jumlahOrang < 1) {
            throw new InvalidArgumentException('Jumlah orang patungan minimal 1.');
        }

        $bagian = array_fill(0, $jumlahOrang, intdiv($nominal, $jumlahOrang));
        $bagian[0] += $nominal % $jumlahOrang;

        return $bagian;
    }

    /**
     * Buat patungan untuk satu pembelian token milik $user.
     *
     * @param  Collection<int, AnggotaPatungan>  $anggota  teman yang ikut (sudah divalidasi milik $user)
     */
    public function buat(User $user, PembelianToken $pembelian, Collection $anggota, bool $sayaIkut = true, ?string $catatan = null): PatunganToken
    {
        // null = "Saya". Teman diurutkan A–Z supaya pembagian sisa pembulatan selalu sama.
        $orang = $anggota->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)
            ->pluck('id')
            ->when($sayaIkut, fn (Collection $c) => $c->prepend(null))
            ->values();

        $nominal = $this->bagiRata($pembelian->nominal, $orang->count());

        return DB::transaction(function () use ($user, $pembelian, $orang, $nominal, $catatan) {
            $patungan = $user->patunganToken()->create([
                'pembelian_token_id' => $pembelian->id,
                'catatan' => $catatan,
            ]);

            foreach ($orang as $i => $anggotaId) {
                $patungan->patunganBagian()->create([
                    'anggota_patungan_id' => $anggotaId,
                    'nominal' => $nominal[$i],
                    'lunas_pada' => $anggotaId === null ? now() : null, // bagian Saya otomatis lunas
                ]);
            }

            return $patungan;
        });
    }

    /**
     * Ubah nominal tiap bagian secara manual (UC-19 A4). Status lunas tidak di-reset.
     *
     * @param  array<int|string, int|string>  $nominalPerBagian  [patungan_bagian.id => nominal]; harus memuat semua bagian patungan ini
     *
     * @throws ValidationException kalau id bagian tidak cocok atau total ≠ nominal pembelian
     */
    public function ubahBagian(PatunganToken $patungan, array $nominalPerBagian, ?string $catatan): void
    {
        $daftarBagian = $patungan->patunganBagian()->get()->keyBy('id');
        $idDikirim = collect(array_keys($nominalPerBagian))->map(fn ($id) => (int) $id)->sort()->values();

        if ($idDikirim->all() !== $daftarBagian->keys()->sort()->values()->all()) {
            throw ValidationException::withMessages(['bagian' => 'Daftar bagian tidak sesuai dengan patungan ini.']);
        }

        $totalPembelian = $patungan->pembelianToken->nominal;

        if (array_sum(array_map('intval', $nominalPerBagian)) !== $totalPembelian) {
            throw ValidationException::withMessages(['bagian' => 'Total bagian harus '.rupiah($totalPembelian).'.']);
        }

        DB::transaction(function () use ($patungan, $daftarBagian, $nominalPerBagian, $catatan) {
            foreach ($nominalPerBagian as $id => $nominal) {
                $daftarBagian[(int) $id]->update(['nominal' => (int) $nominal]);
            }

            $patungan->update(['catatan' => $catatan]);
        });
    }

    /** Toggle status lunas. @return bool true kalau sekarang lunas */
    public function tandaiLunas(PatunganBagian $bagian): bool
    {
        $bagian->update(['lunas_pada' => $bagian->lunas_pada === null ? now() : null]);

        return $bagian->lunas_pada !== null;
    }

    /**
     * Persen tidak dibulatkan; view yang menampilkan 1 desimal (33,3 %).
     *
     * @return array{terkumpul: int, sisa: int, persen: float}
     */
    public function ringkasan(PatunganToken $patungan): array
    {
        $total = $patungan->pembelianToken->nominal;
        $terkumpul = (int) $patungan->patunganBagian()->whereNotNull('lunas_pada')->sum('nominal');

        return [
            'terkumpul' => $terkumpul,
            'sisa' => max(0, $total - $terkumpul),
            'persen' => $total > 0 ? $terkumpul / $total * 100 : 0.0,
        ];
    }
}
