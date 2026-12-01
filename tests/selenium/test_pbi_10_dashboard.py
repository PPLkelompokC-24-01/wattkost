"""
PBI 10 — Dashboard Pemakaian (penghuni). Skenario dari docs/pbi/PBI-10-dashboard.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`,
env WATTKOST_SANDI_UJI sudah di-set. Jumlah login di file ini: 2 (penghuni1 1x, penghuni2 1x).

Data dari seeder:
- penghuni1: catatan pemakaian 30 hari terakhir (dihitung dari tanggal seeding) + profil kost bertarif.
  Kalau seeding dilakukan bulan lalu, bulan berjalan bisa kosong → ulangi `php artisan migrate:fresh --seed`.
- penghuni2: tanpa pemakaian dan tanpa profil kost (UC-10 A1 + A2).

File ini hanya MEMBACA data (tidak menambah/menghapus), jadi boleh diulang dan boleh dijalankan per tes.

Jalankan:  pytest tests/selenium/test_pbi_10_dashboard.py -v
"""

import re

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import EMAIL_PENGHUNI2, buka, login, sandi_uji, tunggu

HALAMAN = "/dashboard"
KARTU = ["total", "rata", "biaya", "penghematan"]


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def kartu(driver, nama):
    return driver.find_element(By.CSS_SELECTOR, f"[data-kartu='{nama}']")


def nilai_kartu(driver, nama):
    """Teks angka besar di kartu (baris ke-2 isi kartu, sesudah label)."""
    return kartu(driver, nama).find_element(By.CSS_SELECTOR, "div.font-meter").text.strip()


def label_rincian(driver):
    """Kolom pertama (Periode) tiap baris tabel Rincian, terbaru di atas."""
    return [b.find_element(By.TAG_NAME, "td").text.strip() for b in driver.find_elements(By.CSS_SELECTOR, "tr[data-baris-rincian]")]


def klik_tab(driver, teks):
    tab = driver.find_element(By.XPATH, f"//*[@data-tren]//nav/a[normalize-space()='{teks}']")
    tab.click()
    tunggu(driver).until(EC.staleness_of(tab))


@pytest.fixture
def driver_penghuni2(driver):
    """Browser baru, login sebagai penghuni2 (tanpa data & tanpa profil)."""
    login(driver, EMAIL_PENGHUNI2, sandi_uji())
    tunggu(driver).until(lambda d: "/masuk" not in d.current_url)
    return driver


# --- tes ------------------------------------------------------------------------------


def test_1_menu_dashboard_menampilkan_4_kartu_berisi_angka(driver_penghuni):
    d = driver_penghuni
    buka(d, "/beranda")

    menu = d.find_element(By.XPATH, "//*[@id='sidebar']//a[normalize-space()='Dashboard']")
    menu.click()
    tunggu(d).until(EC.staleness_of(menu))
    assert d.current_url.rstrip("/").endswith(HALAMAN)
    assert d.title.startswith("Dashboard")

    for nama in KARTU:
        assert kartu(d, nama).is_displayed(), f"Kartu {nama} tidak tampil"
    assert re.fullmatch(r"\d[\d.]*,\d{2} kWh", nilai_kartu(d, "total")), nilai_kartu(d, "total")
    assert nilai_kartu(d, "total") != "0,00 kWh", "Total kWh 0 — DB sudah di-seed bulan ini?"
    assert re.fullmatch(r"\d[\d.]*,\d{2} kWh", nilai_kartu(d, "rata"))
    assert re.fullmatch(r"Rp\d[\d.]*", nilai_kartu(d, "biaya")), nilai_kartu(d, "biaya")
    assert "Perkiraan 1 bulan" in kartu(d, "biaya").text
    assert re.fullmatch(r"(Hemat|Naik) \d+,\d%|0%|—", nilai_kartu(d, "penghematan")), nilai_kartu(d, "penghematan")

    # Tren harian (default): 14 baris, format "02 Okt"
    labels = label_rincian(d)
    assert len(labels) == 14
    assert all(re.fullmatch(r"\d{2} \w{3}", label) for label in labels), labels


def test_2_tab_mingguan_dan_bulanan_mengganti_periode(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    klik_tab(d, "Mingguan")
    assert "tren=mingguan" in d.current_url
    labels = label_rincian(d)
    assert len(labels) == 8
    assert all(re.fullmatch(r"\d{2} \w{3} – \d{2} \w{3}", label) for label in labels), labels
    assert d.find_element(By.XPATH, "//th[normalize-space()='Minggu']")

    klik_tab(d, "Bulanan")
    assert "tren=bulanan" in d.current_url
    labels = label_rincian(d)
    assert len(labels) == 6
    assert all(re.fullmatch(r"\w{3} \d{4}", label) for label in labels), labels
    assert d.find_element(By.XPATH, "//th[normalize-space()='Bulan']")


def test_3_klik_kartu_estimasi_biaya(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    k = kartu(d, "biaya")
    k.click()
    tunggu(d).until(EC.staleness_of(k))
    assert "/estimasi-biaya" in d.current_url


def test_4_penghuni2_tanpa_data_dan_tanpa_tarif(driver_penghuni2):
    """Alternatif A1 (empty state) + A2 (kartu biaya "—")."""
    d = driver_penghuni2
    buka(d, HALAMAN)

    assert "Catat pemakaian harian dulu" in d.find_element(By.CSS_SELECTOR, "[data-empty-dashboard]").text
    assert not d.find_elements(By.CSS_SELECTOR, "tr[data-baris-rincian]")
    assert nilai_kartu(d, "total") == "0,00 kWh"
    assert nilai_kartu(d, "biaya") == "—"
    assert "Isi tarif di Profil Kost" in kartu(d, "biaya").text
    assert kartu(d, "biaya").get_attribute("href").rstrip("/").endswith("/profil-kost")
