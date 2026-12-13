"""
PBI 29 — Kelola Pengumuman (admin) + kartu Pengumuman di Dashboard penghuni.
Skenario dari docs/pbi/PBI-29-pengumuman.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(seeder tidak membuat pengumuman), env WATTKOST_SANDI_UJI sudah di-set, dan PBI 10 Dashboard
(route /dashboard) sudah ada di develop. Jumlah login di file ini: 2 (admin 1x, penghuni1 1x).

Isi: 6 tes, BERURUTAN (tambah → dashboard → ubah → tidak valid → hapus → 403) dengan browser yang sama.
Pengumuman uji ("Pemadaman Sabtu…") dibersihkan LEWAT UI sebelum dan sesudah tes, jadi file ini bisa
diulang tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_29_pengumuman.py -v
"""

from datetime import date, timedelta

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import buka, halaman_baru_dimuat, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN_ADMIN = "/admin/pengumuman"
HALAMAN_DASHBOARD = "/dashboard"
JUDUL = "Pemadaman Sabtu"
JUDUL_UBAH = "Pemadaman Sabtu (diundur)"
ISI = "Listrik padam pukul 09.00-12.00 untuk perawatan gardu."
PESAN_TANGGAL = "Tanggal tampil sampai tidak boleh sebelum tanggal tampil mulai."

HARI_INI = date.today()
BESOK = HARI_INI + timedelta(days=1)


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def baris_pengumuman(driver, judul):
    """Baris tabel admin yang judulnya persis `judul` (list kosong kalau tidak ada)."""
    return driver.find_elements(By.XPATH, f"//tr[@data-pengumuman][.//p[normalize-space()='{judul}']]")


def isi_tanggal(driver, form, nama, nilai):
    """Input type=date di Chrome bergantung locale saat diketik, jadi nilainya di-set lewat JS ("YYYY-MM-DD")."""
    kolom = form.find_element(By.NAME, nama)
    driver.execute_script(
        "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles: true}));",
        kolom,
        nilai.isoformat() if nilai else "",
    )


def isi_form(driver, form, judul=None, isi=None, mulai=None, sampai=None):
    if judul is not None:
        kolom = form.find_element(By.NAME, "judul")
        kolom.clear()
        kolom.send_keys(judul)
    if isi is not None:
        kolom = form.find_element(By.NAME, "isi")
        kolom.clear()
        kolom.send_keys(isi)
    if mulai is not None:
        isi_tanggal(driver, form, "tampil_mulai", mulai)
    if sampai is not None:
        isi_tanggal(driver, form, "tampil_sampai", sampai)


def buka_modal_tambah(driver):
    """Klik "+ Tambah Pengumuman" (tombol pertama, di kanan atas) lalu kembalikan elemen <form> di dalam modal."""
    driver.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']").click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    return driver.find_element(By.ID, "modal-tambah-form")


def klik_simpan(driver, modal_id):
    """Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=). Menyimpan memuat halaman baru."""
    klik_lalu_tunggu_halaman_baru(driver, driver.find_element(By.CSS_SELECTOR, f"button[form='{modal_id}-form']"))


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


def kartu_pengumuman(driver):
    """Kartu Pengumuman di Dashboard, atau None kalau tidak dirender."""
    kartu = driver.find_elements(By.CSS_SELECTOR, "[data-pengumuman-aktif]")
    return kartu[0] if kartu else None


def hapus_pengumuman_uji(driver):
    """Bersih-bersih LEWAT UI: hapus semua pengumuman uji + terima dialog confirm()."""
    buka(driver, HALAMAN_ADMIN)
    for judul in (JUDUL, JUDUL_UBAH):
        while baris := baris_pengumuman(driver, judul):
            tombol = baris[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
            klik_lalu_tunggu_halaman_baru(driver, tombol, konfirmasi=True)


@pytest.fixture(scope="module", autouse=True)
def bersihkan_pengumuman(driver_admin):
    hapus_pengumuman_uji(driver_admin)
    yield
    hapus_pengumuman_uji(driver_admin)


# --- tes ------------------------------------------------------------------------------


def test_1_admin_tambah_pengumuman_status_aktif(driver_admin):
    d = driver_admin
    buka(d, HALAMAN_ADMIN)
    assert d.title.startswith("Kelola Pengumuman")

    form = buka_modal_tambah(d)
    isi_form(d, form, judul=JUDUL, isi=ISI, mulai=HARI_INI, sampai=BESOK)
    klik_simpan(d, "modal-tambah")

    assert "Pengumuman berhasil ditambahkan." in pesan_sukses(d)
    baris = baris_pengumuman(d, JUDUL)
    assert len(baris) == 1
    assert "Aktif" in baris[0].text


def test_2_penghuni_melihat_pengumuman_di_dashboard(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN_DASHBOARD)

    kartu = kartu_pengumuman(d)
    assert kartu is not None, "Kartu Pengumuman tidak tampil di Dashboard"
    assert JUDUL in kartu.text
    assert ISI in kartu.text


def test_3_admin_ubah_pengumuman(driver_admin):
    d = driver_admin
    buka(d, HALAMAN_ADMIN)

    tautan = baris_pengumuman(d, JUDUL)[0].find_element(By.XPATH, ".//a[normalize-space()='Ubah']")
    klik_lalu_tunggu_halaman_baru(d, tautan)  # ?ubah=ID memuat halaman baru dengan modal ubah terbuka
    tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = d.find_element(By.ID, "modal-ubah-form")
    assert form.find_element(By.NAME, "tampil_mulai").get_attribute("value") == HARI_INI.isoformat()

    isi_form(d, form, judul=JUDUL_UBAH)
    klik_simpan(d, "modal-ubah")

    assert "Pengumuman berhasil diperbarui." in pesan_sukses(d)
    assert len(baris_pengumuman(d, JUDUL_UBAH)) == 1
    assert not baris_pengumuman(d, JUDUL)


def test_4_tampil_sampai_sebelum_mulai_ditolak(driver_admin):
    """Alternatif A1: tanggal tampil sampai sebelum tampil mulai → modal terbuka lagi berisi pesan error."""
    d = driver_admin
    buka(d, HALAMAN_ADMIN)
    jumlah_awal = len(d.find_elements(By.CSS_SELECTOR, "tr[data-pengumuman]"))

    form = buka_modal_tambah(d)
    isi_form(d, form, judul=JUDUL, isi=ISI, mulai=BESOK, sampai=HARI_INI)
    klik_simpan(d, "modal-tambah")

    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert PESAN_TANGGAL in modal.text
    assert modal.find_element(By.CSS_SELECTOR, "input[name='tampil_sampai'][aria-invalid='true']")
    assert not d.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert len(d.find_elements(By.CSS_SELECTOR, "tr[data-pengumuman]")) == jumlah_awal


def test_5_hapus_pengumuman_kartu_hilang_dari_dashboard(driver_admin, driver_penghuni):
    d = driver_admin
    buka(d, HALAMAN_ADMIN)

    tombol = baris_pengumuman(d, JUDUL_UBAH)[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
    # Sama dengan klik_lalu_tunggu_halaman_baru(..., konfirmasi=True), tapi teks dialog confirm() dicek dulu.
    d.execute_script("window.__penandaHalamanLama = true;")
    tombol.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert f'Yakin hapus pengumuman "{JUDUL_UBAH}"?' in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(halaman_baru_dimuat)

    assert "Pengumuman dihapus." in pesan_sukses(d)
    assert not baris_pengumuman(d, JUDUL_UBAH)

    # Alternatif A2: tidak ada pengumuman aktif → kartu tidak dirender di Dashboard penghuni
    buka(driver_penghuni, HALAMAN_DASHBOARD)
    assert kartu_pengumuman(driver_penghuni) is None, (
        "Kartu Pengumuman masih tampil. Pastikan tidak ada pengumuman aktif lain (php artisan migrate:fresh --seed)."
    )


def test_6_penghuni_ditolak_403(driver_penghuni):
    """Hak akses: penghuni membuka halaman kelola pengumuman → 403."""
    buka(driver_penghuni, HALAMAN_ADMIN)

    assert "Akses Ditolak" in driver_penghuni.title
    # .text mengikuti tampilan CSS (class `uppercase` → "ERROR 403"), jadi bandingkan dalam huruf kecil.
    teks = driver_penghuni.find_element(By.TAG_NAME, "body").text.lower()
    assert "error 403" in teks
