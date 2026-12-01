"""
PBI 27 — Kelola Teman Patungan (penghuni). Skenario dari docs/pbi/PBI-27-anggota-patungan.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`,
env WATTKOST_SANDI_UJI sudah di-set. Jumlah login di file ini: 1 (penghuni1; tes tamu tanpa login).

Halaman dibuka langsung lewat URL /patungan/anggota, karena tombol "Teman Patungan" di halaman
Patungan Token baru dipasang di PBI 19.

Tes 2–6 BERURUTAN (tambah → kosong → dobel → ubah → hapus) dan memakai satu browser yang sama;
jalankan file utuh. Nama teman dibuat unik ("Alya Uji <jam>") dan semua teman "Alya Uji ..." dibersihkan
LEWAT UI sebelum dan sesudah tes, jadi file ini bisa diulang tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_27_anggota_patungan.py -v
"""

from datetime import datetime

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import buka, halaman_baru_dimuat, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN = "/patungan/anggota"
AWALAN = "Alya Uji"
NAMA = f"{AWALAN} {datetime.now():%H%M%S}"
PESAN_DOBEL = "Nama ini sudah ada di daftar teman patunganmu."


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def baris_teman(driver, nama=NAMA):
    """Baris tabel yang sel pertamanya persis `nama` (kosong kalau tidak ada)."""
    return driver.find_elements(By.XPATH, f"//tr[td[1][normalize-space()='{nama}']]")


def buka_modal_tambah(driver):
    """Klik "+ Tambah Teman" (tombol di header) lalu kembalikan elemen <form> di dalam modal."""
    driver.find_elements(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']")[0].click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    return driver.find_element(By.ID, "modal-tambah-form")


def isi(form, nama_kolom, nilai):
    kolom = form.find_element(By.NAME, nama_kolom)
    kolom.clear()
    kolom.send_keys(nilai)


def tombol_simpan(driver, modal_id):
    """Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=)."""
    return driver.find_element(By.CSS_SELECTOR, f"button[form='{modal_id}-form']")


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


def hapus_semua_teman_uji(driver):
    """Bersih-bersih LEWAT UI: hapus setiap teman berawalan "Alya Uji" + terima dialog confirm()."""
    buka(driver, HALAMAN)
    xpath = f"//tr[td[1][starts-with(normalize-space(), '{AWALAN}')]]"
    while baris := driver.find_elements(By.XPATH, xpath):
        tombol = baris[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
        klik_lalu_tunggu_halaman_baru(driver, tombol, konfirmasi=True)


@pytest.fixture(scope="module")
def penghuni(driver_penghuni):
    hapus_semua_teman_uji(driver_penghuni)
    yield driver_penghuni
    hapus_semua_teman_uji(driver_penghuni)


# --- tes ------------------------------------------------------------------------------


def test_1_tamu_diarahkan_ke_login(driver):
    buka(driver, HALAMAN)

    tunggu(driver).until(EC.url_contains("/masuk"))
    assert driver.find_elements(By.CSS_SELECTOR, "form[action$='/masuk']")


def test_2_tambah_teman_valid(penghuni):
    d = penghuni
    buka(d, HALAMAN)
    assert d.title.startswith("Teman Patungan")

    form = buka_modal_tambah(d)
    isi(form, "nama", NAMA)
    isi(form, "kamar", "A02")
    klik_lalu_tunggu_halaman_baru(d, tombol_simpan(d, "modal-tambah"))

    assert "Teman patungan berhasil ditambahkan." in pesan_sukses(d)
    baris = baris_teman(d)
    assert len(baris) == 1
    assert "A02" in baris[0].text
    assert "0 kali" in baris[0].text


def test_3_nama_kosong_ditolak(penghuni):
    d = penghuni
    buka(d, HALAMAN)
    jumlah_baris_awal = len(d.find_elements(By.CSS_SELECTOR, "tbody tr"))

    # a) Browser menahan form karena kolom nama `required` (validasi HTML5): tidak ada halaman baru.
    form = buka_modal_tambah(d)
    isi(form, "kamar", "B01")
    tombol_simpan(d, "modal-tambah").click()
    kolom_nama = form.find_element(By.NAME, "nama")
    assert d.execute_script("return arguments[0].validationMessage;", kolom_nama) != ""
    assert d.find_element(By.ID, "modal-tambah").is_displayed()

    # b) Validasi server: atribut `required` dibuang lewat JS supaya form tetap terkirim dengan nama kosong.
    d.execute_script("arguments[0].removeAttribute('required');", kolom_nama)
    klik_lalu_tunggu_halaman_baru(d, tombol_simpan(d, "modal-tambah"))

    # Gagal validasi → modal tambah terbuka lagi, kolom nama ditandai error, tidak ada pesan sukses.
    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert modal.find_elements(By.CSS_SELECTOR, "input[name='nama'][aria-invalid='true']")
    assert not d.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert len(d.find_elements(By.CSS_SELECTOR, "tbody tr")) == jumlah_baris_awal


def test_4_nama_dobel_ditolak(penghuni):
    d = penghuni
    buka(d, HALAMAN)

    form = buka_modal_tambah(d)
    isi(form, "nama", NAMA)
    isi(form, "kamar", "B01")
    klik_lalu_tunggu_halaman_baru(d, tombol_simpan(d, "modal-tambah"))

    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert PESAN_DOBEL in modal.text
    assert not d.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert len(baris_teman(d)) == 1


def test_5_ubah_kamar_teman(penghuni):
    d = penghuni
    buka(d, HALAMAN)

    tombol_ubah = baris_teman(d)[0].find_element(By.XPATH, ".//a[normalize-space()='Ubah']")
    klik_lalu_tunggu_halaman_baru(d, tombol_ubah)  # link ke ?ubah={id}, modal ubah terbuka otomatis
    tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = d.find_element(By.ID, "modal-ubah-form")
    assert form.find_element(By.NAME, "nama").get_attribute("value") == NAMA
    assert form.find_element(By.NAME, "kamar").get_attribute("value") == "A02"

    isi(form, "kamar", "A05")
    klik_lalu_tunggu_halaman_baru(d, tombol_simpan(d, "modal-ubah"))

    assert "Teman patungan berhasil diperbarui." in pesan_sukses(d)
    baris = baris_teman(d)
    assert len(baris) == 1
    assert "A05" in baris[0].text


def test_6_hapus_teman_dengan_konfirmasi(penghuni):
    d = penghuni
    buka(d, HALAMAN)

    tombol = baris_teman(d)[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
    # Sama seperti klik_lalu_tunggu_halaman_baru(..., konfirmasi=True), tetapi teks dialog confirm() ikut dicek.
    d.execute_script("window.__penandaHalamanLama = true;")
    tombol.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert f"Yakin hapus {NAMA} dari daftar teman patungan?" in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(halaman_baru_dimuat)

    assert "Teman patungan dihapus." in pesan_sukses(d)
    assert not baris_teman(d)
