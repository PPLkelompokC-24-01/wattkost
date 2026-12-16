{{-- Isian form FAQ; dipakai modal tambah ($faq = null) & modal ubah ($faq = data yang diubah). --}}
<x-input label="Pertanyaan" name="pertanyaan" :value="$faq?->pertanyaan" placeholder="Contoh: Kapan token perlu dibeli?" />
<x-textarea label="Jawaban" name="jawaban" :value="$faq?->jawaban" placeholder="Tuliskan jawaban yang mudah dipahami penghuni..." />
<x-input label="Urutan" name="urutan" type="number" min="0" max="999" :value="$faq?->urutan" placeholder="0" />
<p class="text-xs text-mute -mt-2">Angka kecil tampil lebih dulu. Kosongkan untuk 0.</p>
