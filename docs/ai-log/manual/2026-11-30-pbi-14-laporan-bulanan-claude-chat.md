# Log Prompt AI — PBI 14 Laporan Bulanan PDF (SCRUM-202)

- **Tanggal:** 30 November 2026
- **Tool:** Claude (claude.ai, chat + workspace)
- **Anggota:** Dhias (P3)
- **Proses:** implementasi service, halaman, unduh PDF, feature test, dan skrip Selenium PBI 14

## Prompt (ringkasan)

1. Memberi konteks Sprint 2: pembagian PBI (Dhias: PBI 14 Laporan PDF + PBI 29 Pengumuman), deadline (merge 5 Des, Selenium 9 Des, akhir sprint 13 Des), dan cara kerja tim (subtask Jira digeser sendiri, `git switch develop` + `git pull` sebelum mulai, commit/push/merge diketik sendiri).
2. Meneruskan pesan Luthfan: route Dashboard (PBI 10) ada di `routes/modules/dashboard.php`; route `laporan.*` ditambah di bawah komentar "Laporan (PBI 14, Dhias)", dan kalau PR Dashboard merge duluan, cabang PBI 14 dibuat dari `develop` terbaru supaya tidak konflik.
3. Meminta Claude mengerjakan kode PBI 14 mengikuti `docs/pbi/PBI-14-laporan-bulanan.md`, `CLAUDE.md`, dan fungsi `Laporan()` di `docs/desain/figma-make/pages.txt`.

## Hasil dari AI

- `app/Data/HasilLaporan.php` + `LaporanService::bulanan()` yang hanya memanggil service Sprint 1 (`PerbandinganService`, `EstimasiBiayaService`, `PeringkatAlatService`, `JejakKarbonService`, `TokenService::rekap`), tanpa rumus baru. Tambahan field `perAlat` untuk data grafik.
- `LaporanController` (`index` pratinjau, `unduh` PDF DomPDF sinkron; bulan tanpa data → kembali dengan pesan) + blok route `laporan.*` di `routes/modules/dashboard.php`.
- View `laporan/index` (x-pilih-bulan, ringkasan, 3 alat terboros, grafik, tombol Unduh PDF nonaktif kalau tidak ada data) dan `laporan/pdf` (HTML + CSS sederhana untuk DomPDF).
- `tests/Unit/LaporanServiceTest.php` (contoh angka spesifikasi: 18,29 kWh, −3,7%, 15,91 kg CO₂, Rp26.423) dan `tests/Feature/LaporanTest.php` (tamu → login, pratinjau, unduh PDF, bulan tanpa data, tanpa tarif, data user lain tidak ikut).
- `tests/selenium/test_pbi_14_laporan_bulanan.py`: ringkasan bulan berjalan, unduh PDF, bulan tanpa data, URL unduh ditolak, tamu → login.

## Yang dicek manusia

- Menjalankan `php artisan test`, membuka halaman & PDF di browser, dan menjalankan skrip Selenium di laptop sendiri.
- Membaca ulang kode sebelum commit; commit, push, dan PR dilakukan sendiri.
