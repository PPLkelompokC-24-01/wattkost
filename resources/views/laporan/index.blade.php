{{-- PBI 14 — Laporan Bulanan. Tata letak mengikuti fungsi Laporan() di docs/desain/figma-make/pages.txt. Angka dari LaporanService. --}}
@php
    $bulanQuery = ['bulan' => $bulan->format('Y-m')];
    $perbandingan = match ($hasil->statusPerubahan) {
        'turun' => '↓ '.angka(abs($hasil->persenPerubahan), 1).'%',
        'naik' => '↑ '.angka($hasil->persenPerubahan, 1).'%',
        'sama' => '0%',
        default => '—', // belum ada data bulan lalu
    };
@endphp

<x-layouts.app title="Laporan Bulanan">
    <x-page-header :sub="'Ringkasan pemakaian dan biaya listrik '.$hasil->periode.' yang bisa diunduh sebagai PDF.'">
        <x-pilih-bulan />
        @if ($hasil->adaData)
            <x-button :href="route('laporan.unduh', $bulanQuery)" data-unduh-pdf>Unduh PDF</x-button>
        @else
            {{-- UC-14 A1: bulan tanpa data → tombol nonaktif --}}
            <x-button disabled data-unduh-pdf class="disabled:opacity-50 disabled:cursor-not-allowed">Unduh PDF</x-button>
        @endif
    </x-page-header>

    @if (! $hasil->adaData)
        <x-card data-laporan-kosong>
            <x-empty-state judul="Belum ada data pemakaian di bulan ini"
                pesan="Catat durasi pemakaian alat dulu supaya laporan bulanan bisa dibuat. Atau pilih bulan lain."
                :href="route('pemakaian.index')" aksi="Catat Pemakaian" icon="file" />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <x-card title="Ringkasan Bulanan" data-ringkasan>
                <x-info-row label="Total kWh">{{ kwh($hasil->totalKwh) }}</x-info-row>
                <x-info-row label="Total biaya">{{ $hasil->totalBiaya === null ? '—' : rupiah($hasil->totalBiaya) }}</x-info-row>
                <x-info-row label="Bulan sebelumnya">{{ kwh($hasil->kwhBulanLalu) }}</x-info-row>
                <x-info-row label="Perbandingan">{{ $perbandingan }}</x-info-row>
                <x-info-row label="Jejak karbon">{{ angka($hasil->kgCo2, 2) }} kg CO₂</x-info-row>
                <x-info-row label="Total pembelian token">
                    @if ($hasil->pembelianToken->jumlahTransaksi > 0)
                        {{ rupiah($hasil->pembelianToken->totalPengeluaran) }} ({{ $hasil->pembelianToken->jumlahTransaksi }}×)
                    @else
                        Belum ada
                    @endif
                </x-info-row>

                @if ($hasil->totalBiaya === null)
                    {{-- UC-14 A2 --}}
                    <p class="mt-3 text-xs text-mute">
                        Biaya belum bisa dihitung. <a href="{{ route('profil.show') }}" class="text-aqua hover:text-lime">Isi tarif di Profil Kost</a>
                    </p>
                @endif

                <p class="text-sm font-medium mt-5 mb-2">3 Alat Terboros</p>
                <ol class="flex flex-col gap-1" data-alat-terboros>
                    @foreach ($hasil->alatTerboros as $i => $alat)
                        <li class="text-sm py-1">
                            {{ $i + 1 }}. {{ $alat['namaAlat'] }} — {{ kwh($alat['kwhPerBulan']) }}
                            <span class="text-mute">({{ angka($alat['persentase'], 1) }}%)</span>
                        </li>
                    @endforeach
                </ol>
            </x-card>

            <x-card title="Grafik Laporan" class="lg:col-span-2">
                <x-chart type="bar" satuan="kWh" :tinggi="384" :labels="$hasil->perAlat->pluck('namaAlat')->all()"
                    :datasets="[['label' => 'Pemakaian '.$hasil->periode, 'data' => $hasil->perAlat->pluck('kwh')->all()]]" />
                <p class="mt-3 text-xs text-mute">Angka ini perkiraan berdasarkan data yang kamu isi.</p>
            </x-card>
        </div>
    @endif
</x-layouts.app>
