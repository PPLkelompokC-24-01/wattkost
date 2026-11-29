# Log Prompt AI — feat-SCRUM-208-pbi-21-leaderboard — 29 Nov 2026

Tools: Claude Code

## 09:07 — kartyka

```text
<pasted_content id="30f0">
Aku mulai PBI 21 Leaderboard (Jira SCRUM-208) di branch
feat/SCRUM-208-pbi-21-leaderboard. Branch ini dibuat dari branch PBI 20
(SCRUM-207, belum merge) karena butuh TantanganService.

Baca dulu: spesifikasi PBI 21 di docs/pbi/, docs/SPRINT-2-PLAN.md,
konvensi proyek, dan docs/pbi/PBI-20-tantangan-hemat.md (bagian Keputusan).

Ketentuan:
- Pakai TantanganService::totalPoin() dan nilaiSemuaYangSelesai() yang
  sudah ada. Jangan tulis ulang rumus kWh/KonsumsiService.
- Route bernama leaderboard.index (tombol Leaderboard di halaman tantangan
  sudah menunggu Route::has('leaderboard.index')).
- Isi "Peringkat X dari Y" di kartu Total Poin halaman tantangan yang
  sengaja dikosongkan di PBI 20.
- Kerjakan bertahap seperti PBI 20 (service+unit test, request/controller/
  route, view, feature test, Selenium), tiap tahap lapor dulu.

Sekarang tunjukkan RENCANA saja, belum menulis kode. Kalau ada hal yang
spesifikasinya tidak jelas (misalnya nama samaran, urutan kalau poin sama),
tanyakan ke aku. Jangan commit.
</pasted_content id="30f0">
```

## 09:20 — kartyka

```text
<pasted_content id="30f0">
Setuju, dengan jawaban:
1. Kartu Total Poin pakai periode "semua". Y = jumlah penghuni dengan
   poin > 0. Kalau poinku 0: "Belum masuk peringkat".
2. Peringkat sama hanya ditentukan poin (1, 2, 2, 4); jumlahBerhasil
   hanya untuk urutan tampil.
3. LeaderboardSeeder terpisah, JANGAN didaftarkan di DatabaseSeeder.
   Akun dummy penghuni3-5 pakai sandi yang sama dengan UserSeeder (jangan
   tulis sandi di tempat lain). Tulis cara menjalankannya
   (php artisan db:seed --class=LeaderboardSeeder) di README Selenium
   dan docstring skrip Selenium.
4. Admin boleh melihat /leaderboard, tidak masuk peringkat, tidak tampil
   sebagai "Saya". Nama samaran kembar dibiarkan.
Catat keempat keputusan ini di bagian Keputusan PBI-21-leaderboard.md.
Silakan mulai Tahap 1, lapor setelah unit test hijau. Jangan commit.
</pasted_content id="30f0">
```

