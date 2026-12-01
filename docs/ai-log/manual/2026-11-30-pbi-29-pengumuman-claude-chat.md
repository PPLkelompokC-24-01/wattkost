# Log Prompt AI — PBI 29 Kelola Pengumuman (SCRUM-211)

- **Tanggal:** 30 November 2026
- **Tool:** Claude (claude.ai, chat + workspace)
- **Anggota:** Dhias (P3)
- **Proses:** implementasi service, halaman, feature test, dan skrip Selenium PBI 29

## Prompt (ringkasan)

1. Memberi konteks Sprint 2: pembagian PBI (Dhias: PBI 14 Laporan PDF + PBI 29 Pengumuman), deadline (merge 5 Des, Selenium 9 Des, akhir sprint 13 Des), dan cara kerja tim (subtask Jira digeser sendiri, `git switch develop` + `git pull` sebelum mulai, commit/push/merge diketik sendiri).
2. Meneruskan pesan Luthfan: Dashboard (PBI 10) sudah menyiapkan `routes/modules/dashboard.php` dan `@includeIf('pengumuman._daftar-aktif')`; route laporan ditambah di bawah blok Dashboard.
3. Meminta Claude mengerjakan kode PBI 29 mengikuti `docs/pbi/PBI-29-pengumuman.md`, `CLAUDE.md`, dan pola CRUD modal di `docs/KONVENSI.md`.

## Hasil dari AI

- `PengumumanService` (`aktif()` maks. 3 pengumuman yang tampil hari ini, `status()` aktif/terjadwal/berakhir) + `tests/Unit/PengumumanServiceTest.php` (contoh angka spesifikasi, batas tanggal mulai/sampai).
- `Admin/PengumumanController` (index, store, update, destroy), `StorePengumumanRequest` / `UpdatePengumumanRequest`, `routes/modules/pengumuman.php` (middleware `auth` + `role:admin`).
- View `admin/pengumuman/index` + `partials/form` (pola CRUD modal, badge status, paginasi 10) dan `pengumuman/_daftar-aktif` (kartu Pengumuman di Dashboard, tidak dirender kalau kosong).
- `tests/Feature/PengumumanTest.php`: tamu → login, penghuni → 403, lihat, tambah valid/tidak valid, ubah, hapus, kartu Dashboard.
- `tests/selenium/test_pbi_29_pengumuman.py`: tambah → tampil di Dashboard → ubah → tanggal tidak valid → hapus → penghuni 403.

## Yang dicek manusia

- Menjalankan `php artisan test`, mencoba halaman di browser, dan menjalankan skrip Selenium di laptop sendiri.
- Membaca ulang kode sebelum commit; commit, push, dan PR dilakukan sendiri.
