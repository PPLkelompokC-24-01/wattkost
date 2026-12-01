{{-- Isian form pengumuman; dipakai modal tambah ($pengumuman = null) & modal ubah ($pengumuman = data yang diubah). --}}
<x-input label="Judul" name="judul" :value="$pengumuman?->judul" placeholder="Contoh: Pemadaman listrik Sabtu pagi" />
<x-textarea label="Isi Pengumuman" name="isi" :value="$pengumuman?->isi" placeholder="Tuliskan isi pengumuman..." />
<div class="grid gap-4 sm:grid-cols-2">
    {{-- Tambah: tampil mulai bawaannya hari ini --}}
    <x-input label="Tampil Mulai" name="tampil_mulai" type="date"
        :value="$pengumuman?->tampil_mulai?->toDateString() ?? today()->toDateString()" />
    <x-input label="Tampil Sampai" name="tampil_sampai" type="date" :value="$pengumuman?->tampil_sampai?->toDateString()" />
</div>
<p class="text-xs text-mute -mt-2">Kosongkan "Tampil Sampai" kalau pengumuman tampil terus.</p>
