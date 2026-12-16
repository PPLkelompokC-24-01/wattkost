<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

/**
 * PBI 30: 6 FAQ awal untuk halaman Bantuan (kerangka PR M2 Puti, isi Tata).
 * Teks mengikuti nama menu & tombol yang ada di aplikasi. updateOrCreate berdasarkan pertanyaan,
 * jadi jangan ubah teks pertanyaan yang sudah ada (seed ulang akan membuat baris ganda).
 */
class FaqSeeder extends Seeder
{
    /** [urutan, pertanyaan, jawaban] */
    private const FAQ = [
        [
            1,
            'Bagaimana cara mencatat pemakaian alat setiap hari?',
            'Pastikan alatmu sudah ditambahkan di menu Alat Listrik. Lalu buka menu Pemakaian Harian, pilih tanggal, isi berapa jam setiap alat dipakai hari itu (0–24 jam), dan tekan Simpan. Kalau tanggal yang sama diisi lagi, catatan lama akan diperbarui, bukan dobel.',
        ],
        [
            2,
            'Bagaimana cara membaca sisa kWh di meteran token?',
            'Lihat angka kWh di layar meteran prabayar di kamarmu. Kalau layar sedang menampilkan hal lain, tekan tombol sesuai petunjuk di badan meteran (kodenya berbeda untuk tiap merek). Catat angka itu lewat kartu Sisa kWh di Beranda atau tombol "Input sisa kWh" di halaman Prediksi, lalu tekan "+ Catat Sisa kWh".',
        ],
        [
            3,
            'Apa arti prediksi token habis?',
            'Prediksi adalah perkiraan tanggal token habis, dihitung dari sisa kWh terakhir yang kamu catat dibagi rata-rata pemakaian per hari. Buka dari menu Token Listrik, tombol "Prediksi Habis". Ini hanya perkiraan: makin rutin kamu mencatat sisa kWh dan pemakaian alat, makin akurat hasilnya.',
        ],
        [
            4,
            'Bagaimana cara mengisi tarif listrik?',
            'Buka menu Profil Kost. Pilih golongan tarif PLN sesuai meteranmu, maka daya (VA) dan tarif per kWh terisi otomatis. Angkanya tetap bisa kamu ubah kalau tarif PLN berubah, lalu tekan Simpan. Tarif ini dipakai untuk menghitung estimasi biaya listrikmu.',
        ],
        [
            5,
            'Bagaimana cara ikut tantangan hemat?',
            'Buka menu Tantangan, pilih tantangan di tab Tersedia, lalu tekan Ikuti. Progresmu bisa dilihat di tab Diikuti. Setelah durasi tantangan berakhir, hasilnya dinilai otomatis dan poin yang kamu dapat masuk ke Total Poin Saya.',
        ],
        [
            6,
            'Bagaimana cara patungan token dengan teman?',
            'Patungan dipakai kalau satu meteran dipakai bersama. Catat dulu pembelian tokennya di menu Token Listrik, lalu tekan tombol Patungan. Kalau belum punya daftar teman, tekan Teman Patungan, lalu "+ Tambah Teman" dan isi Nama serta Kamar (opsional). Teman tidak perlu punya akun. Kembali ke halaman Patungan Token, pilih pembelian token, tekan Tampilkan, centang teman yang ikut (dan "Saya ikut menanggung" kalau kamu ikut membayar), lalu tekan Buat Patungan. Biaya dibagi rata, dan pembagiannya bisa diubah lewat Ubah Bagian. Tekan Tandai Lunas di baris teman yang sudah membayar supaya kamu tahu siapa yang belum lunas.',
        ],
    ];

    public function run(): void
    {
        foreach (self::FAQ as [$urutan, $pertanyaan, $jawaban]) {
            Faq::updateOrCreate(
                ['pertanyaan' => $pertanyaan],
                ['jawaban' => $jawaban, 'urutan' => $urutan],
            );
        }
    }
}
