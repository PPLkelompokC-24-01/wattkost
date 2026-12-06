"""
PBI 32 — Kelola Akun Saya. Skenario dari docs/pbi/PBI-32-akun-saya.md.

Syarat: server jalan (php artisan serve + npm run dev), DB sudah di-seed, env WATTKOST_SANDI_UJI sudah di-set
(minimal 8 karakter, karena dipakai juga untuk mendaftar akun uji).

Akun seeder TIDAK dipakai. Di awal file, akun uji baru didaftarkan lewat halaman /daftar dengan email unik
(uji-akun-<timestamp>@wattkost.test). Semua skenario memakai akun itu, dan akun itu juga yang dihapus di tes 4.
Jadi file ini bisa diulang tanpa migrate:fresh.

Jumlah POST /masuk di file ini: 2 (tes 3 login dengan sandi baru, tes 4 login akun terhapus). Daftar tidak
dihitung throttle login, karena setelah daftar pengguna langsung masuk.

Isi: 4 tes, BERURUTAN dengan browser yang sama (jangan dijalankan satu per satu dengan -k):
  1 ubah nama → nama di header berubah
  2 ganti sandi dengan sandi lama salah → error (alternatif A2)
  3 ganti sandi benar → sukses → keluar → login dengan sandi baru berhasil
  4 hapus akun → kembali ke /masuk dengan "Akunmu sudah dihapus." → login akun itu gagal (A3)

Jalankan:  pytest tests/selenium/test_pbi_32_akun_saya.py -v
"""

import time

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import buat_driver, buka, klik_lalu_tunggu_halaman_baru, login, sandi_uji, tunggu

HALAMAN = "/akun"
PATH_LOGIN = "/masuk"
NAMA_AWAL = "Akun Uji Selenium"
NAMA_BARU = "Akun Uji Diubah"
SANDI_SALAH = "bukan-sandi-yang-benar"

TOMBOL_KELUAR = (By.XPATH, "//button[normalize-space()='Keluar']")


# --- data akun uji (dibuat sekali untuk seluruh file) ----------------------------------


class AkunUji:
    def __init__(self):
        self.email = f"uji-akun-{int(time.time())}@wattkost.test"
        self.sandi = sandi_uji()
        # Sandi baru diturunkan dari sandi uji (bukan rahasia baru yang ditulis di skrip), pasti beda & >= 8 karakter
        self.sandi_baru = f"{self.sandi}-Baru1"


@pytest.fixture(scope="module")
def akun():
    return AkunUji()


@pytest.fixture(scope="module")
def driver_akun(akun):
    """Browser yang sudah login sebagai akun uji BARU hasil daftar lewat halaman /daftar."""
    d = buat_driver()
    try:
        buka(d, "/daftar")
        form = tunggu(d).until(EC.presence_of_element_located((By.CSS_SELECTOR, "form[action$='/daftar']")))
        form.find_element(By.NAME, "name").send_keys(NAMA_AWAL)
        form.find_element(By.NAME, "email").send_keys(akun.email)
        form.find_element(By.NAME, "password").send_keys(akun.sandi)
        form.find_element(By.NAME, "password_confirmation").send_keys(akun.sandi)
        klik_lalu_tunggu_halaman_baru(d, form.find_element(By.CSS_SELECTOR, "button[type='submit']"))

        if "/daftar" in d.current_url:
            pytest.fail(f"Daftar akun uji {akun.email} gagal. Cek pesan di halaman /daftar.", pytrace=False)
        yield d
    finally:
        d.quit()


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def form(driver, id_form):
    return tunggu(driver).until(EC.presence_of_element_located((By.ID, id_form)))


def isi(form_el, nama, nilai):
    kolom = form_el.find_element(By.NAME, nama)
    kolom.clear()
    kolom.send_keys(nilai)


def kirim(driver, form_el, konfirmasi=False):
    tombol = form_el.find_element(By.CSS_SELECTOR, "button[type='submit']")
    klik_lalu_tunggu_halaman_baru(driver, tombol, konfirmasi=konfirmasi)


def pesan_error_kolom(driver, nama):
    """Teks error merah di bawah kolom `nama` (komponen x-input), '' kalau tidak ada."""
    elemen = driver.find_elements(By.XPATH, f"//input[@name='{nama}']/ancestor::label//span[contains(@class,'text-coral')]")
    return elemen[0].text if elemen else ""


def teks_halaman(driver):
    return driver.find_element(By.TAG_NAME, "body").text


# --- skenario --------------------------------------------------------------------------


def test_1_ubah_nama_tampil_di_header(driver_akun, akun):
    buka(driver_akun, HALAMAN)
    f = form(driver_akun, "form-akun")
    assert f.find_element(By.NAME, "email").get_attribute("value") == akun.email

    isi(f, "name", NAMA_BARU)
    kirim(driver_akun, f)

    assert "Profil akun diperbarui." in teks_halaman(driver_akun)
    header = driver_akun.find_element(By.TAG_NAME, "header")
    assert NAMA_BARU in header.text


def test_2_sandi_lama_salah_ditolak(driver_akun):
    buka(driver_akun, HALAMAN)
    f = form(driver_akun, "form-sandi")
    isi(f, "sandi_lama", SANDI_SALAH)
    isi(f, "password", "SandiApaSaja123")
    isi(f, "password_confirmation", "SandiApaSaja123")
    kirim(driver_akun, f)

    assert HALAMAN in driver_akun.current_url
    assert pesan_error_kolom(driver_akun, "sandi_lama") == "Kata sandi lama salah."
    # sandi yang tadi diketik tidak boleh tertulis ulang di halaman
    assert form(driver_akun, "form-sandi").find_element(By.NAME, "sandi_lama").get_attribute("value") == ""


def test_3_ganti_sandi_lalu_login_dengan_sandi_baru(driver_akun, akun):
    buka(driver_akun, HALAMAN)
    f = form(driver_akun, "form-sandi")
    isi(f, "sandi_lama", akun.sandi)
    isi(f, "password", akun.sandi_baru)
    isi(f, "password_confirmation", akun.sandi_baru)
    kirim(driver_akun, f)

    assert "Kata sandi diganti." in teks_halaman(driver_akun)

    tombol_keluar = tunggu(driver_akun).until(EC.element_to_be_clickable(TOMBOL_KELUAR))
    klik_lalu_tunggu_halaman_baru(driver_akun, tombol_keluar)
    assert PATH_LOGIN in driver_akun.current_url

    login(driver_akun, akun.email, akun.sandi_baru)  # POST /masuk ke-1
    tunggu(driver_akun).until(lambda d: PATH_LOGIN not in d.current_url)
    assert PATH_LOGIN not in driver_akun.current_url


def test_4_hapus_akun_lalu_login_gagal(driver_akun, akun):
    buka(driver_akun, HALAMAN)
    f = form(driver_akun, "form-hapus-akun")
    isi(f, "password_hapus", akun.sandi_baru)
    kirim(driver_akun, f, konfirmasi=True)  # terima dialog "Yakin hapus akunmu?"

    assert PATH_LOGIN in driver_akun.current_url
    assert "Akunmu sudah dihapus." in teks_halaman(driver_akun)

    login(driver_akun, akun.email, akun.sandi_baru)  # POST /masuk ke-2
    assert PATH_LOGIN in driver_akun.current_url
    assert "Email atau kata sandi salah." in teks_halaman(driver_akun)
