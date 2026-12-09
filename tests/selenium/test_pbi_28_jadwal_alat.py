"""
PBI 28 — Kelola Jadwal Pemakaian Alat (penghuni). Skenario dari docs/pbi/PBI-28-jadwal-alat.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(penghuni1 punya alat "Kipas angin", penghuni2 ada di UserSeeder), env WATTKOST_SANDI_UJI sudah di-set.

10 tes di file ini BERURUTAN dan memakai satu browser yang sama (fixture `driver_penghuni`):
  1 tambah → 2 ubah → 3 tabrakan → 4 bersambung → 5 ringkasan → 6 jam terbalik → 7 form kosong
  → 8 data penghuni lain (404) → 9 hapus → 10 tamu diarahkan ke login.
Jangan menjalankan satu tes saja (-k): tes berikutnya bergantung pada data tes sebelumnya.

Jadwal Kipas angin hari Senin & Selasa dihapus LEWAT UI sebelum dan sesudah tes, jadi file ini bisa diulang
tanpa migrate:fresh. Angka ringkasan (tes 5) mengandaikan Kipas angin penghuni1 tidak punya jadwal di hari lain.

Jumlah login di file ini: 4 (penghuni1 → penghuni2 → penghuni1 → penghuni1 lagi untuk bersih-bersih akhir).
Batas login 5x per menit per IP, jadi tunggu ±1 menit sebelum mengulang file ini.

Jalankan:  pytest tests/selenium/test_pbi_28_jadwal_alat.py -v
"""

import re

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import EMAIL_PENGHUNI, EMAIL_PENGHUNI2, buka, login, sandi_uji, tunggu

HALAMAN = "/jadwal-alat"
ALAT = "Kipas angin"
KARTU_HARI = {"Senin": "hari-1", "Selasa": "hari-2"}  # id kartu hari di halaman jadwal

# id jadwal milik penghuni1, dicatat di tes 8 (dibaca dari tautan Ubah)
data_uji = {}


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def baris_kipas(driver, hari="Senin"):
    """Semua baris jadwal Kipas angin di kartu hari itu (kosong kalau kartunya tidak ada)."""
    return driver.find_elements(By.XPATH, f"//*[@id='{KARTU_HARI[hari]}']//tr[td[normalize-space()='{ALAT}']]")


def baris_kipas_jam(driver, rentang, hari="Senin"):
    """Satu baris Kipas angin dengan rentang jam tertentu, mis. "20:00–22:00"."""
    cocok = [b for b in baris_kipas(driver, hari) if rentang in b.text]
    assert cocok, f"Baris {ALAT} {hari} {rentang} tidak ditemukan"
    return cocok[0]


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


def tambah_jadwal(driver, hari, mulai, selesai):
    """Buka halaman, isi modal tambah untuk Kipas angin, lalu klik Simpan dan tunggu halaman dimuat ulang."""
    buka(driver, HALAMAN)
    form = buka_modal_tambah(driver)
    isi_form(driver, form, mulai, selesai, alat=ALAT, hari=hari)
    klik_simpan(driver, form, "modal-tambah")


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


def modal_tambah_gagal(driver):
    """Setelah gagal validasi, modal tambah terbuka lagi berisi pesan error. Tidak ada pesan sukses."""
    modal = tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert not driver.find_elements(By.CSS_SELECTOR, "[role='status']")
    return modal


def keluar(driver):
    """Klik tombol "Keluar" di sidebar (form POST /keluar) lalu tunggu halaman berikutnya."""
    tombol = driver.find_element(By.CSS_SELECTOR, "form[action$='/keluar'] button[type='submit']")
    tombol.click()
    tunggu(driver).until(EC.staleness_of(tombol))


def masuk_sebagai(driver, email):
    """Login lewat form /masuk (helper conftest), sandi dari env WATTKOST_SANDI_UJI, lalu pastikan berhasil."""
    login(driver, email, sandi_uji())
    tunggu(driver).until(lambda d: "/masuk" not in d.current_url)


def pastikan_login_penghuni1(driver):
    """Dipakai bersih-bersih: kalau sesi sudah keluar (tes 10), login lagi sebagai penghuni1."""
    buka(driver, HALAMAN)
    if "/masuk" in driver.current_url:
        masuk_sebagai(driver, EMAIL_PENGHUNI)
        buka(driver, HALAMAN)


def hapus_semua_kipas_senin_selasa(driver):
    """Bersih-bersih LEWAT UI: hapus setiap jadwal Kipas angin hari Senin & Selasa + terima dialog confirm()."""
    pastikan_login_penghuni1(driver)
    for hari in KARTU_HARI:
        while baris := baris_kipas(driver, hari):
            tombol = baris[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
            tombol.click()
            tunggu(driver).until(EC.alert_is_present()).accept()
            tunggu(driver).until(EC.staleness_of(tombol))


@pytest.fixture(scope="module", autouse=True)
def bersihkan_jadwal(driver_penghuni):
    hapus_semua_kipas_senin_selasa(driver_penghuni)
    yield
    hapus_semua_kipas_senin_selasa(driver_penghuni)


# --- tes ------------------------------------------------------------------------------


def test_01_tambah_jadwal_dari_halaman_alat(driver_penghuni):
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
    baris = baris_kipas(d)
    assert len(baris) == 1
    assert "20:00–23:00" in baris[0].text
    assert "3 jam" in baris[0].text

    ringkasan = d.find_element(By.ID, "ringkasan-mingguan").text
    assert ALAT in ringkasan
    assert ringkasan != ringkasan_awal, "Ringkasan per minggu tidak berubah setelah jadwal ditambah"


def test_02_ubah_jadwal_jadi_dua_jam(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    tombol_ubah = baris_kipas_jam(d, "20:00–23:00").find_element(By.XPATH, ".//a[normalize-space()='Ubah']")
    tombol_ubah.click()
    tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = d.find_element(By.ID, "modal-ubah-form")
    assert form.find_element(By.NAME, "jam_mulai").get_attribute("value") == "20:00"

    isi_form(d, form, "20:00", "22:00")
    klik_simpan(d, form, "modal-ubah")

    assert "Jadwal berhasil diperbarui." in pesan_sukses(d)
    baris = baris_kipas_jam(d, "20:00–22:00")
    assert "2 jam" in baris.text


def test_03_jadwal_bertabrakan_ditolak(driver_penghuni):
    d = driver_penghuni
    tambah_jadwal(d, "Senin", "21:00", "23:30")

    modal = modal_tambah_gagal(d)
    assert "Jadwal bertabrakan dengan jadwal Kipas angin hari Senin 20:00–22:00." in modal.text
    assert len(baris_kipas(d)) == 1


def test_04_jadwal_bersambung_tersimpan(driver_penghuni):
    # 22:00–23:30 menyambung tepat setelah 20:00–22:00 → boleh (tidak dianggap bertabrakan)
    d = driver_penghuni
    tambah_jadwal(d, "Senin", "22:00", "23:30")

    assert "Jadwal berhasil ditambahkan." in pesan_sukses(d)
    baris = baris_kipas(d)
    assert len(baris) == 2, "Kartu Senin harus berisi 2 jadwal Kipas angin"
    assert "1,5 jam" in baris_kipas_jam(d, "22:00–23:30").text


def test_05_ringkasan_per_minggu(driver_penghuni):
    # Kipas 45 W × 1: Senin 20:00–22:00 (2 jam) + Senin 22:00–23:30 (1,5 jam) = 3,5 jam/minggu
    # 45 × 1 × 3,5 ÷ 1000 = 0,1575 kWh → tampil dibulatkan 2 desimal: 0,16 kWh
    d = driver_penghuni
    buka(d, HALAMAN)

    ringkasan = d.find_element(By.ID, "ringkasan-mingguan")
    baris = ringkasan.find_element(By.XPATH, f".//tr[td[normalize-space()='{ALAT}']]")
    assert "3,5 jam" in baris.text
    assert "0,16 kWh" in baris.text


def test_06_jam_selesai_sebelum_jam_mulai_ditolak(driver_penghuni):
    d = driver_penghuni
    tambah_jadwal(d, "Selasa", "23:00", "21:00")

    modal = modal_tambah_gagal(d)
    assert "Jam selesai harus setelah jam mulai" in modal.text
    assert modal.find_element(By.CSS_SELECTOR, "input[name='jam_selesai'][aria-invalid='true']")
    assert not baris_kipas(d, "Selasa"), "Jadwal dengan jam terbalik tidak boleh tersimpan"


def test_07_simpan_form_kosong_ditolak(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)
    jumlah_awal = len(baris_kipas(d))

    form = buka_modal_tambah(d)
    klik_simpan(d, form, "modal-tambah")  # semua isian kosong

    modal = modal_tambah_gagal(d)
    assert "Kolom alat wajib diisi." in modal.text
    assert "Kolom hari wajib diisi." in modal.text
    assert "Kolom jam mulai wajib diisi." in modal.text
    assert "Kolom jam selesai wajib diisi." in modal.text
    assert len(baris_kipas(d)) == jumlah_awal


def test_08_penghuni_lain_tidak_bisa_membuka_jadwal_penghuni1(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)

    # Catat id jadwal dari tautan Ubah (…/jadwal-alat?ubah=ID)
    href = baris_kipas_jam(d, "20:00–22:00").find_element(By.XPATH, ".//a[normalize-space()='Ubah']").get_attribute("href")
    data_uji["id_jadwal"] = re.search(r"ubah=(\d+)", href).group(1)

    keluar(d)
    try:
        masuk_sebagai(d, EMAIL_PENGHUNI2)
        buka(d, f"{HALAMAN}?ubah={data_uji['id_jadwal']}")

        # Halaman 404 bawaan Laravel ("404 | Not Found"); data penghuni1 tidak boleh terlihat.
        teks = d.find_element(By.TAG_NAME, "body").text
        assert "404" in teks or "Not Found" in d.title
        assert ALAT not in teks
        assert not d.find_elements(By.ID, "modal-ubah")
    finally:
        # Kembali sebagai penghuni1 untuk tes berikutnya, berhasil atau gagal.
        buka(d, HALAMAN)
        if "/masuk" not in d.current_url:
            keluar(d)
        masuk_sebagai(d, EMAIL_PENGHUNI)


def test_09_hapus_jadwal(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)
    jumlah_awal = len(baris_kipas(d))

    tombol = baris_kipas_jam(d, "20:00–22:00").find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
    tombol.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert "Yakin hapus jadwal Kipas angin hari Senin 20:00–22:00?" in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(EC.staleness_of(tombol))

    assert "Jadwal dihapus." in pesan_sukses(d)
    assert len(baris_kipas(d)) == jumlah_awal - 1
    assert all("20:00–22:00" not in b.text for b in baris_kipas(d))


def test_10_tamu_diarahkan_ke_login(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)
    keluar(d)

    buka(d, HALAMAN)

    tunggu(d).until(EC.url_contains("/masuk"))
    assert d.find_element(By.CSS_SELECTOR, "form[action$='/masuk']")
    # Bersih-bersih akhir (fixture) login lagi sebagai penghuni1 sebelum menghapus jadwal.
