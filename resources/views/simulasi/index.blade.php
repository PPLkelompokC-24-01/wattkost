{{-- PBI 16 — Simulasi Hemat. Angka dari SimulasiService; view hanya memformat. Hasil tidak disimpan. --}}
@php
    $teksBulan = $bulan->isSameMonth(now()) ? 'bulan ini' : $bulan->translatedFormat('F Y');
    $alatDipilih = old('alat', request()->query('alat'));
    $kurangiJam = request()->query('kurangi_jam', 1);
    $biaya = fn (?int $n) => $n === null ? '—' : rupiah($n); // A3: tarif kosong → "—"
@endphp

<x-layouts.app title="Simulasi Hemat">
    <x-page-header sub="Coba kurangi jam pemakaian satu alat dan lihat potensi hematnya sebelum mengubah kebiasaan.">
        <x-pilih-bulan />
    </x-page-header>

    @if ($daftarAlat->isEmpty())
        {{-- A1 --}}
        <x-card>
            <x-empty-state judul="Belum ada alat listrik" pesan="Tambahkan alat listrik dan catat pemakaiannya supaya bisa disimulasikan."
                :href="route('alat.index')" aksi="Tambah Alat" icon="plug" />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <x-card title="Parameter Simulasi" id="kartu-parameter">
                {{-- novalidate: batas 0–24 & kelipatan 0,5 dicek server supaya pesan error-nya seragam --}}
                <form method="GET" action="{{ route('simulasi.index') }}" class="flex flex-col gap-5" novalidate>
                    <input type="hidden" name="bulan" value="{{ $bulan->format('Y-m') }}">

                    <x-select name="alat" label="Pilih Alat" stacked>
                        <option value="">Pilih alat</option>
                        @foreach ($daftarAlat as $alat)
                            <option value="{{ $alat->id }}" @selected((string) $alatDipilih === (string) $alat->id)>
                                {{ $alat->nama_alat }} ({{ $alat->daya_watt }} W)
                            </option>
                        @endforeach
                    </x-select>

                    <div class="flex flex-col gap-3">
                        {{-- Slider 0–4 jam tanpa name (tidak ikut terkirim); nilainya disalin ke kolom angka di bawah --}}
                        <label for="slider-jam" class="text-sm font-semibold">Kurangi jam per hari</label>
                        <input type="range" id="slider-jam" min="0" max="4" step="0.5"
                            value="{{ min(4, max(0, (float) old('kurangi_jam', $kurangiJam))) }}"
                            oninput="this.form.elements.kurangi_jam.value = this.value"
                            class="w-full accent-aqua">
                        <x-input name="kurangi_jam" type="number" :value="$kurangiJam" step="0.5" min="0"
                            suffix="jam" aria-label="Pengurangan jam per hari"
                            oninput="document.getElementById('slider-jam').value = this.value" />
                        <p class="text-xs text-mute">Geser 0–4 jam, atau ketik sampai 24 jam (kelipatan 0,5).</p>
                    </div>

                    <x-button type="submit">Hitung</x-button>
                </form>
            </x-card>

            <div class="flex flex-col gap-6 lg:col-span-2">
                @if ($hasil === null)
                    <x-card>
                        <x-empty-state judul="Pilih alat untuk mulai" icon="leaf"
                            pesan="Pilih alat dan atur pengurangan jam, lalu tekan Hitung untuk melihat potensi hemat per bulan." />
                    </x-card>
                @elseif (! $hasil->adaData)
                    {{-- A2 --}}
                    <x-alert tone="info" id="pesan-tanpa-catatan">
                        Alat ini belum punya catatan pemakaian {{ $teksBulan }}.
                        <a href="{{ route('pemakaian.index') }}" class="underline">Catat pemakaian</a> dulu supaya bisa disimulasikan.
                    </x-alert>
                @else
                    <p class="text-sm text-secondary">
                        Simulasi <span class="font-semibold text-white">{{ $hasil->namaAlat }}</span> untuk {{ $teksBulan }}:
                        dari rata-rata {{ angka($hasil->rataJamSekarang, 1) }} jam menjadi {{ angka($hasil->jamSesudah, 1) }} jam per hari.
                    </p>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <x-card title="Sebelum" id="kartu-sebelum">
                            <x-info-row label="Jam per hari">{{ angka($hasil->rataJamSekarang, 1) }} jam</x-info-row>
                            <x-info-row label="kWh per bulan">{{ kwh($hasil->kwhSebelum) }}</x-info-row>
                            <x-info-row label="Biaya per bulan">{{ $biaya($hasil->biayaSebelum) }}</x-info-row>
                        </x-card>

                        <x-card title="Sesudah" id="kartu-sesudah">
                            <x-info-row label="Jam per hari">{{ angka($hasil->jamSesudah, 1) }} jam</x-info-row>
                            <x-info-row label="kWh per bulan">{{ kwh($hasil->kwhSesudah) }}</x-info-row>
                            <x-info-row label="Biaya per bulan">{{ $biaya($hasil->biayaSesudah) }}</x-info-row>
                        </x-card>
                    </div>

                    <x-stat-card label="Potensi Hemat per Bulan" icon="leaf" tone="highlight" big id="kartu-hemat"
                        :value="kwh($hasil->kwhHemat)"
                        :note="$hasil->biayaHemat === null
                            ? 'Isi tarif di Profil Kost untuk melihat potensi hemat dalam rupiah.'
                            : 'Hemat '.rupiah($hasil->biayaHemat).' per bulan'" />

                    <p class="text-xs text-mute">Angka ini perkiraan berdasarkan catatan pemakaian yang kamu isi.</p>
                @endif
            </div>
        </div>
    @endif
</x-layouts.app>
