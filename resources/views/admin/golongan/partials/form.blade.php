{{-- Isian form golongan tarif; dipakai modal tambah ($golongan = null) & modal ubah ($golongan = data yang diubah). --}}
<x-input label="Nama Golongan" name="nama" :value="$golongan?->nama" placeholder="Contoh: R-1/TR 1.300 VA" maxlength="40" />
<x-input label="Daya" name="daya_va" type="number" :value="$golongan?->daya_va" placeholder="1300" suffix="VA"
    min="1" max="200000" />
<x-input label="Tarif per kWh" name="tarif_per_kwh" type="number" step="0.01" :value="$golongan?->tarif_per_kwh"
    placeholder="1444.70" suffix="Rp/kWh" min="0.01" max="5000" />
<x-checkbox name="subsidi" label="Golongan bersubsidi" :checked="(bool) old('subsidi', $golongan?->subsidi)" />
@if ($golongan && $jumlahPemakai > 0)
    <x-alert tone="info">Mengubah tarif akan memperbarui tarif {{ $jumlahPemakai }} penghuni yang memakai golongan ini.</x-alert>
@endif
