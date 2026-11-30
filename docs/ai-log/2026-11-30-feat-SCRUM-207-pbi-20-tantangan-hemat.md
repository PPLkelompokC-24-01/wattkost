# Log Prompt AI — feat-SCRUM-207-pbi-20-tantangan-hemat — 30 Nov 2026

Tools: Claude Code

## 09:33 — kartyka

```text
<pasted_content id="5507">
Aku di branch feat/SCRUM-207-pbi-20-tantangan-hemat (PBI 20, sudah
di-push, belum PR). Aturan testing Sprint 2 mewajibkan tiap PBI punya
skenario Selenium validasi dan hak akses. Tambahkan 2 tes di
tests/selenium/test_pbi_20_tantangan_hemat.py:

- test_5_admin_tambah_tidak_valid: admin buka /admin/tantangan, buka
  modal tambah, klik Simpan dengan isian kosong → modal terbuka lagi
  dengan pesan error validasi, tidak ada pesan sukses, jumlah baris
  tidak bertambah. Ambil teks pesan error yang sebenarnya dari
  FormRequest/lang, jangan menebak.
- test_6_penghuni_ditolak_403: penghuni1 buka /admin/tantangan →
  title "Akses Ditolak" dan "error 403" (bandingkan huruf kecil).

Ikuti pola test_pbi_23_katalog.py. Jangan ubah test 1-4 dan conftest.py.
Jumlah login tetap 2. Perbarui docstring (6 tes; tes 5-6 tidak
bergantung pada tes sebelumnya). Cek dengan py_compile, lalu tunjukkan
git status dan perintah CMD untuk aku jalankan. Jangan commit.
</pasted_content id="5507">
```

