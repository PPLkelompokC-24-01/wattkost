{{-- PBI 10 Dashboard pemakaian. Tata letak mengikuti fungsi Dashboard() di docs/desain/figma-make/pages.txt. --}}
<x-layouts.app title="Dashboard">
    @php
        // Link tab dibangun dengan urutan query yang sama dengan url()->full() (bulan, lalu tren) supaya x-tabs
        // menyorot tab yang benar. Harian = URL halaman ini kalau tren efektifnya harian (termasuk tanpa ?tren=).
        $bulanQuery = is_string(request('bulan')) ? ['bulan' => request('bulan')] : [];
        $tabTren = [
            'Harian' => $hasil->tren === 'harian' ? url()->full() : route('dashboard', $bulanQuery),
            'Mingguan' => route('dashboard', [...$bulanQuery, 'tren' => 'mingguan']),
            'Bulanan' => route('dashboard', [...$bulanQuery, 'tren' => 'bulanan']),
        ];
        $labelPeriode = ['harian' => 'Tanggal', 'mingguan' => 'Minggu', 'bulanan' => 'Bulan'][$hasil->tren];

        $tanpaTarif = $hasil->estimasiBiaya === null; // UC-10 A2
        $persen = match ($hasil->statusPerubahan) {
            'turun' => 'Hemat '.angka(abs($hasil->persenPerubahan), 1).'%',
            'naik' => 'Naik '.angka($hasil->persenPerubahan, 1).'%',
            'sama' => '0%',
            default => '—', // tanpa pembanding
        };
    @endphp

    @includeIf('pengumuman._daftar-aktif') {{-- PBI 29 (Dhias); tidak tampil selama partial belum ada --}}

    <x-page-header :sub="'Ringkasan pemakaian '.$periode->translatedFormat('F Y')">
        <x-pilih-bulan />
        @if (Route::has('perbandingan.index'))
            <x-button variant="secondary" :href="route('perbandingan.index', $bulanQuery)">Perbandingan Pemakaian</x-button>
        @endif
        @if (Route::has('analisis.biaya'))
            <x-button variant="secondary" :href="route('analisis.biaya', $bulanQuery)">Estimasi Biaya</x-button>
        @endif
        @if (Route::has('lonjakan.index'))
            <x-button variant="secondary" :href="route('lonjakan.index')">Peringatan Lonjakan</x-button>
        @endif
    </x-page-header>

    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4 mb-6">
        <x-stat-card data-kartu="total" label="Total kWh" :value="kwh($hasil->totalKwh)" icon="bolt" tone="highlight" />
        <x-stat-card data-kartu="rata" label="Rata-rata kWh/hari" :value="kwh($hasil->rataKwhPerHari)" icon="chart" />
        @if ($tanpaTarif)
            <x-stat-card data-kartu="biaya" label="Estimasi biaya" value="—" icon="receipt"
                note="Isi tarif di Profil Kost" :href="Route::has('profil.show') ? route('profil.show') : null" />
        @else
            <x-stat-card data-kartu="biaya" label="Estimasi biaya" :value="rupiah($hasil->estimasiBiaya)" icon="receipt"
                note="Perkiraan 1 bulan" :href="Route::has('analisis.biaya') ? route('analisis.biaya', $bulanQuery) : null" />
        @endif
        <x-stat-card data-kartu="penghematan" label="Persentase penghematan" :value="$persen" icon="target"
            :href="Route::has('perbandingan.index') ? route('perbandingan.index', $bulanQuery) : null" />
    </div>

    @if ($hasil->hariTercatat === 0)
        {{-- UC-10 A1: bulan terpilih tanpa catatan → empty state menggantikan grafik & rincian --}}
        <x-card data-empty-dashboard>
            <x-empty-state judul="Catat pemakaian harian dulu"
                pesan="Belum ada catatan pemakaian di bulan ini, jadi tren dan rincian belum bisa ditampilkan."
                :href="route('pemakaian.index')" aksi="Catat Pemakaian" icon="calendar" />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-5">
            <x-card title="Tren Pemakaian" class="lg:col-span-3" data-tren="{{ $hasil->tren }}">
                <x-tabs :items="$tabTren" class="mb-4" />
                <x-chart :labels="$hasil->baris->pluck('label')->all()"
                    :datasets="[['label' => 'Pemakaian', 'data' => $hasil->baris->pluck('kwh')->all()]]" satuan="kWh" />
            </x-card>

            <x-card title="Rincian" class="lg:col-span-2">
                <x-table :head="[$labelPeriode, 'kWh', 'Biaya']" :align="['l', 'r', 'r']">
                    @foreach ($hasil->baris->reverse() as $baris)
                        <tr data-baris-rincian>
                            <td class="whitespace-nowrap">{{ $baris['label'] }}</td>
                            <td class="text-right whitespace-nowrap">{{ kwh($baris['kwh']) }}</td>
                            <td class="text-right whitespace-nowrap">{{ $baris['biaya'] === null ? '—' : rupiah($baris['biaya']) }}</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>
    @endif
</x-layouts.app>
