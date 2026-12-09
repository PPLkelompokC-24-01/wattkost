# Log Prompt AI — feat-SCRUM-204-pbi-16-simulasi — 09 Dec 2026

Tools: Claude Code

## 13:25 — reyshanaindraputri

```text
<pasted_content id="ace2">
Lengkapi tests/selenium/test_pbi_28_jadwal_alat.py supaya berisi 10 test berurutan sesuai skenario berikut (test lama tambah, ubah, tabrakan, hapus dipertahankan, urutan disesuaikan):
1. Tambah Kipas angin Senin 20:00–23:00 (sudah ada)
2. Ubah jadi 20:00–22:00, durasi 2 jam (sudah ada)
3. Tambah Senin 21:00–23:30 → pesan "Jadwal bertabrakan" (sudah ada)
4. BARU: tambah Senin 22:00–23:30 → tersimpan (bersambung), kartu Senin berisi 2 jadwal Kipas angin
5. BARU: kartu Ringkasan per Minggu, baris Kipas angin menampilkan 3,5 jam dan 0,16 kWh
6. BARU: tambah Selasa 23:00–21:00 → pesan "Jam selesai harus setelah jam mulai", tidak tersimpan
7. BARU: simpan form kosong → pesan error, modal tambah tetap terbuka
8. BARU: catat id jadwal penghuni1 dari tautan Ubah, keluar, login penghuni2 (sandi dari WATTKOST_SANDI_UJI), buka /jadwal-alat?ubah={id} → 404. Lalu login lagi sebagai penghuni1 untuk test berikutnya.
9. Hapus jadwal Senin 20:00–22:00 dengan konfirmasi → "Jadwal dihapus." (sudah ada)
10. BARU: keluar, buka /jadwal-alat tanpa login → diarahkan ke halaman login

Pembersihan di awal dan akhir harus menghapus SEMUA jadwal Kipas angin hari Senin dan Selasa lewat UI, supaya skrip bisa diulang. Ikuti pola dan fixture conftest.py yang ada; kalau butuh login penghuni2, buat helper di file ini saja, jangan ubah conftest.py (milik Tika). Tanpa package baru. Jangan ubah file lain. Setelah itu beri perintah commit. Jangan push.
</pasted_content id="ace2">
```

## 13:53 — reyshanaindraputri

```text
<pasted_content id="3591">
Lengkapi tests/selenium/test_pbi_16_simulasi_pemakaian.py jadi 10 test berurutan dengan nama persis seperti ini (2 test lama disesuaikan namanya):
01 test_01_hitung_simulasi: Kipas angin kurangi 2 → kartu Sebelum/Sesudah/Potensi Hemat tampil dengan kWh & Rp; potensi hemat = 0,09 × jumlah hari bulan yang dipakai (2,79 untuk 31 hari, 2,70 untuk 30 hari); alat & jam tetap terisi (test lama)
02 test_02_masuk_dari_estimasi_konsumsi: buka Estimasi Konsumsi, klik "Coba Simulasi Hemat" → halaman simulasi terbuka
03 test_03_masuk_dari_jadwal_alat: buka Jadwal Alat, klik "Coba Simulasi Hemat" → halaman simulasi terbuka
04 test_04_kurangi_25_jam_ditolak: pesan "Pengurangan jam harus antara 0 sampai 24 jam.", hasil tidak tampil (test lama)
05 test_05_kurangi_bukan_kelipatan_setengah_ditolak: isi 1.3 → pesan "harus kelipatan 0,5 jam"
06 test_06_alat_dipilih_jam_kosong_ditolak: pesan "Isi pengurangan jam per hari."
07 test_07_kurangi_nol_hemat_nol: Potensi Hemat 0,00 kWh dan Rp0
08 test_08_jam_sesudah_tidak_negatif: isi 24 → kartu Sesudah 0 jam/hari dan 0,00 kWh/bulan
09 test_09_penghuni_tanpa_alat_empty_state: keluar, login penghuni2 (sandi dari WATTKOST_SANDI_UJI), buka /simulasi-hemat → empty state "Belum ada alat" dengan tombol ke Alat Listrik
10 test_10_tamu_diarahkan_ke_login: keluar, buka /simulasi-hemat → halaman login

Pertahankan fixture bulan_berdata dan docstring migrate:fresh --seed. Ikuti pola conftest.py; kalau butuh login penghuni2 buat helper di file ini saja, jangan ubah conftest.py. Tanpa package baru, jangan ubah file lain. Sesuaikan teks pesan dengan yang benar-benar tampil di view kalau berbeda, dan beri tahu aku perbedaannya. Setelah itu beri perintah commit. Jangan push.
</pasted_content id="3591">
```

