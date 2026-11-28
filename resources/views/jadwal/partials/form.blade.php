{{-- Isian modal tambah & ubah jadwal. $jadwal = null (tambah) atau model (ubah). Jam dari DB "HH:MM:SS" → "HH:MM". --}}
<x-select label="Alat" name="alat_listrik_id" stacked>
    <option value="">Pilih alat</option>
    @foreach ($daftarAlat as $alat)
        <option value="{{ $alat->id }}" @selected((string) old('alat_listrik_id', $jadwal?->alat_listrik_id) === (string) $alat->id)>
            {{ $alat->nama_alat }}
        </option>
    @endforeach
</x-select>

<x-select label="Hari" name="hari" stacked>
    <option value="">Pilih hari</option>
    @foreach (\App\Services\JadwalAlatService::NAMA_HARI as $nomor => $namaHari)
        <option value="{{ $nomor }}" @selected((string) old('hari', $jadwal?->hari) === (string) $nomor)>{{ $namaHari }}</option>
    @endforeach
</x-select>

<div class="grid grid-cols-2 gap-4">
    <x-input label="Jam mulai" name="jam_mulai" type="time"
        :value="$jadwal ? substr($jadwal->jam_mulai, 0, 5) : null" />
    <x-input label="Jam selesai" name="jam_selesai" type="time"
        :value="$jadwal ? substr($jadwal->jam_selesai, 0, 5) : null" />
</div>
<p class="text-xs text-mute">Jadwal tidak boleh melewati tengah malam. Contoh 22:00–02:00 dipisah jadi dua jadwal.</p>
