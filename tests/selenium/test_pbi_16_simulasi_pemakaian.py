"""
PBI 16 — Simulasi Hemat (penghuni). Skenario dari docs/pbi/PBI-16-simulasi-pemakaian.md.

Syarat: server jalan (php artisan serve + npm run dev), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 1 (penghuni1).

SEBAIKNYA jalankan `php artisan migrate:fresh --seed` dulu sebelum tes.
PemakaianHarianSeeder mengisi catatan 30 hari terakhir RELATIF terhadap hari seeding (bukan tanggal tetap),
jadi bulan yang punya catatan "Kipas angin" bergantung kapan seeder terakhir dijalankan. Tes ini mencari
sendiri bulan yang punya data: bulan ini dulu, kalau muncul pesan "belum punya catatan" (A2) coba bulan lalu.
Kalau dua-duanya kosong (seeding sudah lebih dari ±1 bulan lalu), tes gagal dengan pesan jelas.

Simulasi tidak menyimpan data apa pun, jadi tidak ada yang perlu dibersihkan dan file ini bisa diulang.
Tombol "Coba Simulasi" di halaman Rekomendasi dibuat Tata (PBI 12); tes ini membuka /simulasi-hemat langsung.

Jalankan:  pytest tests/selenium/test_pbi_16_simulasi_pemakaian.py -v
"""

from datetime import date, timedelta

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import buka, tunggu

HALAMAN = "/simulasi-hemat"
ALAT = "Kipas angin"  # teks pilihan: "Kipas angin (45 W)"
PESAN_TANPA_CATATAN = "pesan-tanpa-catatan"  # id pesan A2

PESAN_SEEDER_LAMA = """
Kipas angin milik penghuni1 tidak punya catatan pemakaian di bulan ini ({ini}) maupun bulan lalu ({lalu}).
PemakaianHarianSeeder mengisi 30 hari terakhir relatif terhadap hari seeding, jadi kemungkinan seeder
sudah lama tidak dijalankan. Jalankan ulang:

  php artisan migrate:fresh --seed

lalu ulangi pytest.
"""


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def bulan_ini_dan_lalu() -> tuple[str, str]:
    """("2026-12", "2026-11") dari tanggal laptop (server & browser di laptop yang sama)."""
    awal_bulan = date.today().replace(day=1)
    return awal_bulan.strftime("%Y-%m"), (awal_bulan - timedelta(days=1)).strftime("%Y-%m")


def pilih_alat(form, nama):
    """Pilih opsi yang teksnya diawali nama alat (daya di belakangnya, mis. "Kipas angin (45 W)")."""
    pilihan = Select(form.find_element(By.NAME, "alat"))
    for opsi in pilihan.options:
        if opsi.text.strip().startswith(f"{nama} ("):
            pilihan.select_by_value(opsi.get_attribute("value"))
            return
    pytest.fail(f'Alat "{nama}" tidak ada di pilihan. Pastikan DB sudah `php artisan migrate:fresh --seed`.')


def hitung(driver, nama_alat, kurangi_jam, bulan=None):
    """Buka halaman (opsional ?bulan=), pilih alat, ketik pengurangan jam, klik Hitung, tunggu hasil dimuat."""
    buka(driver, f"{HALAMAN}?bulan={bulan}" if bulan else HALAMAN)
    form = tunggu(driver).until(EC.presence_of_element_located((By.CSS_SELECTOR, "#kartu-parameter form")))

    pilih_alat(form, nama_alat)
    kolom = form.find_element(By.NAME, "kurangi_jam")
    kolom.clear()
    kolom.send_keys(str(kurangi_jam))

    form.find_element(By.XPATH, ".//button[normalize-space()='Hitung']").click()
    tunggu(driver).until(EC.staleness_of(form))


def ada_pesan_tanpa_catatan(driver):
    return bool(driver.find_elements(By.ID, PESAN_TANPA_CATATAN))


@pytest.fixture(scope="module")
def bulan_berdata(driver_penghuni):
    """Bulan (YYYY-MM) yang punya catatan Kipas angin: bulan ini, kalau tidak ada → bulan lalu."""
    ini, lalu = bulan_ini_dan_lalu()
    for bulan in (ini, lalu):
        hitung(driver_penghuni, ALAT, 2, bulan)
        if not ada_pesan_tanpa_catatan(driver_penghuni):
            return bulan
    pytest.fail(PESAN_SEEDER_LAMA.format(ini=ini, lalu=lalu), pytrace=False)


# --- tes ------------------------------------------------------------------------------


def test_1_hitung_simulasi_kipas_kurangi_dua_jam(driver_penghuni, bulan_berdata):
    d = driver_penghuni
    hitung(d, ALAT, 2, bulan_berdata)

    assert d.title.startswith("Simulasi Hemat")
    assert not ada_pesan_tanpa_catatan(d)

    sebelum = tunggu(d).until(EC.visibility_of_element_located((By.ID, "kartu-sebelum"))).text
    sesudah = d.find_element(By.ID, "kartu-sesudah").text
    hemat = d.find_element(By.ID, "kartu-hemat").text

    for nama, teks in (("Sebelum", sebelum), ("Sesudah", sesudah)):
        assert "kWh" in teks, f"Kartu {nama} tidak menampilkan kWh: {teks!r}"
        assert "Rp" in teks, f"Kartu {nama} tidak menampilkan biaya: {teks!r}"

    assert "Potensi Hemat" in hemat
    assert "kWh" in hemat and "Rp" in hemat, f"Kartu Potensi Hemat tidak lengkap: {hemat!r}"
    # Rata jam Kipas angin di seeder ≥ 7 jam, jadi kurangi 2 jam pasti ada yang dihemat
    assert "0,00 kWh" not in hemat, f"Potensi hemat 0 padahal jam dikurangi 2: {hemat!r}"

    # Alat & pengurangan jam tetap terisi di form setelah Hitung
    form = d.find_element(By.CSS_SELECTOR, "#kartu-parameter form")
    assert Select(form.find_element(By.NAME, "alat")).first_selected_option.text.strip().startswith(ALAT)
    assert form.find_element(By.NAME, "kurangi_jam").get_attribute("value") == "2"


def test_2_kurangi_25_jam_ditolak(driver_penghuni):
    d = driver_penghuni
    hitung(d, ALAT, 25)

    # Form memakai novalidate, jadi nilai 25 sampai ke server dan ditolak validasi Laravel
    pesan = tunggu(d).until(
        EC.visibility_of_element_located(
            (By.XPATH, "//*[normalize-space()='Pengurangan jam harus antara 0 sampai 24 jam.']")
        )
    )
    assert pesan.is_displayed()
    assert not d.find_elements(By.ID, "kartu-hemat"), "Hasil simulasi tidak boleh tampil saat input ditolak"
    assert d.find_element(By.NAME, "kurangi_jam").get_attribute("value") == "25"
