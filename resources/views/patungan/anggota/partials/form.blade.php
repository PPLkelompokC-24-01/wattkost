{{-- Isian modal tambah & ubah teman patungan. $anggota = null (tambah) atau model (ubah). --}}
<x-input label="Nama" name="nama" :value="$anggota?->nama" placeholder="Alya" maxlength="100" required />
<x-input label="Kamar (opsional)" name="kamar" :value="$anggota?->kamar" placeholder="A02" maxlength="20" />
