"""
PBI 28 — Kelola Jadwal Pemakaian Alat (penghuni). Skenario dari docs/pbi/PBI-28-jadwal-alat.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(penghuni1 punya alat "Kipas angin"), env WATTKOST_SANDI_UJI sudah di-set. Jumlah login di file ini: 1 (penghuni1).

Tes di file ini BERURUTAN (tambah → ubah → tabrakan → hapus) dan memakai satu browser yang sama.
Jadwal Kipas angin hari Senin dibersihkan LEWAT UI sebelum dan sesudah tes, jadi file ini bisa diulang
tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_28_jadwal_alat.py -v
"""

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import buka, tunggu

HALAMAN = "/jadwal-alat"
ALAT = "Kipas angin"
SENIN = "hari-1"  # id kartu hari Senin di halaman jadwal


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def baris_kipas_senin(driver):
    """Semua baris jadwal Kipas angin di kartu Senin (kosong kalau kartunya tidak ada)."""
    return driver.find_elements(By.XPATH, f"//*[@id='{SENIN}']//tr[td[normalize-space()='{ALAT}']]")


def isi_jam(driver, form, nama, jam):
    """Input type=time di Chrome bergantung locale saat diketik, jadi nilainya di-set lewat JS ("HH:MM")."""
    kolom = form.find_element(By.NAME, nama)
    driver.execute_script(
        "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles: true}));",
        kolom,
        jam,
    )


def isi_form(driver, form, mulai, selesai, alat=None, hari=None):
    if alat:
        Select(form.find_element(By.NAME, "alat_listrik_id")).select_by_visible_text(alat)
    if hari:
        Select(form.find_element(By.NAME, "hari")).select_by_visible_text(hari)
    isi_jam(driver, form, "jam_mulai", mulai)
    isi_jam(driver, form, "jam_selesai", selesai)


def buka_modal_tambah(driver):
    """Klik "+ Tambah Jadwal" lalu kembalikan elemen <form> di dalam modal."""
    driver.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']").click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    return driver.find_element(By.ID, "modal-tambah-form")


def klik_simpan(driver, form, modal_id):
    """Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=)."""
    driver.find_element(By.CSS_SELECTOR, f"button[form='{modal_id}-form']").click()
    tunggu(driver).until(EC.staleness_of(form))


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


def hapus_semua_kipas_senin(driver):
    """Bersih-bersih LEWAT UI: hapus setiap jadwal Kipas angin hari Senin + terima dialog confirm()."""
    buka(driver, HALAMAN)
    while baris := baris_kipas_senin(driver):
        tombol = baris[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
        tombol.click()
        tunggu(driver).until(EC.alert_is_present()).accept()
        tunggu(driver).until(EC.staleness_of(tombol))


@pytest.fixture(scope="module", autouse=True)
def bersihkan_jadwal(driver_penghuni):
    hapus_semua_kipas_senin(driver_penghuni)
    yield
    hapus_semua_kipas_senin(driver_penghuni)


# --- tes ------------------------------------------------------------------------------


def test_1_tambah_jadwal_dari_halaman_alat(driver_penghuni):
    d = driver_penghuni
    ringkasan_awal = " ".join(e.text for e in d.find_elements(By.ID, "ringkasan-mingguan"))

    # Alat Listrik → "Jadwal Alat"
    buka(d, "/alat-listrik")
    tautan = d.find_element(By.XPATH, "//a[normalize-space()='Jadwal Alat']")
    tautan.click()
    tunggu(d).until(EC.staleness_of(tautan))
    assert d.title.startswith("Jadwal Pemakaian Alat")

    form = buka_modal_tambah(d)
    isi_form(d, form, "20:00", "23:00", alat=ALAT, hari="Senin")
    klik_simpan(d, form, "modal-tambah")

    assert "Jadwal berhasil ditambahkan." in pesan_sukses(d)
    baris = baris_kipas_senin(d)
    assert len(baris) == 1
    assert "20:00–23:00" in baris[0].text
    assert "3 jam" in baris[0].text

    ringkasan = d.find_element(By.ID, "ringkasan-mingguan").text
    assert ALAT in ringkasan
    assert ringkasan != ringkasan_awal, "Ringkasan per minggu tidak berubah setelah jadwal ditambah"


def test_2_ubah_jadwal_jadi_dua_jam(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    tombol_ubah = baris_kipas_senin(d)[0].find_element(By.XPATH, ".//a[normalize-space()='Ubah']")
    tombol_ubah.click()
    tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = d.find_element(By.ID, "modal-ubah-form")
    assert form.find_element(By.NAME, "jam_mulai").get_attribute("value") == "20:00"

    isi_form(d, form, "20:00", "22:00")
    klik_simpan(d, form, "modal-ubah")

    assert "Jadwal berhasil diperbarui." in pesan_sukses(d)
    baris = baris_kipas_senin(d)
    assert "20:00–22:00" in baris[0].text
    assert "2 jam" in baris[0].text


def test_3_jadwal_bertabrakan_ditolak(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    form = buka_modal_tambah(d)
    isi_form(d, form, "21:00", "23:30", alat=ALAT, hari="Senin")
    klik_simpan(d, form, "modal-tambah")

    # Gagal validasi → modal tambah terbuka lagi berisi pesan error, jadwal tidak bertambah.
    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert "Jadwal bertabrakan dengan jadwal Kipas angin hari Senin 20:00–22:00." in modal.text
    assert not d.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert len(baris_kipas_senin(d)) == 1


def test_4_hapus_jadwal(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    tombol = baris_kipas_senin(d)[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
    tombol.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert "Yakin hapus jadwal Kipas angin hari Senin 20:00–22:00?" in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(EC.staleness_of(tombol))

    assert "Jadwal dihapus." in pesan_sukses(d)
    assert not baris_kipas_senin(d)
