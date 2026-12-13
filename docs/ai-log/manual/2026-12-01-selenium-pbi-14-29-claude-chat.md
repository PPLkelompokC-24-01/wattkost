# Log Prompt AI — Selenium PBI 14 & 29 ikut aturan baru conftest (SCRUM-245, SCRUM-299)

- **Tanggal:** 1 Desember 2026
- **Tool:** Claude (claude.ai, chat + workspace)
- **Anggota:** Dhias (P3)
- **Proses:** perbaikan skrip Selenium

## Prompt (ringkasan)

1. Meminta Claude mengecek apakah PBI 14 sudah masuk `develop`.
2. Claude melihat PR #40 (Tika, SCRUM-216) yang mengganti `EC.staleness_of()` dengan `klik_lalu_tunggu_halaman_baru()` di `conftest.py` karena `staleness_of` kadang gagal acak di Chrome baru, lalu menyesuaikan skrip Selenium PBI 14 dan 29.

## Hasil dari AI

- `test_pbi_29_pengumuman.py`: simpan modal, tautan Ubah, dan hapus memakai `klik_lalu_tunggu_halaman_baru()`; hapus di tes 5 memasang penanda manual supaya teks dialog `confirm()` tetap dicek.
- `test_pbi_14_laporan_bulanan.py`: klik menu Laporan memakai `klik_lalu_tunggu_halaman_baru()`; pilih bulan (form terkirim otomatis saat pilihan berubah) memakai penanda manual + `halaman_baru_dimuat`.
- Isi skenario tes tidak berubah.

## Yang dicek manusia

- Menjalankan kedua skrip Selenium di laptop sendiri sebelum commit; commit, push, dan PR dilakukan sendiri.
