{{-- PBI 29 — Kelola Pengumuman (admin). Belum ada di Figma; mengikuti gaya halaman Admin Tips (tabel + modal). --}}
@php
    $badge = [
        'aktif' => ['tone' => 'good', 'label' => 'Aktif'],
        'terjadwal' => ['tone' => 'warning', 'label' => 'Terjadwal'],
        'berakhir' => ['tone' => 'neutral', 'label' => 'Berakhir'],
    ];
@endphp

<x-layouts.app title="Kelola Pengumuman">
    <x-page-header sub="Info penting untuk penghuni, tampil di Dashboard selama periode tampil">
        <x-button data-buka-modal="modal-tambah">+ Tambah Pengumuman</x-button>
    </x-page-header>

    <x-card>
        @if ($daftarPengumuman->isEmpty())
            <x-empty-state judul="Belum ada pengumuman" pesan="Tambahkan pengumuman, misalnya jadwal pemadaman atau perubahan tarif."
                modal="modal-tambah" aksi="+ Tambah Pengumuman" icon="megaphone" />
        @else
            <x-table :head="['Judul', 'Periode Tampil', 'Status', 'Pembuat', 'Aksi']">
                @foreach ($daftarPengumuman as $pengumuman)
                    <tr data-pengumuman="{{ $pengumuman->id }}" @if ($ubah?->id === $pengumuman->id) data-sorot @endif>
                        <td class="py-3">
                            <p class="font-medium">{{ $pengumuman->judul }}</p>
                            <p class="text-xs text-mute mt-1">{{ Str::limit($pengumuman->isi, 80) }}</p>
                        </td>
                        <td class="whitespace-nowrap">{{ $pengumuman->tampil_mulai->translatedFormat('d M Y').' – '.($pengumuman->tampil_sampai?->translatedFormat('d M Y') ?? 'seterusnya') }}</td>
                        <td>
                            <x-badge :tone="$badge[$status[$pengumuman->id]]['tone']">{{ $badge[$status[$pengumuman->id]]['label'] }}</x-badge>
                        </td>
                        <td>{{ $pengumuman->pembuat?->name ?? '—' }}</td>
                        <td>
                            <div class="flex gap-2">
                                <x-button small variant="secondary"
                                    :href="route('admin.pengumuman.index', [...request()->except('ubah'), 'ubah' => $pengumuman->id])">Ubah</x-button>
                                <form method="POST" action="{{ route('admin.pengumuman.destroy', $pengumuman) }}"
                                    onsubmit="return confirm(@js('Yakin hapus pengumuman "'.$pengumuman->judul.'"?'))">
                                    @csrf
                                    @method('DELETE')
                                    <x-button small variant="danger" type="submit">Hapus</x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            @if ($daftarPengumuman->hasPages())
                <div class="flex items-center justify-between gap-3 mt-4">
                    <p class="text-sm text-mute">Halaman {{ $daftarPengumuman->currentPage() }} dari {{ $daftarPengumuman->lastPage() }}</p>
                    <div class="flex gap-2">
                        @unless ($daftarPengumuman->onFirstPage())
                            <x-button small variant="secondary" :href="$daftarPengumuman->previousPageUrl()">Sebelumnya</x-button>
                        @endunless
                        @if ($daftarPengumuman->hasMorePages())
                            <x-button small variant="secondary" :href="$daftarPengumuman->nextPageUrl()">Berikutnya</x-button>
                        @endif
                    </div>
                </div>
            @endif
        @endif
    </x-card>

    <x-form-modal id="modal-tambah" title="Tambah Pengumuman" :action="route('admin.pengumuman.store')">
        @include('admin.pengumuman.partials.form', ['pengumuman' => null])
    </x-form-modal>

    @if ($ubah)
        <x-form-modal id="modal-ubah" title="Ubah Pengumuman" form="ubah" method="PUT" buka
            :action="route('admin.pengumuman.update', $ubah)">
            @include('admin.pengumuman.partials.form', ['pengumuman' => $ubah])
        </x-form-modal>
    @endif
</x-layouts.app>
