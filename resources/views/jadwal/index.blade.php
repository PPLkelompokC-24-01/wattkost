{{-- PBI 28 Jadwal pemakaian alat. Pola CRUD modal (KONVENSI.md): tambah lewat modal, ubah lewat ?ubah={id}. --}}
@inject('jadwalService', 'App\Services\JadwalAlatService')

<x-layouts.app title="Jadwal Pemakaian Alat">
    <x-page-header sub="Atur hari dan jam pemakaian alat, lalu lihat perkiraan kWh per minggu">
        <x-button variant="secondary" :href="route('alat.index')">← Alat Listrik</x-button>
        <x-button variant="secondary" :href="route('simulasi.index')">Coba Simulasi Hemat</x-button>
        @if ($daftarAlat->isNotEmpty())
            <x-button data-buka-modal="modal-tambah">+ Tambah Jadwal</x-button>
        @endif
    </x-page-header>

    @if ($daftarAlat->isEmpty())
        {{-- UC-28 A1: belum punya alat --}}
        <x-card>
            <x-empty-state judul="Belum ada alat listrik" pesan="Tambahkan alat dulu sebelum membuat jadwal pemakaian."
                :href="route('alat.index')" aksi="Buka Alat Listrik" icon="plug" />
        </x-card>
    @elseif ($jadwalPerHari->isEmpty())
        <x-card>
            <x-empty-state judul="Belum ada jadwal" pesan="Buat jadwal pertama supaya pemakaian alat lebih teratur."
                modal="modal-tambah" aksi="+ Tambah Jadwal" icon="calendar" />
        </x-card>
    @else
        <div class="flex flex-col gap-6">
            <x-card title="Ringkasan per Minggu" id="ringkasan-mingguan">
                <div class="grid gap-4 sm:grid-cols-2 mb-5">
                    <x-stat-card label="Total jam per minggu" :value="$jadwalService->labelJam($totalJam)" icon="calendar" />
                    <x-stat-card label="Perkiraan kWh per minggu" :value="kwh($totalKwh)" icon="bolt" tone="highlight" />
                </div>
                <x-table :head="['Alat', 'Jam/minggu', 'kWh/minggu']" :align="['l', 'r', 'r']">
                    @foreach ($ringkasan as $baris)
                        <tr>
                            <td class="font-medium">{{ $baris['namaAlat'] }}</td>
                            <td class="text-right">{{ $jadwalService->labelJam($baris['jamPerMinggu']) }}</td>
                            <td class="text-right">{{ kwh($baris['kwhPerMinggu']) }}</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>

            @foreach (\App\Services\JadwalAlatService::NAMA_HARI as $hari => $namaHari)
                @if ($jadwalPerHari->has($hari))
                    <x-card :title="$namaHari" id="hari-{{ $hari }}">
                        <x-table :head="['Alat', 'Jam', 'Durasi', 'Aksi']" :align="['l', 'l', 'r', 'l']">
                            @foreach ($jadwalPerHari[$hari] as $jadwal)
                                @php
                                    $rentang = substr($jadwal->jam_mulai, 0, 5).'–'.substr($jadwal->jam_selesai, 0, 5);
                                @endphp
                                <tr @if ($ubah?->id === $jadwal->id) data-sorot @endif>
                                    <td class="font-medium">{{ $jadwal->alatListrik->nama_alat }}</td>
                                    <td>{{ $rentang }}</td>
                                    <td class="text-right">{{ $jadwalService->labelJam($jadwalService->durasiJam($jadwal)) }}</td>
                                    <td>
                                        <div class="flex gap-2">
                                            <x-button small variant="secondary"
                                                :href="route('jadwal.index', ['ubah' => $jadwal->id])">Ubah</x-button>
                                            <form method="POST" action="{{ route('jadwal.destroy', $jadwal) }}"
                                                onsubmit="return confirm(@js('Yakin hapus jadwal '.$jadwal->alatListrik->nama_alat.' hari '.$namaHari.' '.$rentang.'?'))">
                                                @csrf
                                                @method('DELETE')
                                                <x-button small variant="danger" type="submit">Hapus</x-button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </x-table>
                    </x-card>
                @endif
            @endforeach
        </div>
    @endif

    @if ($daftarAlat->isNotEmpty())
        <x-form-modal id="modal-tambah" title="Tambah Jadwal" :action="route('jadwal.store')">
            @include('jadwal.partials.form', ['jadwal' => null])
        </x-form-modal>
    @endif

    @if ($ubah)
        <x-form-modal id="modal-ubah" title="Ubah Jadwal" form="ubah" method="PUT" buka
            :action="route('jadwal.update', $ubah)">
            @include('jadwal.partials.form', ['jadwal' => $ubah])
        </x-form-modal>
    @endif
</x-layouts.app>
