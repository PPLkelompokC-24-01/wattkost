# Log Prompt AI — feat-SCRUM-203-pbi-12-rekomendasi-hemat — 08 Dec 2026

Tools: Claude Code

> Ditulis manual, bukan oleh hook `catat-prompt.php`: sesi Claude Code dibuka dari folder induk (`htdocs/PPL`), bukan dari `wattkost/`, sehingga hook dan slash command proyek tidak jalan. Isi prompt disalin apa adanya. Langkah `/mulai-pbi` dijalankan Claude dengan membaca `.claude/commands/mulai-pbi.md`.

## 07:05 — deswitafitriyani

```text
/mulai-pbi 12
```

## 07:08 — deswitafitriyani

```text
Tambahan untuk rencana ini:
- Aku Tata (P1), pemegang PBI 12, Jira SCRUM-203. Ikuti
  docs/pbi/PBI-12-rekomendasi-hemat.md dan docs/SPRINT-2-PLAN.md.
- Hanya ubah file milikku: RekomendasiController, Requests Rekomendasi/*,
  RekomendasiService, app/Data/Rekomendasi.php, routes/modules/rekomendasi.php,
  views rekomendasi/*, test terkait. Migration rekomendasi_ditandai, model,
  config/menu.php sudah ada: jangan diubah. Kalau perlu, berhenti dan tanya aku.
- WAJIB memakai PeringkatAlatService (PBI 04) dan KonsumsiService::hitungKwh;
  jangan menulis ulang rumusnya. Tarif dari profil kost user (TarifService /
  profilKost), cek di develop mana yang dipakai PBI lain.
- Tampilan ikuti fungsi Rekomendasi() di docs/desain/figma-make/pages.txt,
  pakai komponen yang ada (x-tabs, x-badge, x-card). Termasuk tombol
  "Coba Simulasi" di page header (SPRINT-2-PLAN baris 91), kalau route
  simulasi sudah ada.
- Kerjakan bertahap dan berhenti tiap langkah supaya aku commit:
  1) Data Rekomendasi + RekomendasiService + unit test (contoh angka spesifikasi)
  2) request + controller + route
  3) view
  4) feature test (test wajib di spesifikasi)
- Selenium ditunda.
- Jangan menjalankan git add/commit/push; aku yang ketik sendiri.
  Tulis perintah commit satu perintah per baris, pakai git add -A.
- Tunjukkan rencana yang sudah diperbarui dulu, jangan tulis kode.
```

## 07:20 — deswitafitriyani

```text
Setuju dengan rencana dan saran alat terhapus, dengan catatan:

1. Alat terhapus: ambil peringkat lengkap dari PeringkatAlatService
   (tanpa batas), buang alat yang sudah dihapus, lalu ambil 3 teratas.
   Jangan ubah PeringkatAlatService. Tambahkan unit test untuk kasus ini
   (alat terhapus yang paling boros tidak muncul, alat aktif ke-4 naik).
2. Pastikan unit test memakai contoh angka di spesifikasi persis:
   Kipas 1,395 kWh Rp2.015, Rice cooker 5,425 kWh Rp7.837,
   Lampu LED 0,62 kWh Rp896, urutan Kipas → Rice cooker → Lampu.
   Juga: maks. 2 tips per alat (terbaru), fallback tips Umum (A3, tetap
   bisa ditandai karena ada alatnya), tanpa tarif (rupiah null).
3. A1 (tanpa alat/pemakaian): tips Umum tanpa angka dan tanpa tombol
   tandai, sesuai spesifikasi (alatId null).

Mulai langkah 1. Berhenti setelah selesai, jalankan test, dan tulis
perintah commit (satu perintah per baris).
```

## 07:25 — deswitafitriyani

```text
Sudah aku commit langkah 1. Lanjut langkah 2 (request + controller + route).
Pastikan:
- TandaiRekomendasiRequest sesuai spesifikasi: alat_listrik_id harus milik
  user login dan belum dihapus; alat user lain → error validasi.
- ?tab= selain semua|belum|sudah, termasuk array (?tab[]=x), jatuh ke
  "semua" tanpa error 500.
- Setelah tandai, kembali ke tab yang sama dengan pesan sukses.
- Bulan memakai bulan berjalan.
Berhenti setelah selesai, jalankan test, dan tulis perintah commit
(satu perintah per baris).
```

## 07:28 — deswitafitriyani

```text
Sudah aku commit langkah 2. Lanjut langkah 3 (view). Pastikan:
- Ikuti fungsi Rekomendasi() di docs/desain/figma-make/pages.txt, pakai
  komponen yang ada (x-page-header, x-tabs, x-card, x-badge, x-button,
  x-empty-state). Jangan buat komponen atau warna baru; data contoh di
  desain tidak disalin.
- Tombol "Coba Simulasi" di page header (route simulasi.index).
- Angka: kWh pakai helper kwh(), rupiah pakai helper rupiah();
  rupiah null tampil "—" (A2).
- A1: tips Umum tanpa angka dan tanpa tombol tandai, plus tombol ke
  Pemakaian Harian.
- Tab tanpa isi (mis. "Sudah Dilakukan" kosong) tampil empty state yang jelas.
- Form tandai pakai @csrf dan hidden tab.
- Rapi di lebar 375 px (kartu 1 kolom di HP).
Kalau desain dan spesifikasi berbeda, tulis daftar perbedaannya dan
tanya aku, jangan putuskan sendiri.
Berhenti setelah selesai, jalankan npm run build dan seluruh test, lalu
tulis perintah commit (satu perintah per baris).
```

## 07:36 — deswitafitriyani

```text
Sudah aku commit langkah 3. Keputusan:
1. Ya, tambahkan keterangan kecil "jika pemakaian dikurangi 1 jam per hari"
   (atau "jika tidak dipakai" untuk alat yang rata-ratanya < 1 jam) di kotak
   potensi hemat. Catat di daftar penyesuaian untuk PR.
2. Tips kurang cocok: biarkan kodenya. Aku sudah minta Tika (pemilik
   TipsHematSeeder) menambah tips Pendingin dan Dapur. Catat juga di PR.

Lalu lanjut langkah 4 (feature test RekomendasiTest): 7 test wajib di
spesifikasi (tamu → login, halaman tampil, test_tandai_sudah_dilakukan,
test_tandai_lagi_membatalkan, test_tandai_alat_user_lain_ditolak,
test_tab_sudah_dan_belum, test_tanpa_data_tampil_tips_umum), plus
?tab[]=x tidak error dan tombol "Lihat Rekomendasi Hemat" muncul di
halaman Target Hemat. Jalankan seluruh test.
Setelah itu tulis: perintah commit (satu per baris), dan draf deskripsi
PR berjudul "SCRUM-203 PBI-12 Rekomendasi Hemat" berisi ringkasan,
daftar penyesuaian, catatan tips untuk Tika, dan hasil test.
Selenium ditunda.
```

## 07:39 — deswitafitriyani

```text
Sebelum push: tulis log prompt AI secara manual untuk sesi PBI 12 ini di
docs/ai-log/2026-12-08-feat-SCRUM-203-pbi-12-rekomendasi-hemat.md, dengan
format yang sama seperti file lain di docs/ai-log/. Isinya semua prompt
dariku di sesi ini apa adanya + catatan bahwa log ditulis manual karena
hook tidak jalan. Jangan tulis sandi atau isi .env.
Lalu ubah checklist "Log prompt docs/ai-log/" di draf PR jadi [x].
Tulis perintah commit (satu perintah per baris).
```

