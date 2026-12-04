"""
PBI 26 — Kelola Golongan Tarif PLN (admin). Skenario dari docs/pbi/PBI-26-golongan-tarif.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(6 golongan dari GolonganTarifSeeder; penghuni1 memakai "R-1/TR 1.300 VA"), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 2 (admin 1x, penghuni1 1x).

Isi: 6 tes, BERURUTAN dengan browser yang sama:
  1 tambah "Uji 7.700 VA" → 2 ubah tarif jadi 1700 → 3 nama dobel ditolak (alternatif A1)
  → 4 hapus golongan terpakai ditolak (A2) → 5 hapus "Uji 7.700 VA" berhasil → 6 dropdown Profil Kost penghuni1
  (+ 1 tes penghuni ditolak 403).
Golongan uji dibersihkan LEWAT UI sebelum dan sesudah tes, jadi file ini bisa diulang tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_26_golongan_tarif.py -v
"""

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import buka, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN = "/admin/golongan-tarif"
HALAMAN_PROFIL = "/profil-kost"
NAMA_UJI = "Uji 7.700 VA"
GOLONGAN_TERPAKAI = "R-1/TR 1.300 VA"  # dipakai penghuni1 (ProfilKostSeeder)
GOLONGAN_SEEDER = [
    "R-1/TR 450 VA (subsidi)",
    "R-1/TR 900 VA (subsidi)",
    "R-1/TR 900 VA-RTM",
    "R-1/TR 1.300 VA",
    "R-1/TR 2.200 VA",
    "R-2/TR 3.500–5.500 VA",
]


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def baris_golongan(driver, nama):
    """Baris tabel yang kolom pertamanya persis `nama` (list kosong kalau tidak ada)."""
    return driver.find_elements(By.XPATH, f"//tr[td[1][normalize-space()='{nama}']]")


def isi_angka(driver, form, nama, nilai):
    """Input type=number: nilai di-set lewat JS supaya tidak bergantung locale Chrome (titik vs koma desimal)."""
    kolom = form.find_element(By.NAME, nama)
    driver.execute_script(
        "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles: true}));",
        kolom,
        nilai,
    )


def isi_form(driver, form, nama=None, daya=None, tarif=None):
    if nama is not None:
        kolom = form.find_element(By.NAME, "nama")
        kolom.clear()
        kolom.send_keys(nama)
    if daya is not None:
        isi_angka(driver, form, "daya_va", daya)
    if tarif is not None:
        isi_angka(driver, form, "tarif_per_kwh", tarif)


def buka_modal_tambah(driver):
    """Klik "+ Tambah Golongan" lalu kembalikan elemen <form> di dalam modal."""
    driver.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']").click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    return driver.find_element(By.ID, "modal-tambah-form")


def klik_simpan(driver, modal_id):
    """Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=)."""
    klik_lalu_tunggu_halaman_baru(driver, driver.find_element(By.CSS_SELECTOR, f"button[form='{modal_id}-form']"))


def klik_hapus(driver, nama):
    tombol = baris_golongan(driver, nama)[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
    klik_lalu_tunggu_halaman_baru(driver, tombol, konfirmasi=True)  # terima dialog confirm() dulu


def pesan(driver, role):
    """role='status' → pesan sukses, role='alert' → pesan gagal (flash di layout)."""
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, f"[role='{role}']"))).text


def hapus_golongan_uji(driver):
    """Bersih-bersih LEWAT UI: hapus golongan uji kalau masih ada (mis. sisa jalan sebelumnya yang gagal)."""
    buka(driver, HALAMAN)
    while baris_golongan(driver, NAMA_UJI):
        klik_hapus(driver, NAMA_UJI)


@pytest.fixture(scope="module", autouse=True)
def bersihkan_golongan_uji(driver_admin):
    hapus_golongan_uji(driver_admin)
    yield
    hapus_golongan_uji(driver_admin)


# --- tes ------------------------------------------------------------------------------


def test_1_admin_tambah_golongan(driver_admin):
    d = driver_admin
    buka(d, HALAMAN)
    assert d.title.startswith("Golongan Tarif")

    form = buka_modal_tambah(d)
    isi_form(d, form, nama=NAMA_UJI, daya="7700", tarif="1699.53")
    klik_simpan(d, "modal-tambah")

    assert "Golongan tarif berhasil ditambahkan." in pesan(d, "status")
    baris = baris_golongan(d, NAMA_UJI)
    assert len(baris) == 1
    assert "7.700 VA" in baris[0].text
    assert "Rp1.699,53" in baris[0].text


def test_2_admin_ubah_tarif(driver_admin):
    d = driver_admin
    buka(d, HALAMAN)

    tautan = baris_golongan(d, NAMA_UJI)[0].find_element(By.XPATH, ".//a[normalize-space()='Edit']")
    klik_lalu_tunggu_halaman_baru(d, tautan)  # Edit = tautan ke ?ubah={id}, modal ubah langsung terbuka
    tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = d.find_element(By.ID, "modal-ubah-form")
    assert form.find_element(By.NAME, "nama").get_attribute("value") == NAMA_UJI

    isi_form(d, form, tarif="1700")
    klik_simpan(d, "modal-ubah")

    assert "Golongan tarif berhasil diperbarui." in pesan(d, "status")
    assert "Rp1.700,00" in baris_golongan(d, NAMA_UJI)[0].text


def test_3_nama_dobel_ditolak(driver_admin):
    """Alternatif A1: nama golongan sudah ada → modal tambah terbuka lagi berisi pesan error."""
    d = driver_admin
    buka(d, HALAMAN)
    jumlah_awal = len(d.find_elements(By.CSS_SELECTOR, "table tbody tr"))

    form = buka_modal_tambah(d)
    isi_form(d, form, nama=NAMA_UJI, daya="7700", tarif="1699.53")
    klik_simpan(d, "modal-tambah")

    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert "nama golongan sudah digunakan." in modal.text
    assert modal.find_element(By.CSS_SELECTOR, "input[name='nama'][aria-invalid='true']")
    assert len(d.find_elements(By.CSS_SELECTOR, "table tbody tr")) == jumlah_awal


def test_4_hapus_golongan_terpakai_ditolak(driver_admin):
    """Alternatif A2: golongan yang dipakai penghuni tidak bisa dihapus."""
    d = driver_admin
    buka(d, HALAMAN)

    klik_hapus(d, GOLONGAN_TERPAKAI)

    teks = pesan(d, "alert")
    assert "Golongan ini dipakai" in teks
    assert "tidak bisa dihapus." in teks
    assert len(baris_golongan(d, GOLONGAN_TERPAKAI)) == 1


def test_5_hapus_golongan_uji_berhasil(driver_admin):
    d = driver_admin
    buka(d, HALAMAN)

    klik_hapus(d, NAMA_UJI)

    assert "Golongan tarif berhasil dihapus." in pesan(d, "status")
    assert not baris_golongan(d, NAMA_UJI)


def test_6_dropdown_profil_kost_berisi_daftar_dari_tabel(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN_PROFIL)

    pilihan = Select(d.find_element(By.NAME, "golongan_tarif"))
    teks_opsi = [opsi.text.strip() for opsi in pilihan.options if opsi.get_attribute("value")]

    assert teks_opsi == GOLONGAN_SEEDER  # urut daya, sama seperti tabel admin
    assert NAMA_UJI not in teks_opsi     # sudah dihapus di tes 5
    assert pilihan.first_selected_option.text.strip() == GOLONGAN_TERPAKAI


def test_penghuni_ditolak_403(driver_penghuni):
    buka(driver_penghuni, HALAMAN)

    assert "Akses Ditolak" in driver_penghuni.title
    # .text mengikuti tampilan CSS (class `uppercase` → "ERROR 403"), jadi bandingkan dalam huruf kecil.
    assert "error 403" in driver_penghuni.find_element(By.TAG_NAME, "body").text.lower()
