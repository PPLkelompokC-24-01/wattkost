# Log Prompt AI — feat-SCRUM-212-pbi-30-faq-bantuan — 30 Nov 2026

Tools: Claude Code

> Ditulis manual, bukan oleh hook `catat-prompt.php`: sesi Claude Code dibuka dari folder induk (`htdocs/PPL`), bukan dari `wattkost/`, sehingga hook dan slash command proyek tidak jalan. Isi prompt disalin apa adanya dari riwayat sesi 30 Nov, 1 Des, 7 Des, dan 8 Des 2026 (jam WIB). Prompt yang dikirim ulang dengan isi sama tidak ditulis dua kali.

## 30 Nov, 18:22 — deswitafitriyani

```text
/mulai-pbi 30
```

## 30 Nov, 18:23 — deswitafitriyani

```text
Tambahan untuk rencana ini:
- Aku Tata (P1), pemegang PBI 30, Jira SCRUM-212. Ikuti
  docs/pbi/PBI-30-faq-bantuan.md dan docs/SPRINT-2-PLAN.md.
- Hanya ubah file milikku (SPRINT-2-PLAN tabel kepemilikan): Admin/FaqController,
  BantuanController, Requests Admin/Faq/*, FaqService, routes/modules/faq.php,
  views admin/faq/* dan bantuan/*, isi FaqSeeder, test terkait. Migration, model
  Faq, config/menu.php sudah ada dari PR M2/C2: jangan diubah. Kalau ternyata
  perlu, berhenti dan tanya aku.
- Halaman admin ikuti gaya AdminTips di pages.txt dan halaman
  resources/views/admin/tips/index.blade.php (pola modal, ?ubah={id}, cari ?q=,
  paginate 10). Halaman penghuni ikuti gaya kartu Rekomendasi. Pakai komponen
  yang ada, jangan buat komponen/warna baru.
- Kerjakan bertahap dan berhenti tiap langkah supaya aku commit:
  1) FaqService + unit test (contoh di spesifikasi)
  2) request + controller admin + route + view admin
  3) BantuanController + view bantuan
  4) feature test (semua test wajib di spesifikasi)
  5) isi FaqSeeder (6 FAQ, teks Bahasa Indonesia yang jelas untuk penghuni)
  6) skrip Selenium tests/selenium/test_pbi_30_faq_bantuan.py mengikuti
     contoh test_pbi_23_katalog.py dan conftest.py
- Jangan menjalankan git add/commit/push; aku yang ketik sendiri.
- Tunjukkan rencana yang sudah diperbarui dulu, jangan tulis kode.
```

## 30 Nov, 18:35 — deswitafitriyani

```text
Setuju dengan rencana ini, dengan catatan:

1. Langkah 6 (Selenium) DITUNDA. Kerjakan langkah 1-5 saja dulu.

2. TabelSprint2Test: aku sedang minta izin Puti. Jangan ubah file itu
   sampai aku bilang sudah diizinkan. Kerjakan langkah 1-4 dulu; di
   langkah 5 berhenti dan tanya aku sebelum menyentuh test itu.

3. Logika pencarian jangan ditulis dua kali. Halaman admin (?q=, paginate)
   dan halaman Bantuan harus memakai aturan pencarian yang sama dari
   FaqService. Boleh tambah method kecil di FaqService yang
   mengembalikan query (misalnya query(?string $kataKunci)), lalu cari()
   memakainya. Kontrak cari() di spesifikasi tetap sama.

4. Admin juga boleh membuka /bantuan (cukup middleware auth), supaya
   admin bisa melihat tampilan penghuni.

Mulai langkah 1. Berhenti setelah selesai, jalankan test-nya, dan
tuliskan perintah commit untuk aku ketik.
```

## 30 Nov, 18:41 — deswitafitriyani

```text
Sudah aku commit langkah 1. Lanjut langkah 2 (request + controller admin
+ route + view admin). Pastikan:
- Halaman admin memanggil FaqService::query($q)->paginate(10)->withQueryString().
- Pola sama dengan admin Tips Hemat: modal tambah/ubah, ?ubah={id},
  error validasi membuka kembali modal yang benar, hapus dengan konfirmasi
  dan pesan "FAQ dihapus.".
- Pesan sukses tambah dan ubah dalam Bahasa Indonesia.
- Rapi di lebar 375 px (tabel boleh digeser di dalam kartu).
Berhenti setelah selesai, jalankan test yang ada, dan tuliskan perintah
commit untuk aku ketik.
```

## 30 Nov, 18:47 — deswitafitriyani

_Prompt 30 Nov, 18:41 dikirim ulang, isinya sama._

## 30 Nov, 18:50 — deswitafitriyani

_Prompt 30 Nov, 18:41 dikirim ulang, isinya sama._

## 30 Nov, 18:58 — deswitafitriyani

```text
Sudah aku commit langkah 1 (unit test) dan langkah 2. Sebelum langkah 3,
tolong tulis ringkasan singkat langkah 2: daftar file yang dibuat/diubah,
kolom tabel admin yang tampil (spesifikasi: Pertanyaan, potongan jawaban
80 karakter, Urutan, Aksi), pesan sukses tambah/ubah/hapus, hasil
php artisan test terakhir (jumlah lulus/gagal), dan penyesuaian apa pun
dari spesifikasi. Jangan ubah kode dulu.
```

## 30 Nov, 19:02 — deswitafitriyani

_Prompt 30 Nov, 18:58 dikirim ulang, isinya sama._

## 30 Nov, 19:06 — deswitafitriyani

```text
Tabel admin tetap 3 kolom (potongan jawaban di bawah pertanyaan),
konsisten dengan gaya AdminTips. Catat di daftar penyesuaian untuk
deskripsi PR, bersama poin 2 dan 3.

Lanjut langkah 3 (BantuanController + view bantuan). Pastikan:
- Memakai FaqService::cari($q), tidak menulis pencarian baru.
- A1: kalau q terisi tapi tidak ada hasil, tampilkan "Tidak ada jawaban
  untuk kata kunci itu" lalu semua FAQ di bawahnya.
- A2: kalau belum ada FAQ sama sekali, tampilkan empty state.
- ?q= berupa array (?q[]=x) tidak boleh error 500 (pakai is_string
  seperti di PBI 04).
- Route bantuan.index cukup middleware auth (admin juga boleh membuka).
- Rapi di lebar 375 px.
Berhenti setelah selesai, jalankan test yang ada, dan tuliskan perintah
commit untuk aku ketik (satu perintah per baris).
```

## 30 Nov, 19:14 — deswitafitriyani

```text
Sudah aku commit langkah 3, dan bug x-search sudah aku laporkan ke P4.

Lanjut langkah 4 (feature test). Selain test wajib di spesifikasi
(tamu → login, penghuni → 403 di /admin/faq, admin lihat daftar, cari ?q=,
tambah valid, tambah tidak valid, ?ubah= id tidak ada → 404, ubah, hapus,
test_cari_faq, A1, A2), masukkan lagi isi smoke test yang tadi dihapus:
- ?q[]=x dialihkan di /bantuan dan /admin/faq (tidak 500)
- admin bisa membuka /bantuan
- menu "Bantuan" muncul untuk penghuni dan menu "FAQ" untuk admin
Jangan sentuh TabelSprint2Test dan FaqSeeder dulu (masih menunggu Puti).
Berhenti setelah selesai, jalankan seluruh test, dan tuliskan perintah
commit (satu perintah per baris).
```

## 30 Nov, 19:23 — deswitafitriyani

_Prompt 30 Nov, 19:14 dikirim ulang, isinya sama._

## 30 Nov, 19:32 — deswitafitriyani

```text
Sudah aku commit langkah 4. Puti sudah mengizinkan angka di
TabelSprint2Test diubah dari 2 jadi 6 di PR ini.
Lanjut langkah 5: isi FaqSeeder jadi 6 FAQ (catat pemakaian, baca sisa
kWh, arti prediksi token, isi tarif, ikut tantangan, patungan) dengan
Bahasa Indonesia yang jelas untuk penghuni kost dan sesuai fitur yang
benar-benar ada di aplikasi. Ubah HANYA angka 2 → 6 di TabelSprint2Test.
Jalankan php artisan migrate:fresh --seed dan seluruh test, lalu
tuliskan perintah commit (satu perintah per baris) dan draf deskripsi
PR berisi daftar penyesuaian 1-6 + catatan izin Puti.
```

## 30 Nov, 19:37 — deswitafitriyani

```text
- `tests/Feature/Database/TabelSprint2Test.php` (milik Puti): **hanya** `assertSame(2, Faq::count())` → `assertSame(6, …)`, karena `FaqSeeder` sekarang berisi 6 FAQ sesuai spesifikasi. **Mohon persetujuan Puti lewat review PR ini.**
```

## 1 Des, 16:49 — deswitafitriyani

```text
Aku sudah merge develop terbaru ke cabang ini (masuk PBI 14, 21, 27, 29),
tanpa conflict, dan sudah commit FaqSeeder.

Tolong:
1. Jalankan seluruh php artisan test dan pint --test setelah merge ini.
2. Cek FAQ nomor 6 (patungan) di FaqSeeder. Di develop sekarang baru ada
   PBI 27 Teman Patungan (route patungan.anggota.index, lihat
   resources/views/patungan/anggota). PBI 19 Patungan Token belum ada.
   Sesuaikan teks FAQ 6 dengan nama menu/tombol yang benar-benar ada di
   halaman PBI 27, dan jangan menyebut tombol PBI 19 yang belum ada
   (cukup tulis bahwa fitur pembagian biaya token menyusul).
   Jangan ubah pertanyaannya (seeder mencocokkan berdasarkan pertanyaan).
3. Jangan ubah file milik orang lain.
Lalu tuliskan perintah commit (satu perintah per baris).
```

## 7 Des, 13:32 — deswitafitriyani

```text
Aku sudah merge develop terbaru (sekarang PBI 19 Patungan Token dari Rafa
sudah masuk) dan database lokal sudah di-migrate:fresh --seed berhasil.

1. Perbarui jawaban FAQ 6 (patungan) di FaqSeeder: sekarang sebutkan
   alur PBI 19 yang benar-benar ada (cara membuka halaman patungan dari
   Token Listrik, memilih pembelian, memilih teman, tandai lunas, dan
   sebagainya, sesuai nama tombol di resources/views/patungan/index.blade.php
   dan halaman Teman Patungan PBI 27). Pertanyaannya jangan diubah.
2. Jalankan seluruh php artisan test dan pint --test.
3. Jangan ubah file milik orang lain.
Lalu tuliskan perintah commit (satu perintah per baris).
```

## 8 Des, 08:52 — deswitafitriyani

```text
Aku di cabang feat/SCRUM-212-pbi-30-faq-bantuan (PR #57). Tulis log prompt
AI secara manual untuk sesi PBI 30 di
docs/ai-log/2026-11-30-feat-SCRUM-212-pbi-30-faq-bantuan.md, format sama
seperti file lain di docs/ai-log/. Ambil prompt-prompt dariku dari riwayat
percakapan PBI 30 yang masih bisa kamu baca; kalau ada yang tidak bisa
dibaca, tulis ringkasannya dan beri catatan bahwa log ditulis manual
karena hook tidak jalan. Jangan tulis sandi atau isi .env.
Lalu tulis perintah commit dan push (satu perintah per baris).
```

