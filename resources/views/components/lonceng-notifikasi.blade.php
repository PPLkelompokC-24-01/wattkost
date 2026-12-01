{{--
    Lonceng notifikasi di header (kerangka PR C2, isi oleh Luthfan – PBI 31).
    Hanya dirender kalau route notifikasi.index sudah ada. Badge = jumlah notifikasi belum dibaca
    (NotifikasiService::jumlahBelumDibaca): sembunyi kalau 0, "9+" kalau lebih dari 9.
    Klik → halaman Notifikasi (tanpa dropdown, sesuai spesifikasi).
--}}
@if (Route::has('notifikasi.index'))
    @php
        $user = auth()->user();
        // User belum tersimpan (mis. factory()->make() di test layout) pasti belum punya notifikasi → tanpa query.
        $belumDibaca = $user?->exists ? app(\App\Services\NotifikasiService::class)->jumlahBelumDibaca($user) : 0;
    @endphp
    <a href="{{ route('notifikasi.index') }}" aria-label="Notifikasi" data-lonceng-notifikasi
        class="relative size-10 shrink-0 rounded-full bg-glass border border-line grid place-items-center text-white hover:border-aqua">
        <x-icon name="bell" />
        @if ($belumDibaca > 0)
            <span data-badge-notifikasi
                class="absolute -top-1 -right-1 min-w-5 h-5 px-1 rounded-full bg-coral text-white text-[10px] font-bold leading-5 text-center">
                {{ $belumDibaca > 9 ? '9+' : $belumDibaca }}
            </span>
        @endif
    </a>
@endif
