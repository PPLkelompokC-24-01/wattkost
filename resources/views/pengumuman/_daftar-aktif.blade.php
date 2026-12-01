{{--
    PBI 29 — kartu "Pengumuman" berisi maks. 3 pengumuman yang sedang tampil.
    Di-@includeIf dari Dashboard (PBI 10), jadi datanya diambil sendiri lewat PengumumanService.
    Tidak ada pengumuman aktif → tidak dirender sama sekali (UC-29 A2).
--}}
@inject('pengumuman', \App\Services\PengumumanService::class)

@php
    $daftarPengumumanAktif = $pengumuman->aktif();
@endphp

@if ($daftarPengumumanAktif->isNotEmpty())
    <x-card title="Pengumuman" class="mb-6" data-pengumuman-aktif>
        <x-slot:action>
            <span class="size-9 rounded-xl grid place-items-center bg-aqua-soft text-aqua">
                <x-icon name="megaphone" class="size-4" />
            </span>
        </x-slot:action>
        <ul class="flex flex-col divide-y divide-line">
            @foreach ($daftarPengumumanAktif as $item)
                <li class="py-3 first:pt-0 last:pb-0" data-item-pengumuman>
                    <p class="font-semibold">{{ $item->judul }}</p>
                    <p class="text-sm text-secondary mt-1 whitespace-pre-line">{{ $item->isi }}</p>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
