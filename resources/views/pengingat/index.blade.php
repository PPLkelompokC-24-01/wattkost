{{-- PBI 09 — Pengingat Token (fungsi Pengingat di docs/desain/figma-make/pages.txt). --}}
<x-layouts.app title="Pengingat Token">
    <x-page-header sub="Atur kapan WattKost mengingatkanmu sebelum token listrik habis." />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-card title="Pengaturan Pengingat">
            <form method="POST" action="{{ route('pengingat.update') }}">
                @csrf
                @method('PUT')

                <div class="flex items-center justify-between py-2">
                    <span class="text-sm font-medium">Aktifkan Pengingat</span>
                    {{-- Hidden "0": checkbox yang tidak dicentang tidak mengirim apa pun --}}
                    <input type="hidden" name="pengingat_aktif" value="0">
                    <x-toggle name="pengingat_aktif" :checked="$pengaturan->pengingat_aktif" label="Aktifkan Pengingat" />
                </div>

                <div class="my-4">
                    <x-input label="Batas hari sebelum habis" name="pengingat_batas_hari" type="number" min="1" max="14"
                        suffix="hari" :value="$pengaturan->pengingat_batas_hari" />
                </div>

                <span class="text-sm font-medium">Kanal</span>
                <div class="flex flex-col gap-2 mt-2">
                    {{-- Notifikasi aplikasi selalu aktif; disabled → tidak ikut terkirim --}}
                    <x-checkbox name="kanal_aplikasi" label="Notifikasi aplikasi" checked disabled />
                    <input type="hidden" name="pengingat_email" value="0">
                    <x-checkbox name="pengingat_email" label="Email"
                        :checked="(bool) old('pengingat_email', $pengaturan->pengingat_email)" />
                </div>

                <div class="flex justify-end mt-4">
                    <x-button type="submit">Simpan</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Pengingat Terakhir">
            @if ($riwayat->isEmpty())
                <x-empty-state judul="Belum ada pengingat"
                    pesan="Pengingat muncul saat token diperkirakan habis dalam {{ $pengaturan->pengingat_batas_hari }} hari atau kurang."
                    icon="bell" />
            @else
                <x-table :head="['Tanggal', 'Isi Pengingat', 'Status']" :align="['l', 'l', 'l']">
                    @foreach ($riwayat as $notifikasi)
                        <tr>
                            <td class="whitespace-nowrap">{{ $notifikasi->created_at->translatedFormat('d M Y') }}</td>
                            <td>{{ $notifikasi->data['pesan'] ?? '' }}</td>
                            <td>
                                @if ($notifikasi->read_at === null)
                                    <x-badge>Baru</x-badge>
                                @else
                                    <x-badge tone="neutral">Dibaca</x-badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </x-card>
    </div>
</x-layouts.app>
