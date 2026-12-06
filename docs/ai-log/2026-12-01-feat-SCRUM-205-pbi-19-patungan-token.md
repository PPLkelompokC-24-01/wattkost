# Log Prompt AI — feat-SCRUM-205-pbi-19-patungan-token — 01 Dec 2026

Tools: Claude Code

## 11:56 — rafairhamsyah-bit

```text
/mulai-pbi 19 

<pasted_content id="7b83">
Saya Rafa (P2). Sprint 2 saya mengerjakan PBI 19 Patungan token (SCRUM-205) dan PBI 27 Anggota patungan (SCRUM-206). Buat RENCANA dulu, jangan menulis kode.

Baca dulu: docs/pbi/PBI-19-patungan-token.md, docs/pbi/PBI-27-anggota-patungan.md, ARSITEKTUR.md, KONVENSI.md, DATABASE.md, dan migration patungan dari Puti (M2) di database/migrations.

Aturan:
- JANGAN membuat atau mengubah migration. Semua migration Sprint 2 dipegang Puti. Kalau tabel/kolom yang dibutuhkan belum ada, laporkan dulu.
- Tidak ada tabel kost. Anggota patungan cukup nama + nomor kamar yang diketik pembeli token, tanpa akun.
- Rumus pembagian patungan WAJIB di service (beserta unit test), bukan di controller/view. Pakai TokenService yang sudah ada kalau butuh data token, jangan tulis ulang rumusnya.
- Data hanya milik user login (query lewat relasi $request->user()).
- Route di file modul P2 (routes/modules/...). Jangan ubah routes/web.php, config/menu.php, layout, komponen, atau file pasangan lain. Kalau butuh menu baru, laporkan dulu.
- Feature test minimal: tamu diarahkan ke login, halaman tampil, simpan valid, input tidak valid, data user lain tidak bisa diakses. Masukkan contoh angka dari spesifikasi.
- Selenium (Python + pytest di tests/selenium/) dikerjakan belakangan, cukup sebut di rencana.

Di rencana, jelaskan:
1. Urutan kerja PBI 19 vs 27 (mana yang harus duluan karena saling bergantung) dan apakah perlu satu atau dua cabang.
2. Daftar file yang akan dibuat/diubah per PBI.
3. Isi service + daftar unit test (tenggat service hari ini).
4. Bagian spesifikasi yang tidak jelas atau berbeda dari migration Puti.

Saya di laptop teman: jangan commit, jangan push, jangan git add. Itu saya yang lakukan.
</pasted_content id="7b83">
```

## 12:03 — rafairhamsyah-bit

```text
lanjutan
```

## 12:06 — rafairhamsyah-bit

```text
<pasted_content id="7b83">
Setuju dengan rencana ini.

Keputusan:
1. Poin 4: TOLAK perubahan nominal di UpdatePembelianTokenRequest kalau pembelian sudah dipakai patungan, pesan "Pembelian ini dipakai di patungan. Ubah atau hapus patungannya dulu." Dikerjakan di langkah C, sedang saya konfirmasi ke PO.
2. Poin 5–7: pakai keputusan default kamu (kunci = patungan_bagian.id, lunas tidak di-reset; urutan A–Z saat Saya tidak ikut; bagian Saya selalu lunas tanpa tombol).
3. Urutan dua branch: setuju (A → B → C → D).

Kerjakan LANGKAH A sekarang di branch ini: PatunganService + PatunganServiceTest (10 test). Belum ada controller, route, atau view.

Setelah selesai:
1. php vendor/bin/pint --dirty
2. php artisan test --filter=PatunganService
3. php artisan test (suite lengkap)

Laporkan hasilnya + daftar file untuk git add (termasuk log docs/ai-log/ milik branch ini saja, BUKAN log milik Tika). Jangan commit, push, atau git add.
</pasted_content id="7b83">
```

