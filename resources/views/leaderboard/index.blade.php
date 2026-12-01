{{--
    PBI 21 — Leaderboard. Tata letak mengikuti fungsi Leaderboard() di docs/desain/figma-make/pages.txt,
    tanpa kolom Kamar dan % Hemat (PERUBAHAN-RANCANGAN no. 30). Nama = samaran / "Saya" dari LeaderboardService.
--}}
<x-layouts.app title="Leaderboard">
    @php
        $baris = $hasil->baris;
        $saya = $hasil->posisiSaya;
        // Podium tampil 2–1–3 (indeks 1, 0, 2); kalau peserta < 3, yang tidak ada dilewati.
        $podium = collect([1, 0, 2])->filter(fn (int $i) => $baris->has($i));
    @endphp

    <x-page-header sub="Peringkat poin tantangan semua penghuni. Nama disamarkan untuk menjaga privasi.">
        {{-- Bulan = default: URL tanpa query tetap menyorot tab Bulan --}}
        <x-tabs :items="[
            'Minggu' => route('leaderboard.index', ['periode' => 'minggu']),
            'Bulan' => $hasil->periode === 'bulan' ? url()->full() : route('leaderboard.index'),
            'Semua' => route('leaderboard.index', ['periode' => 'semua']),
        ]" />
        <x-button variant="secondary" :href="route('tantangan.index')">← Tantangan</x-button>
    </x-page-header>

    @if ($baris->isEmpty())
        {{-- A1: belum ada yang punya poin di periode ini --}}
        <x-card>
            <x-empty-state judul="Belum ada poin" pesan="Belum ada poin. Ikuti tantangan pertama!"
                :href="route('tantangan.index')" aksi="Lihat tantangan" icon="trophy" />
        </x-card>
    @else
        <div class="grid grid-cols-3 gap-3 sm:gap-6 mb-6 items-end" data-podium>
            @foreach ($podium as $i)
                @php($b = $baris[$i])
                <div @class([
                    'rounded-3xl p-4 sm:p-6 text-center border',
                    'bg-gradient-to-br from-deep to-surface border-aqua/40 pb-8 sm:pb-10' => $i === 0,
                    'bg-surface border-line' => $i !== 0,
                ])>
                    <div @class([
                        'size-11 mx-auto rounded-full grid place-items-center font-display font-extrabold',
                        'bg-aqua text-abyss' => $i === 0,
                        'bg-white/8 text-white' => $i !== 0,
                    ])>{{ $b['peringkat'] }}</div>
                    <p @class(['text-sm sm:text-lg mt-3 break-words', 'font-bold' => $b['adalahSaya'], 'font-semibold' => ! $b['adalahSaya']])>
                        {{ $b['nama'] }}</p>
                    <p class="text-xs sm:text-sm text-mute">{{ $b['jumlahBerhasil'] }} tantangan berhasil</p>
                    <p class="text-lg sm:text-[28px] font-bold mt-2">{{ angka($b['poin'], 0) }} poin</p>
                </div>
            @endforeach
        </div>

        <x-card>
            <x-table :head="['Peringkat', 'Nama', 'Tantangan berhasil', 'Poin']" :align="['l', 'l', 'r', 'r']">
                @foreach ($baris as $b)
                    @include('leaderboard.partials.baris', ['b' => $b])
                @endforeach
                @if ($saya && ! $baris->contains('adalahSaya', true))
                    {{-- Saya di luar 10 besar: baris terpisah di bawah --}}
                    <tr>
                        <td colspan="4" class="text-center text-mute">…</td>
                    </tr>
                    @include('leaderboard.partials.baris', ['b' => $saya])
                @endif
            </x-table>

            @unless ($saya)
                {{-- A2 --}}
                <p class="text-sm text-mute mt-4">Kamu belum punya poin di periode ini.</p>
            @endunless
        </x-card>
    @endif
</x-layouts.app>
