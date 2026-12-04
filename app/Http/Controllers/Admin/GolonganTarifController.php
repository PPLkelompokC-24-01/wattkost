<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GolonganTarif\StoreGolonganTarifRequest;
use App\Http\Requests\Admin\GolonganTarif\UpdateGolonganTarifRequest;
use App\Models\GolonganTarif;
use App\Services\TarifService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 26 — Kelola golongan tarif PLN (admin). Tambah & ubah lewat modal (pola CRUD di KONVENSI.md).
 * Akses dijaga middleware 'role:admin'; golongan tidak dimiliki per user, jadi tanpa Policy.
 * Sinkronisasi ke profil penghuni ada di TarifService::perbaruiGolongan().
 */
class GolonganTarifController extends Controller
{
    public function __construct(private TarifService $tarifService) {}

    public function index(Request $request): View
    {
        $daftarGolongan = GolonganTarif::query()->orderBy('daya_va')->orderBy('id')->get()
            ->each(fn (GolonganTarif $golongan) => $golongan->jumlah_pemakai = $this->tarifService->jumlahPemakai($golongan));

        return view('admin.golongan.index', [
            'daftarGolongan' => $daftarGolongan,
            // ?ubah=ID yang tidak ada (mis. sudah dihapus admin lain) → 404
            'ubah' => $request->filled('ubah') ? GolonganTarif::findOrFail($request->integer('ubah')) : null,
        ]);
    }

    public function store(StoreGolonganTarifRequest $request): RedirectResponse
    {
        GolonganTarif::create($request->validated());

        return redirect()->route('admin.golongan.index')->with('sukses', 'Golongan tarif berhasil ditambahkan.');
    }

    public function update(UpdateGolonganTarifRequest $request, GolonganTarif $golongan): RedirectResponse
    {
        $this->tarifService->perbaruiGolongan($golongan, $request->validated());

        return redirect()->route('admin.golongan.index')->with('sukses', 'Golongan tarif berhasil diperbarui.');
    }

    public function destroy(GolonganTarif $golongan): RedirectResponse
    {
        $jumlah = $this->tarifService->jumlahPemakai($golongan);
        if ($jumlah > 0) { // UC-26 A2
            return redirect()->route('admin.golongan.index')->with('gagal', "Golongan ini dipakai {$jumlah} penghuni, tidak bisa dihapus.");
        }

        $golongan->delete();

        return redirect()->route('admin.golongan.index')->with('sukses', 'Golongan tarif berhasil dihapus.');
    }
}
