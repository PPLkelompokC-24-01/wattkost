{{-- PBI 27 Teman patungan. Pola CRUD modal (KONVENSI.md): tambah lewat modal, ubah lewat ?ubah={id}. --}}
<x-layouts.app title="Teman Patungan">
    <x-page-header sub="Daftar teman yang biasa ikut patungan token listrik denganmu">
        {{-- Halaman Patungan Token (PBI 19) belum ada; arahkan ke patungan.index setelah PBI 19 masuk --}}
        <x-button variant="secondary" :href="route('token.index')">← Token Listrik</x-button>
        <x-button data-buka-modal="modal-tambah">+ Tambah Teman</x-button>
    </x-page-header>

    <x-card>
        @if ($daftarAnggota->isEmpty())
            {{-- UC-27 A1: belum ada anggota --}}
            <x-empty-state judul="Belum ada teman patungan"
                pesan="Tambahkan teman (nama dan nomor kamar) supaya saat patungan token kamu tinggal memilih."
                modal="modal-tambah" aksi="+ Tambah Teman" icon="users" />
        @else
            <x-table :head="['Nama', 'Kamar', 'Ikut Patungan', 'Aksi']" :align="['l', 'l', 'r', 'l']">
                @foreach ($daftarAnggota as $anggota)
                    <tr @if ($ubah?->id === $anggota->id) data-sorot @endif>
                        <td class="font-medium">{{ $anggota->nama }}</td>
                        <td>{{ $anggota->kamar ?? '–' }}</td>
                        <td class="text-right">{{ $anggota->patungan_bagian_count }} kali</td>
                        <td>
                            <div class="flex gap-2">
                                <x-button small variant="secondary"
                                    :href="route('patungan.anggota.index', ['ubah' => $anggota->id])">Ubah</x-button>
                                <form method="POST" action="{{ route('patungan.anggota.destroy', $anggota) }}"
                                    onsubmit="return confirm(@js('Yakin hapus '.$anggota->nama.' dari daftar teman patungan? Riwayat patungan tetap menampilkan namanya.'))">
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

    <x-form-modal id="modal-tambah" title="Tambah Teman" :action="route('patungan.anggota.store')">
        @include('patungan.anggota.partials.form', ['anggota' => null])
    </x-form-modal>

    @if ($ubah)
        <x-form-modal id="modal-ubah" title="Ubah Teman" form="ubah" method="PUT" buka
            :action="route('patungan.anggota.update', $ubah)">
            @include('patungan.anggota.partials.form', ['anggota' => $ubah])
        </x-form-modal>
    @endif
</x-layouts.app>
