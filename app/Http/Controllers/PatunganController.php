<?php

namespace App\Http\Controllers;

use App\Http\Requests\Patungan\StorePatunganRequest;
use App\Http\Requests\Patungan\UpdatePatunganRequest;
use App\Models\PatunganBagian;
use App\Models\PatunganToken;
use App\Services\PatunganService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** PBI 19 Patungan token. Semua angka (pembagian, terkumpul, sisa, persen) dari PatunganService. */
class PatunganController extends Controller
{
    public function __construct(private readonly PatunganService $patunganService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        // ?pembelian=ID milik user lain / tidak ada → 404. Tanpa parameter → pembelian terbaru.
        $pembelian = $request->filled('pembelian')
            ? $user->pembelianToken()->findOrFail($request->integer('pembelian'))
            : $user->pembelianToken()->latest('tanggal_beli')->latest('id')->first();
        $patungan = $pembelian?->patunganToken?->load(['patunganBagian' => fn ($q) => $q->orderBy('id'), 'patunganBagian.anggotaPatungan']);

        return view('patungan.index', [
            'daftarPembelian' => $user->pembelianToken()->latest('tanggal_beli')->latest('id')->get(),
            'daftarAnggota' => $user->anggotaPatungan()->orderBy('nama')->get(),
            'pembelian' => $pembelian,
            'patungan' => $patungan,
            'ringkasan' => $patungan ? $this->patunganService->ringkasan($patungan) : null,
        ]);
    }

    public function store(StorePatunganRequest $request): RedirectResponse
    {
        $user = $request->user();
        $pembelian = $user->pembelianToken()->findOrFail($request->integer('pembelian_token_id'));
        $anggota = $user->anggotaPatungan()->whereIn('id', $request->validated('anggota'))->get();

        $this->patunganService->buat($user, $pembelian, $anggota, $request->boolean('saya_ikut'), $request->validated('catatan'));

        return redirect()->route('patungan.index', ['pembelian' => $pembelian->id])->with('sukses', 'Patungan berhasil dibuat.');
    }

    public function update(UpdatePatunganRequest $request, PatunganToken $patungan): RedirectResponse
    {
        Gate::authorize('update', $patungan);
        // Total ≠ nominal pembelian → ValidationException → kembali ke halaman dengan pesan error (UC-19 A4)
        $this->patunganService->ubahBagian($patungan, $request->validated('bagian'), $request->validated('catatan'));

        return redirect()->route('patungan.index', ['pembelian' => $patungan->pembelian_token_id])
            ->with('sukses', 'Bagian patungan berhasil diperbarui.');
    }

    public function destroy(PatunganToken $patungan): RedirectResponse
    {
        Gate::authorize('delete', $patungan);
        $patungan->delete(); // bagian ikut terhapus (cascadeOnDelete)

        return redirect()->route('patungan.index', ['pembelian' => $patungan->pembelian_token_id])
            ->with('sukses', 'Patungan dihapus.');
    }

    public function lunas(PatunganBagian $bagian): RedirectResponse
    {
        Gate::authorize('tandaiLunas', $bagian->patunganToken);
        $kembali = redirect()->route('patungan.index', ['pembelian' => $bagian->patunganToken->pembelian_token_id]);

        if ($bagian->anggota_patungan_id === null) {
            return $kembali->with('gagal', 'Bagian Saya selalu lunas.');
        }

        $nama = $bagian->anggotaPatungan->nama;

        return $kembali->with('sukses', $this->patunganService->tandaiLunas($bagian)
            ? "Bagian {$nama} ditandai lunas."
            : "Tanda lunas {$nama} dibatalkan.");
    }
}
