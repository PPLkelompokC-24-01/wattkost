{{--
    PBI 22 — kartu peringatan lonjakan di Beranda (di-@includeIf dari beranda.blade.php, hook PR C2).
    Tidak memakai variabel dari BerandaController; datanya dari DeteksiLonjakanService::kartuBeranda().
    Hanya peringatan terbaru yang belum ditandai sudah dicek; null → tidak tampil sama sekali.
--}}
@inject('deteksiLonjakan', \App\Services\DeteksiLonjakanService::class)
@php($kartuLonjakan = $deteksiLonjakan->kartuBeranda(auth()->user()))

@if ($kartuLonjakan)
    <x-alert :tone="$kartuLonjakan->tingkat === \App\Models\PeringatanLonjakan::TINGKAT_TINGGI ? 'gagal' : 'info'"
        class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between" data-kartu-lonjakan>
        <span>
            <strong>Pemakaian listrik melonjak.</strong>
            {{ $kartuLonjakan->tanggal->translatedFormat('d M Y') }}: {{ kwh((float) $kartuLonjakan->kwh_tanggal) }},
            {{ angka((float) $kartuLonjakan->rasio, 1) }}× rata-rata biasanya.
            @if ($kartuLonjakan->alatListrik)
                Alat dengan kenaikan terbesar: {{ $kartuLonjakan->alatListrik->nama_alat }}.
            @endif
        </span>
        <a href="{{ route('lonjakan.index') }}" class="underline underline-offset-4 hover:text-white whitespace-nowrap">Lihat peringatan →</a>
    </x-alert>
@endif
