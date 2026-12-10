<x-layouts.app title="Bantuan">
    <x-page-header sub="Jawaban untuk pertanyaan yang sering diajukan">
        @unless ($daftarFaq->isEmpty())
            <x-search placeholder="Cari pertanyaan..." />
        @endunless
    </x-page-header>

    @if ($daftarFaq->isEmpty())
        {{-- A2: belum ada FAQ sama sekali --}}
        <x-card>
            <x-empty-state judul="Belum ada FAQ" pesan="Admin belum menambahkan pertanyaan. Coba lagi nanti." icon="help" />
        </x-card>
    @else
        @if ($tidakDitemukan)
            {{-- A1: kata kunci tidak ditemukan → pesan + semua FAQ di bawahnya --}}
            <x-alert tone="info" class="mb-4">
                Tidak ada jawaban untuk kata kunci itu. Berikut semua pertanyaan yang tersedia.
            </x-alert>
        @endif

        {{-- Satu kolom (bukan grid kartu Rekomendasi) supaya kartu yang dibuka tidak membuat baris tidak rata --}}
        <div class="flex flex-col gap-4">
            @foreach ($daftarFaq as $faq)
                <x-card class="p-0!">
                    <details class="group">
                        <summary class="flex items-start justify-between gap-4 cursor-pointer list-none p-5 sm:p-6 [&::-webkit-details-marker]:hidden">
                            <h2 class="text-base sm:text-lg font-semibold">{{ $faq->pertanyaan }}</h2>
                            <span class="mt-1 shrink-0 text-mute transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                        </summary>
                        <p class="px-5 pb-5 sm:px-6 sm:pb-6 -mt-2 text-sm text-mute whitespace-pre-line">{{ $faq->jawaban }}</p>
                    </details>
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.app>
