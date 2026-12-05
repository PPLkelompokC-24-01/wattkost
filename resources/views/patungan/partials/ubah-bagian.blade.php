{{--
    Isian modal Ubah Bagian (UC-19 A4). Nama input bagian[<patungan_bagian.id>]; total dicek PatunganService.
    old() memakai notasi titik (bagian.<id>), jadi nilainya diambil di sini lalu diteruskan ke x-input.
--}}
<p class="text-sm text-secondary">Total semua bagian harus {{ rupiah($pembelian->nominal) }}. Status lunas tidak berubah.</p>

@error('bagian')
    <x-alert tone="gagal">{{ $message }}</x-alert>
@enderror

@foreach ($patungan->patunganBagian as $bagian)
    <div class="flex flex-col gap-1">
        <x-input :label="$bagian->anggotaPatungan?->nama ?? 'Saya'" name="bagian[{{ $bagian->id }}]" type="number"
            min="0" step="1" suffix="Rp" required :value="old('bagian.'.$bagian->id, $bagian->nominal)" />
        @error('bagian.'.$bagian->id)
            <span class="text-xs text-coral">{{ $message }}</span>
        @enderror
    </div>
@endforeach

<x-textarea label="Catatan (opsional)" name="catatan" :value="$patungan->catatan" maxlength="255" />
