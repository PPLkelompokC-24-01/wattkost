<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Faq\StoreFaqRequest;
use App\Http\Requests\Admin\Faq\UpdateFaqRequest;
use App\Models\Faq;
use App\Services\FaqService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 30 — Kelola FAQ (admin). Tambah & ubah lewat modal (pola CRUD di KONVENSI.md).
 * Akses dijaga middleware 'role:admin'; FAQ tidak dimiliki per user, jadi tanpa Policy.
 * Aturan cari & urutan diambil dari FaqService supaya sama dengan halaman Bantuan.
 */
class FaqController extends Controller
{
    public function __construct(private readonly FaqService $faqService) {}

    public function index(Request $request): View|RedirectResponse
    {
        $q = $request->query('q');

        // ?q[]=x → buang q. Tidak cukup diabaikan: <x-search> mencetak request('q') dan akan error 500.
        if ($q !== null && ! is_string($q)) {
            return redirect()->route('admin.faq.index', $request->except('q'));
        }

        return view('admin.faq.index', [
            'daftarFaq' => $this->faqService->query($q)->paginate(10)->withQueryString(),
            // ?ubah=ID yang tidak ada (mis. sudah dihapus admin lain) → 404
            'ubah' => $request->filled('ubah') ? Faq::findOrFail($request->integer('ubah')) : null,
        ]);
    }

    public function store(StoreFaqRequest $request): RedirectResponse
    {
        // urutan kosong → 0 (kolom NOT NULL default 0)
        Faq::create([...$request->validated(), 'urutan' => $request->integer('urutan')]);

        return redirect()->route('admin.faq.index')->with('sukses', 'FAQ berhasil ditambahkan.');
    }

    public function update(UpdateFaqRequest $request, Faq $faq): RedirectResponse
    {
        $faq->update([...$request->validated(), 'urutan' => $request->integer('urutan')]);

        return redirect()->route('admin.faq.index')->with('sukses', 'FAQ berhasil diperbarui.');
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('admin.faq.index')->with('sukses', 'FAQ dihapus.');
    }
}
