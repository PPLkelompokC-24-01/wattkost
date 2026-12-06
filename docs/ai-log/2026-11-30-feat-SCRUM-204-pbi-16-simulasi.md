# Log Prompt AI — feat-SCRUM-204-pbi-16-simulasi — 30 Nov 2026

Tools: Claude Code

## 18:20 — reyshanaindraputri

```text
/mulai-pbi 16
```

## 18:20 — reyshanaindraputri

```text
<pasted_content id="3591">
Ini PBI 16 Simulasi Pemakaian (Sprint 2, Jira SCRUM-204). Ikuti docs/pbi/PBI-16-simulasi-*.md.

Aturan:
- Rumus kWh WAJIB lewat KonsumsiService (hitungKwh / estimasiBulanan), biaya lewat TarifService atau service biaya PBI 18 yang sudah ada. Jangan tulis ulang rumus.
- Kalau spesifikasi meminta simpan skenario, tabelnya harus sudah dibuat Puti di PR M2. JANGAN buat atau ubah migration. Kalau tabelnya belum ada, berhenti dan beri tahu aku.
- Kalau ada CRUD, ikuti pola CRUD modal di docs/KONVENSI.md.
- Data selalu lewat relasi user login; data user lain → 403/404 dan ada test-nya.
- Hanya file milik P1. Selenium ikuti pola conftest.py di tests/selenium/, tanpa package baru, pembersihan data lewat UI.

Kerjakan bertahap seperti PBI 28: (1) service + unit test, (2) request/controller/route, (3) view + feature test + Selenium. Setiap tahap: pint --dirty, php artisan test, lalu beri perintah commit (log docs/ai-log/ ikut). Jangan push.

Tunjukkan rencana dulu: file, route, rumus (dengan contoh angka dari spesifikasi), isi tampilan, dan daftar test. Jangan eksekusi sebelum aku setujui.
</pasted_content id="3591">
```

## 18:23 — reyshanaindraputri

```text
<pasted_content id="3591">
Rencana disetujui. novalidate: SETUJU.

Catatan:
1. Di HitungSimulasiRequest pakai $this->user()->id, bukan auth()->id().
2. Rumus biaya round(kWh × tarif) di SimulasiService boleh (sesuai spesifikasi, EstimasiBiayaService tidak punya method yang bisa dipakai ulang). Catat alasan ini di deskripsi PR supaya P3 tahu.
3. Selenium: jangan bergantung pada bulan berjalan. Cek seeder PemakaianHarianSeeder, lalu buka /simulasi-hemat dengan ?bulan= yang pasti punya catatan Kipas angin untuk penghuni1, supaya test tetap lulus kalau dijalankan di awal bulan (mis. 1–9 Des). Kalau seeder selalu membuat data relatif terhadap hari ini, jelaskan ke aku pilihan yang paling aman.
4. Setiap tahap, log docs/ai-log/ ikut di-commit.

Mulai Tahap 1. Setiap tahap laporkan hasil test + perintah commit. Jangan push.
</pasted_content id="3591">
```

## 21:09 — reyshanaindraputri

```text
Sudah commit. Selenium: pakai pilihan 1 (cari bulan ini, kalau A2 coba bulan lalu, kalau dua-duanya kosong gagal dengan pesan jelas), DAN tulis di docstring skrip bahwa sebaiknya jalankan php artisan migrate:fresh --seed dulu sebelum tes. Lanjut tahap 2.
```

## 21:16 — reyshanaindraputri

```text
Sudah commit, lanjut tahap 3. Tambahan: pastikan kurangi_jam tetap wajib kalau alat dipilih (required_with:alat + nullable), dan tambahkan feature test untuk kasus alat dipilih tapi kurangi_jam kosong → error.
```

