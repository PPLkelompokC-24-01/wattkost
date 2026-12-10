{{--
    PBI 12 — Rekomendasi Hemat. Tata letak mengikuti fungsi Rekomendasi() di docs/desain/figma-make/pages.txt.
    Angka dari RekomendasiService; view hanya memformat.
--}}
@php
    $urlTab = [
        'semua' => route('rekomendasi.index'),
        'belum' => route('rekomendasi.index', ['tab' => 'belum']),
        'sudah' => route('rekomendasi.index', ['tab' => 'sudah']),
    ];
    // x-tabs menyorot tautan yang sama dengan URL halaman, jadi ?tab=semua atau ?tab=ngawur tetap menyorot "Semua"
    $urlTab[$tab] = url()->full();

    $kosong = [
        'semua' => ['judul' => 'Belum ada rekomendasi', 'pesan' => 'Rekomendasi muncul setelah admin menambahkan tips hemat.'],
        'belum' => ['judul' => 'Semua rekomendasi sudah dilakukan', 'pesan' => 'Tidak ada lagi rekomendasi yang perlu dilakukan bulan ini.'],
        'sudah' => ['judul' => 'Belum ada yang ditandai', 'pesan' => 'Rekomendasi bulan ini yang kamu tandai sudah dilakukan akan tampil di sini.'],
    ][$tab];
@endphp

<x-layouts.app title="Rekomendasi Hemat">
    <x-page-header>
        {{-- Layar HP: padding tab diperkecil supaya tiga tab muat di 375px; kalau masih kurang, tab digeser --}}
        <div class="max-w-full overflow-x-auto">
            <x-tabs class="whitespace-nowrap max-sm:[&>a]:px-3" :items="[
                'Semua' => $urlTab['semua'],
                'Belum Dilakukan' => $urlTab['belum'],
                'Sudah Dilakukan' => $urlTab['sudah'],
            ]" />
        </div>
        <x-button variant="secondary" :href="route('simulasi.index')">Coba Simulasi</x-button>
    </x-page-header>

    @if ($errors->any())
        <x-alert tone="gagal" class="mb-6">{{ $errors->first() }}</x-alert>
    @endif

    @unless ($adaAlatBoros)
        {{-- A1 --}}
        <x-card title="Belum ada data pemakaian bulan ini" class="mb-6">
            <p class="text-sm text-secondary mb-4">
                Catat pemakaian alat listrikmu supaya rekomendasi sesuai alat paling boros dan potensi hematnya bisa dihitung.
            </p>
            <x-button :href="route('pemakaian.index')">Catat Pemakaian</x-button>
        </x-card>
    @endunless

    @if ($daftar->isEmpty())
        <x-card>
            <x-empty-state :judul="$kosong['judul']" :pesan="$kosong['pesan']" icon="leaf"
                :href="$tab === 'semua' ? null : route('rekomendasi.index')" aksi="Lihat Semua Rekomendasi" />
        </x-card>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach ($daftar as $rekomendasi)
                <x-card class="flex flex-col min-w-0" data-rekomendasi="{{ $rekomendasi->tipsId }}-{{ $rekomendasi->alatId }}">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <x-badge class="max-w-full"><span class="truncate">{{ $rekomendasi->namaAlat ?? 'Umum' }}</span></x-badge>
                        @if ($rekomendasi->sudahDilakukan)
                            <x-badge>✓ Sudah dilakukan</x-badge>
                        @endif
                    </div>
                    <h2 class="text-lg font-semibold wrap-break-word">{{ $rekomendasi->judul }}</h2>
                    <p class="text-sm text-mute mt-1 wrap-break-word">{{ $rekomendasi->isi }}</p>

                    {{-- Tips umum tanpa alat (A1): tanpa angka & tanpa tombol tandai --}}
                    @if ($rekomendasi->alatId !== null)
                        <div class="mt-auto">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 my-4 p-4 rounded-lg bg-wash">
                                <div>
                                    <p class="text-xs text-mute">Potensi hemat</p>
                                    <p class="font-bold">{{ kwh($rekomendasi->kwhHematPerBulan) }}/bulan</p>
                                </div>
                                <div>
                                    <p class="text-xs text-mute">Potensi hemat</p>
                                    {{-- A2: tarif belum diisi → "—" --}}
                                    <p class="font-bold">{{ $rekomendasi->rupiahHematPerBulan === null ? '—' : rupiah($rekomendasi->rupiahHematPerBulan).'/bulan' }}</p>
                                </div>
                                {{-- Rata-rata < 1 jam: potensi dihitung dari seluruh jam pakainya --}}
                                <p class="text-xs text-mute sm:col-span-2">
                                    {{ $rekomendasi->jamDikurangi < 1 ? 'jika tidak dipakai' : 'jika pemakaian dikurangi 1 jam per hari' }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('rekomendasi.tandai') }}">
                                @csrf
                                <input type="hidden" name="tips_hemat_id" value="{{ $rekomendasi->tipsId }}">
                                <input type="hidden" name="alat_listrik_id" value="{{ $rekomendasi->alatId }}">
                                <input type="hidden" name="tab" value="{{ $tab }}">
                                <x-button type="submit" :variant="$rekomendasi->sudahDilakukan ? 'secondary' : 'primary'">
                                    {{ $rekomendasi->sudahDilakukan ? 'Batalkan Tanda' : 'Tandai Sudah Dilakukan' }}
                                </x-button>
                            </form>
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.app>
