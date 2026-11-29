{{-- PBI 31 Kelola notifikasi. Gaya tabel mengikuti "Pengingat Terakhir" (mockup Pengingat). --}}
<x-layouts.app title="Notifikasi">
    <x-page-header sub="Pengingat dan peringatan dari WattKost">
        @if ($jumlahBelumDibaca > 0)
            <form method="POST" action="{{ route('notifikasi.baca-semua') }}">
                @csrf
                @method('PATCH')
                <x-button type="submit" variant="secondary">Tandai semua dibaca</x-button>
            </form>
        @endif
        @if ($jumlahSudahDibaca > 0)
            <form method="POST" action="{{ route('notifikasi.bersihkan') }}"
                onsubmit="return confirm(@js('Yakin hapus semua notifikasi yang sudah dibaca?'))">
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="danger">Hapus yang sudah dibaca</x-button>
            </form>
        @endif
    </x-page-header>

    <x-card>
        @if ($daftarNotifikasi->isEmpty())
            {{-- UC-31 A1 --}}
            <x-empty-state judul="Belum ada notifikasi"
                pesan="Pengingat token dan peringatan lonjakan pemakaian akan muncul di sini." icon="bell" />
        @else
            <x-table :head="['Tanggal', 'Judul', 'Pesan', 'Status', 'Aksi']" :align="['l', 'l', 'l', 'l', 'l']">
                @foreach ($daftarNotifikasi as $notifikasi)
                    <tr data-notifikasi="{{ $notifikasi->id }}" @if ($notifikasi->unread()) data-sorot @endif>
                        <td class="whitespace-nowrap">{{ $notifikasi->created_at->translatedFormat('d M Y H:i') }}</td>
                        <td @class(['font-bold' => $notifikasi->unread()])>{{ $notifikasi->data['judul'] ?? '-' }}</td>
                        <td class="text-secondary">{{ $notifikasi->data['pesan'] ?? '' }}</td>
                        <td>
                            @if ($notifikasi->unread())
                                <x-badge tone="good">Baru</x-badge>
                            @else
                                <x-badge tone="neutral">Dibaca</x-badge>
                            @endif
                        </td>
                        <td>
                            <div class="flex gap-2">
                                <form method="POST" action="{{ route('notifikasi.baca', $notifikasi->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-button small variant="secondary" type="submit">Buka</x-button>
                                </form>
                                <form method="POST" action="{{ route('notifikasi.destroy', $notifikasi->id) }}"
                                    onsubmit="return confirm(@js('Yakin hapus notifikasi ini?'))">
                                    @csrf
                                    @method('DELETE')
                                    <x-button small variant="danger" type="submit">Hapus</x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            @if ($daftarNotifikasi->hasPages())
                <nav class="flex items-center justify-between gap-3 mt-4 text-sm text-secondary" aria-label="Halaman">
                    <span>Halaman {{ $daftarNotifikasi->currentPage() }} dari {{ $daftarNotifikasi->lastPage() }}</span>
                    <div class="flex gap-2">
                        @if (! $daftarNotifikasi->onFirstPage())
                            <x-button small variant="secondary" :href="$daftarNotifikasi->previousPageUrl()">← Sebelumnya</x-button>
                        @endif
                        @if ($daftarNotifikasi->hasMorePages())
                            <x-button small variant="secondary" :href="$daftarNotifikasi->nextPageUrl()">Berikutnya →</x-button>
                        @endif
                    </div>
                </nav>
            @endif
        @endif
    </x-card>
</x-layouts.app>
