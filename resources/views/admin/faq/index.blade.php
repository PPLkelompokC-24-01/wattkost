<x-layouts.app title="Kelola FAQ">
    <x-page-header>
        <x-button data-buka-modal="modal-tambah">+ Tambah FAQ</x-button>
    </x-page-header>

    <x-card>
        <div class="mb-4">
            <x-search placeholder="Cari FAQ..." />
        </div>

        @if ($daftarFaq->isEmpty())
            @if (request()->filled('q'))
                <x-empty-state judul="FAQ tidak ditemukan" pesan="Coba kata kunci lain."
                    :href="route('admin.faq.index')" aksi="Tampilkan semua FAQ" icon="search" />
            @else
                <x-empty-state judul="Belum ada FAQ" pesan="Tambahkan pertanyaan pertama untuk dibaca penghuni."
                    modal="modal-tambah" aksi="+ Tambah FAQ" icon="help" />
            @endif
        @else
            {{-- x-table sudah overflow-x-auto: di 375px tabel digeser di dalam kartu --}}
            <x-table :head="['Pertanyaan', 'Urutan', 'Aksi']" :align="['l', 'r', 'l']">
                @foreach ($daftarFaq as $faq)
                    <tr @if ($ubah?->id === $faq->id) data-sorot @endif>
                        <td class="py-3 min-w-60">
                            <p class="font-medium">{{ $faq->pertanyaan }}</p>
                            <p class="text-xs text-mute mt-1">{{ Str::limit($faq->jawaban, 80) }}</p>
                        </td>
                        <td class="text-right">{{ $faq->urutan }}</td>
                        <td>
                            <div class="flex gap-2">
                                <x-button small variant="secondary"
                                    :href="route('admin.faq.index', [...request()->except('ubah'), 'ubah' => $faq->id])">Edit</x-button>
                                <form method="POST" action="{{ route('admin.faq.destroy', $faq) }}"
                                    onsubmit="return confirm(@js('Yakin hapus FAQ "'.$faq->pertanyaan.'"?'))">
                                    @csrf
                                    @method('DELETE')
                                    <x-button small variant="danger" type="submit">Hapus</x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            @if ($daftarFaq->hasPages())
                <div class="flex items-center justify-between gap-3 mt-4">
                    <p class="text-sm text-mute">Halaman {{ $daftarFaq->currentPage() }} dari {{ $daftarFaq->lastPage() }}</p>
                    <div class="flex gap-2">
                        @unless ($daftarFaq->onFirstPage())
                            <x-button small variant="secondary" :href="$daftarFaq->previousPageUrl()">Sebelumnya</x-button>
                        @endunless
                        @if ($daftarFaq->hasMorePages())
                            <x-button small variant="secondary" :href="$daftarFaq->nextPageUrl()">Berikutnya</x-button>
                        @endif
                    </div>
                </div>
            @endif
        @endif
    </x-card>

    <x-form-modal id="modal-tambah" title="Tambah FAQ" :action="route('admin.faq.store')">
        @include('admin.faq.partials.form', ['faq' => null])
    </x-form-modal>

    @if ($ubah)
        <x-form-modal id="modal-ubah" title="Ubah FAQ" form="ubah" method="PUT" buka
            :action="route('admin.faq.update', $ubah)">
            @include('admin.faq.partials.form', ['faq' => $ubah])
        </x-form-modal>
    @endif
</x-layouts.app>
