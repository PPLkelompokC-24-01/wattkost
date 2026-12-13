"""
PBI 14 — Laporan Bulanan PDF (penghuni). Skenario dari docs/pbi/PBI-14-laporan-bulanan.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(penghuni1 punya pemakaian 30 hari terakhir, jadi bulan berjalan ada datanya dan bulan paling lama
di pilihan bulan kosong), env WATTKOST_SANDI_UJI sudah di-set. Jumlah login di file ini: 1 (penghuni1).

Isi: 5 tes — 1 ringkasan bulan berjalan, 2 unduh PDF, 3 bulan tanpa data (tombol nonaktif),
4 URL unduh bulan tanpa data ditolak, 5 tamu diarahkan ke login. Tes tidak mengubah data.
File PDF hasil unduhan disimpan di tests/selenium/hasil/unduhan/ (tidak di-commit).

Jalankan:  pytest tests/selenium/test_pbi_14_laporan_bulanan.py -v
"""

import time
from datetime import date
from pathlib import Path

from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import buka, halaman_baru_dimuat, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN = "/laporan"
NAMA_BULAN = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
]
BULAN_INI = date.today()
PERIODE_INI = f"{NAMA_BULAN[BULAN_INI.month - 1]} {BULAN_INI.year}"
NAMA_FILE = f"laporan-wattkost-{BULAN_INI:%Y-%m}.pdf"
FOLDER_UNDUHAN = Path(__file__).parent / "hasil" / "unduhan"
PESAN_KOSONG = "Belum ada data pemakaian di bulan ini"


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def tombol_unduh(driver):
    return driver.find_element(By.CSS_SELECTOR, "[data-unduh-pdf]")


def pilih_bulan_paling_lama(driver):
    """
    Pilih opsi terakhir di x-pilih-bulan (11 bulan lalu, tanpa data seeder). Form terkirim otomatis saat
    pilihan berubah (bukan klik), jadi penanda halaman lama dipasang manual seperti klik_lalu_tunggu_halaman_baru().
    """
    pilihan = Select(driver.find_element(By.NAME, "bulan"))
    teks = pilihan.options[-1].text
    driver.execute_script("window.__penandaHalamanLama = true;")
    pilihan.select_by_index(len(pilihan.options) - 1)
    tunggu(driver).until(halaman_baru_dimuat)
    return teks


def tunggu_file(path, detik=15):
    """Tunggu sampai Chrome selesai menulis file (file .crdownload hilang)."""
    batas = time.time() + detik
    while time.time() < batas:
        if path.exists() and not list(path.parent.glob("*.crdownload")):
            return True
        time.sleep(0.5)
    return False


# --- tes ------------------------------------------------------------------------------


def test_1_ringkasan_bulan_berjalan_tampil(driver_penghuni):
    d = driver_penghuni
    buka(d, "/beranda")

    # Menu sidebar "Laporan"
    tautan = d.find_element(By.CSS_SELECTOR, "aside a[href$='/laporan']")
    klik_lalu_tunggu_halaman_baru(d, tautan)
    assert d.title.startswith("Laporan Bulanan")

    pilihan = Select(d.find_element(By.NAME, "bulan"))
    assert pilihan.first_selected_option.text == PERIODE_INI
    assert PERIODE_INI in d.find_element(By.TAG_NAME, "main").text

    ringkasan = d.find_element(By.CSS_SELECTOR, "[data-ringkasan]").text
    for label in ["Total kWh", "Total biaya", "Bulan sebelumnya", "Perbandingan", "Jejak karbon", "Total pembelian token"]:
        assert label in ringkasan, f"'{label}' tidak ada di ringkasan"
    assert "kWh" in ringkasan and "Rp" in ringkasan and "kg CO₂" in ringkasan

    alat = d.find_elements(By.CSS_SELECTOR, "[data-alat-terboros] li")
    assert len(alat) == 3
    assert alat[0].text.startswith("1. ")
    assert tombol_unduh(d).is_enabled()


def test_2_unduh_pdf(driver_penghuni):
    d = driver_penghuni
    FOLDER_UNDUHAN.mkdir(parents=True, exist_ok=True)
    for lama in FOLDER_UNDUHAN.glob("*"):
        lama.unlink()
    # Atur folder unduhan Chrome lewat DevTools (conftest tidak diubah)
    d.execute_cdp_cmd("Browser.setDownloadBehavior", {"behavior": "allow", "downloadPath": str(FOLDER_UNDUHAN.resolve())})

    buka(d, HALAMAN)
    tombol_unduh(d).click()

    berkas = FOLDER_UNDUHAN / NAMA_FILE
    assert tunggu_file(berkas), f"{NAMA_FILE} tidak muncul di {FOLDER_UNDUHAN}"
    assert berkas.read_bytes()[:4] == b"%PDF"
    assert berkas.stat().st_size > 1000


def test_3_bulan_tanpa_data_tombol_nonaktif(driver_penghuni):
    """Alternatif A1: bulan tanpa data → pesan + tombol Unduh PDF nonaktif."""
    d = driver_penghuni
    buka(d, HALAMAN)

    periode = pilih_bulan_paling_lama(d)

    assert Select(d.find_element(By.NAME, "bulan")).first_selected_option.text == periode
    assert PESAN_KOSONG in d.find_element(By.CSS_SELECTOR, "[data-laporan-kosong]").text
    assert not tombol_unduh(d).is_enabled()
    assert not d.find_elements(By.CSS_SELECTOR, "[data-ringkasan]")


def test_4_url_unduh_bulan_tanpa_data_ditolak(driver_penghuni):
    """Alternatif A1: akses langsung URL unduh bulan tanpa data → kembali ke Laporan dengan pesan gagal."""
    d = driver_penghuni
    buka(d, HALAMAN)
    pilih_bulan_paling_lama(d)
    bulan = d.find_element(By.NAME, "bulan").get_attribute("value")

    buka(d, f"{HALAMAN}/unduh?bulan={bulan}")

    assert d.title.startswith("Laporan Bulanan")
    assert f"bulan={bulan}" in d.current_url
    pesan = tunggu(d).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='alert']"))).text
    assert "Belum ada data pemakaian di bulan ini, jadi laporan belum bisa diunduh." in pesan


def test_5_tamu_diarahkan_ke_login(driver):
    buka(driver, HALAMAN)

    assert "/masuk" in driver.current_url
