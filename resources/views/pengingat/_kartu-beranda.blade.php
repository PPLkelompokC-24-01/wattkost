{{--
    PBI 09 — kartu peringatan token di Beranda (di-@includeIf dari beranda.blade.php, hook PR C2).
    Tidak memakai variabel dari BerandaController; datanya dari PengingatTokenService::kartuBeranda().
    null (pengingat nonaktif, belum ada sisa kWh, atau token aman) → tidak tampil sama sekali.
--}}
@inject('pengingatToken', \App\Services\PengingatTokenService::class)
@php($kartuPengingat = $pengingatToken->kartuBeranda(auth()->user()))

@if ($kartuPengingat)
    <x-alert :tone="$kartuPengingat['habis'] ? 'gagal' : 'info'"
        class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between" data-kartu-pengingat>
        <span><strong>{{ $kartuPengingat['judul'] }}.</strong> {{ $kartuPengingat['pesan'] }}</span>
        <span class="flex flex-wrap gap-4 whitespace-nowrap">
            <a href="{{ route('analisis.prediksi') }}" class="underline underline-offset-4 hover:text-white">Lihat prediksi →</a>
            <a href="{{ route('pengingat.index') }}" class="underline underline-offset-4 hover:text-white">Atur pengingat</a>
        </span>
    </x-alert>
@endif
