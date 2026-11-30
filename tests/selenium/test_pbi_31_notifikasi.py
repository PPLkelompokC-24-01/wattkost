"""
PBI 31 — Kelola Notifikasi (penghuni). Skenario dari docs/pbi/PBI-31-notifikasi.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`,
env WATTKOST_SANDI_UJI sudah di-set. Jumlah login di file ini: 1 (penghuni1).

Data notifikasi BELUM ikut `--seed` (NotifikasiSeeder belum dipanggil DatabaseSeeder). Sebelum
SETIAP kali menjalankan file ini, siapkan 2 notifikasi belum dibaca untuk penghuni1:

    php artisan db:seed --class=NotifikasiSeeder

Seeder menghapus dulu notifikasi lama penghuni1, jadi boleh dijalankan berulang. Perlu diulang karena
tes ke-4 menghapus semua notifikasi.

Tes di file ini BERURUTAN (lonceng → daftar → tandai semua dibaca → hapus yang sudah dibaca) dan memakai
satu browser yang sama.

Jalankan:  pytest tests/selenium/test_pbi_31_notifikasi.py -v
"""

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import buka, tunggu

HALAMAN = "/notifikasi"
PESAN_SEEDER = "Jalankan dulu: php artisan db:seed --class=NotifikasiSeeder (lihat docstring file ini)."


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def badge_lonceng(driver):
    """Elemen angka di lonceng header, atau None kalau disembunyikan (0 belum dibaca)."""
    daftar = driver.find_elements(By.CSS_SELECTOR, "[data-lonceng-notifikasi] [data-badge-notifikasi]")
    return daftar[0] if daftar else None


def baris_notifikasi(driver):
    return driver.find_elements(By.CSS_SELECTOR, "tr[data-notifikasi]")


def tombol(driver, teks):
    return driver.find_element(By.XPATH, f"//button[normalize-space()='{teks}']")


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


# --- tes ------------------------------------------------------------------------------


def test_1_lonceng_menampilkan_angka_2(driver_penghuni):
    d = driver_penghuni
    buka(d, "/beranda")

    badge = badge_lonceng(d)
    if badge is None:
        pytest.fail(f"Angka lonceng tidak tampil. {PESAN_SEEDER}", pytrace=False)
    assert badge.text.strip() == "2", f"Angka lonceng {badge.text!r}, harusnya 2. {PESAN_SEEDER}"


def test_2_klik_lonceng_menampilkan_2_notifikasi_baru(driver_penghuni):
    d = driver_penghuni
    buka(d, "/beranda")

    lonceng = d.find_element(By.CSS_SELECTOR, "[data-lonceng-notifikasi]")
    lonceng.click()
    tunggu(d).until(EC.staleness_of(lonceng))
    assert d.current_url.rstrip("/").endswith(HALAMAN)
    assert d.title.startswith("Notifikasi")

    baris = baris_notifikasi(d)
    assert len(baris) == 2
    for b in baris:
        assert "Baru" in b.text
    teks = " ".join(b.text for b in baris)
    assert "Token hampir habis" in teks
    assert "Pemakaian listrik melonjak" in teks


def test_3_tandai_semua_dibaca(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    t = tombol(d, "Tandai semua dibaca")
    t.click()
    tunggu(d).until(EC.staleness_of(t))

    assert "Semua notifikasi ditandai dibaca." in pesan_sukses(d)
    assert badge_lonceng(d) is None, "Angka lonceng masih tampil setelah semua dibaca"
    for b in baris_notifikasi(d):
        assert "Dibaca" in b.text
    # Tombol disembunyikan kalau tidak ada lagi yang belum dibaca
    assert not d.find_elements(By.XPATH, "//button[normalize-space()='Tandai semua dibaca']")


def test_4_hapus_yang_sudah_dibaca(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    t = tombol(d, "Hapus yang sudah dibaca")
    t.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert "Yakin hapus semua notifikasi yang sudah dibaca?" in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(EC.staleness_of(t))

    assert "2 notifikasi yang sudah dibaca dihapus." in pesan_sukses(d)
    assert "Belum ada notifikasi" in d.page_source
    assert not baris_notifikasi(d)
