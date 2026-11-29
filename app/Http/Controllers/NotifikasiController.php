<?php

namespace App\Http\Controllers;

use App\Services\NotifikasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 31 Kelola notifikasi: lihat, tandai dibaca (satu/semua), hapus (satu/yang sudah dibaca).
 * Tidak ada FormRequest karena input hanya {id} (UUID, dibatasi whereUuid di route).
 * Notifikasi milik user lain → 404 (service mengambil lewat $user->notifications()).
 */
class NotifikasiController extends Controller
{
    public function __construct(private readonly NotifikasiService $notifikasiService) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('notifikasi.index', [
            'daftarNotifikasi' => $this->notifikasiService->daftar($user),
            'jumlahBelumDibaca' => $this->notifikasiService->jumlahBelumDibaca($user),
            'jumlahSudahDibaca' => $this->notifikasiService->jumlahSudahDibaca($user),
        ]);
    }

    /** Tandai dibaca lalu buka halaman tujuan (hanya host aplikasi ini), selain itu kembali ke daftar. */
    public function baca(Request $request, string $id): RedirectResponse
    {
        $notifikasi = $this->notifikasiService->tandaiDibaca($request->user(), $id);
        $tujuan = $this->notifikasiService->urlTujuan($notifikasi);

        return $tujuan ? redirect()->to($tujuan) : redirect()->route('notifikasi.index');
    }

    public function bacaSemua(Request $request): RedirectResponse
    {
        $this->notifikasiService->tandaiSemuaDibaca($request->user());

        return redirect()->route('notifikasi.index')->with('sukses', 'Semua notifikasi ditandai dibaca.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $this->notifikasiService->hapus($request->user(), $id);

        return redirect()->route('notifikasi.index')->with('sukses', 'Notifikasi dihapus.');
    }

    public function bersihkan(Request $request): RedirectResponse
    {
        $jumlah = $this->notifikasiService->hapusYangSudahDibaca($request->user());

        return redirect()->route('notifikasi.index')
            ->with('sukses', "{$jumlah} notifikasi yang sudah dibaca dihapus.");
    }
}
