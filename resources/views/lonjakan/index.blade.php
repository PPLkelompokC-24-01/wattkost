{{--
    PBI 22 — Peringatan Lonjakan Pemakaian (fungsi Lonjakan di docs/desain/figma-make/pages.txt).
    Pilihan "Sensitivitas" tidak dibuat (PERUBAHAN-RANCANGAN no. 29). Titik lonjakan di grafik belum diberi warna
    karena x-chart belum mendukungnya (milik P4); tanggal lonjakan terlihat di tabel.
--}}
<x-layouts.app title="Peringatan Lonjakan">
    <x-page-header sub="Pemakaian harian yang melonjak di atas 150% rata-rata 7 hari sebelumnya." />

    @unless ($deteksiAktif)
        <x-alert tone="info" class="mb-6">Deteksi lonjakan aktif setelah ada catatan pemakaian 7 hari berturut-turut.</x-alert>
    @endunless

    <x-card title="Pemakaian 30 Hari">
        <x-chart :labels="$grafik['labels']" :datasets="[['label' => 'Pemakaian', 'data' => $grafik['data']]]" satuan="kWh"
            kosong="Belum ada catatan pemakaian dalam 30 hari terakhir." />
    </x-card>

    <x-card title="Peringatan Terbaru" class="mt-6">
        @if ($daftarPeringatan->isEmpty())
            <x-empty-state judul="Belum ada peringatan" pesan="Peringatan muncul saat pemakaian satu hari melonjak jauh di atas biasanya."
                icon="chart" />
        @else
            <x-table :head="['Tanggal', 'Alat', 'Normal', 'Hari Itu', 'Tingkat', 'Aksi']" :align="['l', 'l', 'r', 'r', 'l', 'l']">
                @foreach ($daftarPeringatan as $peringatan)
                    <tr data-peringatan="{{ $peringatan->id }}" @if ($peringatan->dicek_pada === null) data-sorot @endif>
                        <td class="font-medium whitespace-nowrap">{{ $peringatan->tanggal->translatedFormat('d M Y') }}</td>
                        <td>{{ $peringatan->alatListrik?->nama_alat ?? '—' }}</td>
                        <td class="text-right whitespace-nowrap">{{ kwh((float) $peringatan->kwh_rata_rata) }}</td>
                        <td class="text-right whitespace-nowrap">
                            {{ kwh((float) $peringatan->kwh_tanggal) }} ({{ angka((float) $peringatan->rasio, 1) }}×)
                        </td>
                        <td>
                            @if ($peringatan->tingkat === \App\Models\PeringatanLonjakan::TINGKAT_TINGGI)
                                <x-badge tone="danger">Tinggi</x-badge>
                            @else
                                <x-badge tone="warning">Sedang</x-badge>
                            @endif
                        </td>
                        <td>
                            @if ($peringatan->dicek_pada)
                                <x-badge>Sudah dicek</x-badge>
                            @else
                                <form method="POST" action="{{ route('lonjakan.cek', $peringatan) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-button small variant="secondary" type="submit">Tandai Sudah Dicek</x-button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>

            @if ($daftarPeringatan->hasPages())
                <nav class="flex items-center justify-between gap-3 mt-4 text-sm text-secondary" aria-label="Halaman">
                    <span>Halaman {{ $daftarPeringatan->currentPage() }} dari {{ $daftarPeringatan->lastPage() }}</span>
                    <div class="flex gap-2">
                        @if (! $daftarPeringatan->onFirstPage())
                            <x-button small variant="secondary" :href="$daftarPeringatan->previousPageUrl()">← Sebelumnya</x-button>
                        @endif
                        @if ($daftarPeringatan->hasMorePages())
                            <x-button small variant="secondary" :href="$daftarPeringatan->nextPageUrl()">Berikutnya →</x-button>
                        @endif
                    </div>
                </nav>
            @endif
        @endif
    </x-card>
</x-layouts.app>
