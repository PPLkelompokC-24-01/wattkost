<x-layouts.app title="Golongan Tarif">
    <x-page-header sub="Golongan dan tarif PLN yang dipilih penghuni di Profil Kost untuk menghitung biaya listrik" />

    <x-card>
        <div class="flex flex-col gap-3 mb-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-mute">Perbarui tarif setiap awal triwulan sesuai pengumuman PLN.</p>
            <x-button data-buka-modal="modal-tambah">+ Tambah Golongan</x-button>
        </div>

        @if ($daftarGolongan->isEmpty())
            <x-empty-state judul="Belum ada golongan tarif" pesan="Tambahkan golongan agar penghuni bisa memilihnya di Profil Kost."
                modal="modal-tambah" aksi="+ Tambah Golongan" icon="bolt" />
        @else
            <x-table :head="['Golongan', 'Daya (VA)', 'Tarif per kWh', 'Subsidi', 'Pemakai', 'Aksi']" :align="['l', 'r', 'r', 'l', 'r', 'l']">
                @foreach ($daftarGolongan as $golongan)
                    <tr @if ($ubah?->id === $golongan->id) data-sorot @endif>
                        <td class="font-medium">{{ $golongan->nama }}</td>
                        <td class="text-right">{{ angka($golongan->daya_va, 0) }} VA</td>
                        <td class="text-right">{{ rupiah((float) $golongan->tarif_per_kwh, 2) }}</td>
                        <td>
                            @if ($golongan->subsidi)
                                <x-badge>Subsidi</x-badge>
                            @else
                                <x-badge tone="neutral">Non-subsidi</x-badge>
                            @endif
                        </td>
                        <td class="text-right">{{ $golongan->jumlah_pemakai }} penghuni</td>
                        <td>
                            <div class="flex gap-2">
                                <x-button small variant="secondary"
                                    :href="route('admin.golongan.index', ['ubah' => $golongan->id])">Edit</x-button>
                                {{-- Golongan yang masih dipakai tetap bisa diklik: server menolak dengan pesan (UC-26 A2) --}}
                                <form method="POST" action="{{ route('admin.golongan.destroy', $golongan) }}"
                                    onsubmit="return confirm(@js('Yakin hapus "'.$golongan->nama.'"?'))">
                                    @csrf
                                    @method('DELETE')
                                    <x-button small variant="danger" type="submit">Hapus</x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        @endif
    </x-card>

    <x-form-modal id="modal-tambah" title="Tambah Golongan Tarif" :action="route('admin.golongan.store')">
        @include('admin.golongan.partials.form', ['golongan' => null, 'jumlahPemakai' => 0])
    </x-form-modal>

    @if ($ubah)
        <x-form-modal id="modal-ubah" title="Ubah Golongan Tarif" form="ubah" method="PUT" buka
            :action="route('admin.golongan.update', $ubah)">
            @include('admin.golongan.partials.form', [
                'golongan' => $ubah,
                'jumlahPemakai' => $daftarGolongan->firstWhere('id', $ubah->id)?->jumlah_pemakai ?? 0,
            ])
        </x-form-modal>
    @endif
</x-layouts.app>
