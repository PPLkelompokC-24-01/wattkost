"""
PBI 22 — Peringatan Lonjakan Pemakaian (skenario Selenium di docs/pbi/PBI-22-deteksi-lonjakan.md).

WAJIB sebelum SETIAP run (tes mengubah data penghuni1: catatan hari ini + peringatan ditandai dicek):
    php artisan migrate:fresh --seed
    php artisan db:seed --class=LonjakanSeeder
    php artisan cache:clear

LonjakanSeeder: penghuni1 punya 7 hari ±2 kWh sampai kemarin → rata-rata 2,055 kWh → ambang 1,5 × 2,055 = 3,08 kWh.
Langkah 1 mengisi Rice cooker 5 jam + AC 1/2 PK 4 jam = 1,75 + 1,60 = 3,35 kWh → rasio 1,63 → tingkat Sedang.

Syarat lain: server jalan (php artisan serve + npm run dev), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 2 (penghuni1 lewat driver_penghuni dari conftest, penghuni2 lewat fixture modul di bawah).
Tes saling bergantung dan berjalan berurutan sesuai urutan di file (langkah 1 → 4).
Jangan menjalankan tepat melewati tengah malam WIB: "hari ini" saat menyimpan dan saat memeriksa bisa berbeda.

Jalankan:  pytest tests/selenium/test_pbi_22_deteksi_lonjakan.py -v
"""

import re

import pytest
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import EMAIL_PENGHUNI2, buat_driver, buka, klik_lalu_tunggu_halaman_baru, login, sandi_uji, tunggu

HALAMAN_LONJAKAN = "/peringatan-lonjakan"

# Tanggal hari ini ("03 Des 2026") diambil dari pesan sukses server di langkah 1, lalu dipakai langkah 2–3.
# Dari server, bukan dihitung di Python, supaya zona waktu & nama bulan sama persis dengan tampilan aplikasi.
_status = {"tanggal": None}


# --- fixture khusus file ini ----------------------------------------------------------


@pytest.fixture(scope="module")
def driver_penghuni2():
    """Browser yang sudah login sebagai penghuni2 (tanpa data). 1x login untuk semua tes yang memakainya."""
    sandi = sandi_uji()  # cek env dulu, sebelum Chrome dibuka
    d = buat_driver()
    try:
        login(d, EMAIL_PENGHUNI2, sandi)
        try:
            tunggu(d).until(lambda drv: "/masuk" not in drv.current_url)
        except TimeoutException:
            pytest.fail(
                "Login penghuni2 gagal (sandi salah, DB belum migrate:fresh --seed, atau terblokir throttle).",
                pytrace=False,
            )
        yield d
    finally:
        d.quit()


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def tanggal_hari_ini():
    if _status["tanggal"] is None:
        pytest.fail("Tanggal hari ini belum ada: jalankan file ini dari awal (langkah 1 harus lulus dulu).", pytrace=False)
    return _status["tanggal"]


def isi_jam(driver, nama_alat, jam):
    kolom = driver.find_element(By.CSS_SELECTOR, f"input[aria-label='Jam pakai {nama_alat}']")
    kolom.clear()
    kolom.send_keys(jam)


def pesan_sukses(driver):
    """Gabungan teks semua [role='status'] (flash sukses), setelah elemen pertama tampil."""
    tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']")))
    return " ".join(el.text for el in driver.find_elements(By.CSS_SELECTOR, "[role='status']"))


def baris_peringatan(driver, tanggal):
    return driver.find_element(By.XPATH, f"//tr[td[normalize-space()='{tanggal}']]")


# --- tes ------------------------------------------------------------------------------


def test_catat_pemakaian_tinggi_hari_ini(driver_penghuni):
    """Langkah 1: Pemakaian Harian hari ini → Rice cooker 5 jam + AC 1/2 PK 4 jam (3,35 kWh > ambang 3,08)."""
    buka(driver_penghuni, "/pemakaian")

    isi_jam(driver_penghuni, "Rice cooker", "5")
    isi_jam(driver_penghuni, "AC 1/2 PK", "4")
    # Tombol Simpan ada di page header (di luar <form>, terhubung lewat atribut form=)
    klik_lalu_tunggu_halaman_baru(driver_penghuni, driver_penghuni.find_element(By.CSS_SELECTOR, "button[form='form-pemakaian']"))

    sukses = pesan_sukses(driver_penghuni)
    cocok = re.search(r"Pemakaian tanggal (\d{2} \S+ \d{4}) berhasil disimpan\.", sukses)
    assert cocok, f"Pesan sukses tidak ditemukan: {sukses!r}"
    _status["tanggal"] = cocok.group(1)


def test_notifikasi_dan_peringatan_hari_ini_bertingkat_sedang(driver_penghuni):
    """Langkah 2: ada notifikasi lonjakan (lonceng ≥ 1, bukan tepat +1) → baris hari ini bertingkat Sedang."""
    tanggal = tanggal_hari_ini()
    buka(driver_penghuni, "/beranda")

    # Pengingat token PBI 09 bisa ikut terkirim, jadi cukup pastikan badge lonceng tampil
    badge = driver_penghuni.find_element(By.CSS_SELECTOR, "[data-lonceng-notifikasi] [data-badge-notifikasi]")
    assert badge.text.strip() not in ("", "0")

    klik_lalu_tunggu_halaman_baru(driver_penghuni, driver_penghuni.find_element(By.CSS_SELECTOR, "[data-lonceng-notifikasi]"))
    assert "/notifikasi" in driver_penghuni.current_url
    notifikasi = driver_penghuni.find_element(By.XPATH, "//tr[td[normalize-space()='Pemakaian listrik melonjak']]")
    assert f"Pemakaian {tanggal} sebesar 3,35 kWh, 1,6× rata-rata biasanya." in notifikasi.text

    buka(driver_penghuni, HALAMAN_LONJAKAN)
    baris = baris_peringatan(driver_penghuni, tanggal)
    assert "3,35 kWh (1,6×)" in baris.text
    assert "Sedang" in baris.text
    assert baris.find_element(By.XPATH, ".//button[normalize-space()='Tandai Sudah Dicek']")


def test_tandai_sudah_dicek(driver_penghuni):
    """Langkah 3: klik "Tandai Sudah Dicek" → badge berubah jadi "Sudah dicek"."""
    tanggal = tanggal_hari_ini()
    buka(driver_penghuni, HALAMAN_LONJAKAN)

    tombol = baris_peringatan(driver_penghuni, tanggal).find_element(
        By.XPATH, ".//button[normalize-space()='Tandai Sudah Dicek']"
    )
    klik_lalu_tunggu_halaman_baru(driver_penghuni, tombol)

    assert "Peringatan ditandai sudah dicek." in pesan_sukses(driver_penghuni)
    baris = baris_peringatan(driver_penghuni, tanggal)
    assert "Sudah dicek" in baris.text
    assert not baris.find_elements(By.XPATH, ".//button[normalize-space()='Tandai Sudah Dicek']")


def test_penghuni2_tanpa_data_melihat_info_7_hari(driver_penghuni2):
    """Alternatif (langkah 4): penghuni2 tanpa data → info deteksi aktif setelah 7 hari, grafik & tabel kosong."""
    buka(driver_penghuni2, HALAMAN_LONJAKAN)

    teks = driver_penghuni2.find_element(By.TAG_NAME, "main").text
    assert "Deteksi lonjakan aktif setelah ada catatan pemakaian 7 hari berturut-turut." in teks
    assert "Belum ada catatan pemakaian dalam 30 hari terakhir." in teks
    assert "Belum ada peringatan" in teks
