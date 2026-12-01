<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Pengumuman\StorePengumumanRequest;
use App\Http\Requests\Admin\Pengumuman\UpdatePengumumanRequest;
use App\Models\Pengumuman;
use App\Services\PengumumanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 29 — Kelola Pengumuman (admin). Tambah & ubah lewat modal (pola CRUD di KONVENSI.md).
 * Akses dijaga middleware 'role:admin'; pengumuman tidak dimiliki per user, jadi tanpa Policy.
 */
class PengumumanController extends Controller
{
    public function __construct(private PengumumanService $service) {}

    public function index(Request $request): View
    {
        $daftarPengumuman = Pengumuman::query()
            ->with('pembuat')
            ->orderByDesc('tampil_mulai')->orderByDesc('id')
            ->paginate(10)->withQueryString();

        return view('admin.pengumuman.index', [
            'daftarPengumuman' => $daftarPengumuman,
            'status' => $daftarPengumuman->getCollection()
                ->mapWithKeys(fn (Pengumuman $p) => [$p->id => $this->service->status($p)]),
            // ?ubah=ID yang tidak ada (mis. sudah dihapus admin lain) → 404
            'ubah' => $request->filled('ubah') ? Pengumuman::findOrFail($request->integer('ubah')) : null,
        ]);
    }

    public function store(StorePengumumanRequest $request): RedirectResponse
    {
        Pengumuman::create([...$request->validated(), 'dibuat_oleh' => $request->user()->id]);

        return redirect()->route('admin.pengumuman.index')->with('sukses', 'Pengumuman berhasil ditambahkan.');
    }

    public function update(UpdatePengumumanRequest $request, Pengumuman $pengumuman): RedirectResponse
    {
        $pengumuman->update($request->validated());

        return redirect()->route('admin.pengumuman.index')->with('sukses', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Pengumuman $pengumuman): RedirectResponse
    {
        $pengumuman->delete();

        return redirect()->route('admin.pengumuman.index')->with('sukses', 'Pengumuman dihapus.');
    }
}
