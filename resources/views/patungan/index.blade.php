{{--
    PBI 19 Patungan token. Pilih pembelian (?pembelian={id}) → buat patungan, atau lihat/ubah/hapus patungan yang ada.
    Semua angka (bagian, terkumpul, sisa, persen) dari PatunganService; view hanya memformat.
--}}
<x-layouts.app title="Patungan Token">
    <x-page-header sub="Bagi biaya satu pembelian token dengan teman yang memakai meteran yang sama">
        <x-button variant="secondary" :href="route('token.index')">← Token Listrik</x-button>
        <x-button variant="secondary" :href="route('patungan.anggota.index')">Teman Patungan</x-button>
    </x-page-header>

    @if (! $pembelian)
        {{-- UC-19 A1: belum ada pembelian token --}}
        <x-card>
            <x-empty-state judul="Belum ada pembelian token" pesan="Catat pembelian token dulu, lalu bagi biayanya di sini."
                :href="route('token.index')" aksi="Buka Token Listrik" icon="receipt" />
        </x-card>
    @else
        <form method="GET" action="{{ route('patungan.index') }}" class="flex flex-wrap items-end gap-3 mb-6" id="pilih-pembelian">
            <x-select label="Pembelian token" name="pembelian" stacked>
                @foreach ($daftarPembelian as $p)
                    <option value="{{ $p->id }}" @selected($p->id === $pembelian->id)>
                        {{ $p->tanggal_beli->translatedFormat('d M Y') }} — {{ rupiah($p->nominal) }}
                    </option>
                @endforeach
            </x-select>
            <x-button type="submit" variant="secondary">Tampilkan</x-button>
        </form>

        @if ($patungan)
            {{-- UC-19 A3: pembelian ini sudah punya patungan → tampilkan, tidak bisa buat yang kedua --}}
            <div class="grid gap-6 sm:grid-cols-2 mb-6">
                <x-card id="ringkasan-patungan">
                    <p class="text-sm font-medium text-mute">Terkumpul</p>
                    <p class="text-[28px] font-bold my-2">
                        {{ rupiah($ringkasan['terkumpul']) }} / {{ rupiah($pembelian->nominal) }}
                    </p>
                    <x-progress :value="$ringkasan['terkumpul']" :max="$pembelian->nominal" />
                    <p class="text-xs text-mute mt-3">{{ angka($ringkasan['persen'], 1) }} % terkumpul</p>
                </x-card>
                <x-stat-card label="Sisa" :value="rupiah($ringkasan['sisa'])" icon="receipt" id="sisa-patungan" />
            </div>

            <x-card title="Daftar Penghuni" id="daftar-bagian">
                <x-slot:action>
                    <div class="flex gap-2">
                        <x-button small variant="secondary" data-buka-modal="modal-ubah">Ubah Bagian</x-button>
                        <form method="POST" action="{{ route('patungan.destroy', $patungan) }}"
                            onsubmit="return confirm(@js('Yakin hapus patungan pembelian '.$pembelian->tanggal_beli->translatedFormat('d M Y').'? Status lunas semua orang ikut terhapus.'))">
                            @csrf
                            @method('DELETE')
                            <x-button small variant="danger" type="submit">Hapus Patungan</x-button>
                        </form>
                    </div>
                </x-slot:action>

                <x-table :head="['Nama', 'Kamar', 'Bagian (Rp)', 'Status', 'Aksi']" :align="['l', 'l', 'r', 'l', 'l']">
                    @foreach ($patungan->patunganBagian as $bagian)
                        @php($anggota = $bagian->anggotaPatungan)
                        <tr>
                            <td class="font-medium">
                                {{ $anggota?->nama ?? 'Saya' }}
                                @if ($anggota?->trashed())
                                    <span class="text-xs text-mute">(sudah dihapus)</span>
                                @endif
                            </td>
                            <td>{{ $anggota?->kamar ?? '–' }}</td>
                            <td class="text-right">{{ rupiah($bagian->nominal) }}</td>
                            <td>
                                <x-badge :tone="$bagian->lunas_pada ? 'good' : 'warning'">{{ $bagian->lunas_pada ? 'Lunas' : 'Belum' }}</x-badge>
                            </td>
                            <td>
                                @if ($anggota)
                                    <form method="POST" action="{{ route('patungan.lunas', $bagian) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-button small type="submit" :variant="$bagian->lunas_pada ? 'secondary' : 'primary'">
                                            {{ $bagian->lunas_pada ? 'Batalkan' : 'Tandai Lunas' }}
                                        </x-button>
                                    </form>
                                @else
                                    {{-- Bagian Saya selalu lunas, tanpa tombol --}}
                                    <span class="text-xs text-mute">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>

                @if ($patungan->catatan)
                    <p class="text-sm text-secondary mt-4">Catatan: {{ $patungan->catatan }}</p>
                @endif
            </x-card>

            <x-form-modal id="modal-ubah" title="Ubah Bagian" form="ubah" method="PUT"
                :action="route('patungan.update', $patungan)">
                @include('patungan.partials.ubah-bagian')
            </x-form-modal>
        @elseif ($daftarAnggota->isEmpty())
            {{-- UC-19 A2: belum ada teman patungan --}}
            <x-card>
                <x-empty-state judul="Belum ada teman patungan" pesan="Tambahkan teman patungan dulu supaya bisa membagi biaya token."
                    :href="route('patungan.anggota.index')" aksi="Buka Teman Patungan" icon="users" />
            </x-card>
        @else
            <x-card title="Buat Patungan" id="buat-patungan">
                <form method="POST" action="{{ route('patungan.store') }}" class="flex flex-col gap-5" id="form-buat-patungan">
                    @csrf
                    <input type="hidden" name="_form" value="buat">
                    <input type="hidden" name="pembelian_token_id" value="{{ $pembelian->id }}">

                    <p class="text-sm text-secondary">
                        Nominal {{ rupiah($pembelian->nominal) }} dibagi rata ke semua orang yang ikut.
                    </p>

                    <fieldset class="flex flex-col gap-3">
                        <legend class="text-sm font-semibold mb-3">Teman yang ikut</legend>
                        @foreach ($daftarAnggota as $anggota)
                            <x-checkbox name="anggota[]" :value="$anggota->id"
                                :label="$anggota->nama.($anggota->kamar ? ' ('.$anggota->kamar.')' : '')"
                                :checked="in_array((string) $anggota->id, array_map('strval', (array) old('anggota', [])), true)" />
                        @endforeach
                        @foreach (['anggota', 'anggota.*', 'pembelian_token_id'] as $kolom)
                            @error($kolom)
                                <span class="text-xs text-coral">{{ $message }}</span>
                            @enderror
                        @endforeach
                    </fieldset>

                    <x-checkbox name="saya_ikut" label="Saya ikut menanggung"
                        :checked="old('_form') === 'buat' ? (bool) old('saya_ikut') : true" />

                    <x-textarea label="Catatan (opsional)" name="catatan" placeholder="Contoh: token bulan Desember" maxlength="255" />

                    <div>
                        <x-button type="submit">Buat Patungan</x-button>
                    </div>
                </form>
            </x-card>
        @endif
    @endif
</x-layouts.app>
