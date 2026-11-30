# Log Prompt AI — feat-SCRUM-201-pbi-10-dashboard — 30 Nov 2026

Tools: Claude Code

## 12:50 — DIZZY

```text
<pasted_content id="3328">
Kita di cabang feat/SCRUM-201-pbi-10-dashboard (dari develop terbaru). Baca CLAUDE.md, docs/SPRINT-2-PLAN.md, docs/KONVENSI.md, docs/ARSITEKTUR.md, docs/DATABASE.md, dan docs/pbi/PBI-10-dashboard.md.

JANGAN membuat atau mengubah file apa pun dulu.

Buat rencana PBI 10 Dashboard:

Cek apa yang sudah ada di develop: routes/modules/dashboard.php, item menu, dan semua service/data yang dibutuhkan dashboard (KonsumsiService, TokenService, PrediksiTokenService, TargetHematService, NotifikasiService, PBI Sprint 2 lain). Sebutkan mana yang sudah ada dan mana yang belum merge.
Ringkas spesifikasi: route, isi dashboard (kartu, grafik, dll.), alternative process, dan TULIS ULANG semua contoh angka supaya bisa aku cek.
Daftar file yang dibuat/diubah. Tandai ⚠️ kalau di luar milik P3 (terutama Beranda, layout, komponen, menu milik P4).
Untuk data dari PBI yang belum merge: pakai mock di test atau sembunyikan bagian itu dengan Route::has/cek kelas. Jangan menulis ulang rumus service orang lain.
Daftar test: feature test 5 skenario wajib + data user lain tidak ikut, unit test service dengan contoh angka, dan rencana Selenium tests/selenium/test_pbi_10_dashboard.py.
Daftar pertanyaan untuk hal yang tidak jelas. Jangan mengarang aturan bisnis.

Tampilkan rencana, lalu tunggu persetujuanku. Jangan git add, commit, atau push.
</pasted_content id="3328">
```

## 12:54 — DIZZY

```text
<pasted_content id="3328">
Setuju, lanjut sesuai rencana. Jawaban:

Tren ikut bulan terpilih. Berakhir di akhir bulan terpilih, maksimal hari ini. Untuk bulan berjalan = hari ini. Tandai // ASUMSI (menunggu PO).
A1 dipicu kalau bulan terpilih tidak punya catatan (hariTercatat = 0). 4 kartu tetap tampil dengan nilai 0, empty state "Catat pemakaian harian dulu" menggantikan grafik dan tabel rincian.
Format label setuju: "02 Okt", "28 Sep – 04 Okt", "Okt 2026".
Ya, tambahkan note di kartu Estimasi biaya: "Perkiraan 1 bulan".
Format persentase setuju: "Hemat 12,5%", "Naik 8,0%", "0%", "—".
A2: kalau tarif kosong, kartu biaya mengarah ke profil.show dengan note "Isi tarif di Profil Kost".
Minggu berjalan dihitung sampai hari ini, setuju.
Soal dashboard.php: aku kabari Dhias sendiri. Buat blok route dashboard terpisah seperti usulmu.

Urutan: service + unit test → controller + route → view → feature test → Selenium. Di akhir jalankan pint --dirty, php artisan test (semua, tunjukkan hasilnya), lalu /cek-sebelum-pr. JANGAN git add, commit, atau push. Siapkan perintah commit untuk aku ketik sendiri, deskripsi PR (SCRUM-201), dan teks grup.
</pasted_content id="3328">
```

