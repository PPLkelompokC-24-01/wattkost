"""
PBI 19 — Patungan Token (penghuni). Skenario dari docs/pbi/PBI-19-patungan-token.md.

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(penghuni1 punya 3 pembelian token; yang terbaru Rp100.000), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 1 (penghuni1; tes tamu tanpa login).

Angka: pembelian terbaru Rp100.000 dibagi Saya + 2 teman → Rp33.334 (Saya, sisa pembulatan) + Rp33.333 + Rp33.333.
(Contoh 50.000 × 3 di spesifikasi butuh pembelian Rp150.000 yang tidak ada di seeder.)

Langkah awal (fixture): 2 teman "Teman Uji A/B <jam>" dibuat LEWAT UI di halaman Teman Patungan.
Bersih-bersih sebelum & sesudah tes, LEWAT UI: patungan di pembelian terbaru dihapus, semua teman "Teman Uji ..."
dihapus. Jadi file ini bisa diulang tanpa migrate:fresh. Tes 2–6 BERURUTAN dan memakai satu browser; jalankan file utuh.

Jalankan:  pytest tests/selenium/test_pbi_19_patungan_token.py -v
"""

from datetime import datetime

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import buka, halaman_baru_dimuat, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN = "/patungan"
HALAMAN_TEMAN = "/patungan/anggota"
AWALAN_TEMAN = "Teman Uji"
KODE = f"{datetime.now():%H%M%S}"
TEMAN_A = f"{AWALAN_TEMAN} A {KODE}"
TEMAN_B = f"{AWALAN_TEMAN} B {KODE}"

# Diisi fixture `siapkan`: id pembelian terbaru penghuni1 (yang terpilih default di halaman Patungan).
pembelian = {"id": None}


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def halaman_pembelian():
    return f"{HALAMAN}?pembelian={pembelian['id']}"


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']"))).text


def baris_bagian(driver, nama):
    """Baris di tabel Daftar Penghuni yang sel pertamanya persis `nama` ("Saya" untuk bagian pembeli)."""
    baris = driver.find_elements(By.XPATH, f"//*[@id='daftar-bagian']//tr[td[1][normalize-space()='{nama}']]")
    assert len(baris) == 1, f"Baris '{nama}' tidak ditemukan tepat satu kali"
    return baris[0]


def teks_ringkasan(driver):
    return driver.find_element(By.ID, "ringkasan-patungan").text


def tambah_teman_lewat_ui(driver, nama, kamar):
    buka(driver, HALAMAN_TEMAN)
    driver.find_elements(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']")[0].click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    form = driver.find_element(By.ID, "modal-tambah-form")
    form.find_element(By.NAME, "nama").send_keys(nama)
    form.find_element(By.NAME, "kamar").send_keys(kamar)
    klik_lalu_tunggu_halaman_baru(driver, driver.find_element(By.CSS_SELECTOR, "button[form='modal-tambah-form']"))
    assert "Teman patungan berhasil ditambahkan." in pesan_sukses(driver)


def hapus_patungan_lewat_ui(driver):
    """Hapus patungan di pembelian terpilih (kalau ada) + terima dialog confirm()."""
    buka(driver, halaman_pembelian())
    tombol = driver.find_elements(By.XPATH, "//button[normalize-space()='Hapus Patungan']")
    if tombol:
        klik_lalu_tunggu_halaman_baru(driver, tombol[0], konfirmasi=True)


def hapus_semua_teman_uji(driver):
    buka(driver, HALAMAN_TEMAN)
    xpath = f"//tr[td[1][starts-with(normalize-space(), '{AWALAN_TEMAN}')]]"
    while baris := driver.find_elements(By.XPATH, xpath):
        tombol = baris[0].find_element(By.XPATH, ".//button[normalize-space()='Hapus']")
        klik_lalu_tunggu_halaman_baru(driver, tombol, konfirmasi=True)


def bersihkan(driver):
    hapus_patungan_lewat_ui(driver)  # patungan dulu, baru teman
    hapus_semua_teman_uji(driver)


@pytest.fixture(scope="module")
def penghuni(driver_penghuni):
    d = driver_penghuni
    buka(d, HALAMAN)
    pilihan = d.find_elements(By.NAME, "pembelian")
    if not pilihan:
        pytest.fail("penghuni1 belum punya pembelian token. Jalankan `php artisan migrate:fresh --seed`.", pytrace=False)
    pembelian["id"] = Select(pilihan[0]).first_selected_option.get_attribute("value")

    bersihkan(d)
    tambah_teman_lewat_ui(d, TEMAN_A, "U01")
    tambah_teman_lewat_ui(d, TEMAN_B, "U02")
    yield d
    bersihkan(d)


# --- tes ------------------------------------------------------------------------------


def test_1_tamu_diarahkan_ke_login(driver):
    buka(driver, HALAMAN)

    tunggu(driver).until(EC.url_contains("/masuk"))
    assert driver.find_elements(By.CSS_SELECTOR, "form[action$='/masuk']")


def test_2_buat_patungan_dari_halaman_token(penghuni):
    d = penghuni

    # Token Listrik → "Patungan"
    buka(d, "/token")
    klik_lalu_tunggu_halaman_baru(d, d.find_element(By.XPATH, "//a[normalize-space()='Patungan']"))
    assert d.title.startswith("Patungan Token")

    # Pilih pembelian → Tampilkan
    form_pilih = d.find_element(By.ID, "pilih-pembelian")
    Select(form_pilih.find_element(By.NAME, "pembelian")).select_by_value(pembelian["id"])
    klik_lalu_tunggu_halaman_baru(d, form_pilih.find_element(By.XPATH, ".//button[normalize-space()='Tampilkan']"))

    # Centang 2 teman + pastikan "Saya ikut menanggung" tercentang (input asli sr-only, jadi klik label-nya)
    form = d.find_element(By.ID, "form-buat-patungan")
    for nama in (TEMAN_A, TEMAN_B):
        form.find_element(By.XPATH, f".//label[contains(normalize-space(), '{nama}')]").click()
    if not form.find_element(By.NAME, "saya_ikut").is_selected():
        form.find_element(By.XPATH, ".//label[normalize-space()='Saya ikut menanggung']").click()
    klik_lalu_tunggu_halaman_baru(d, form.find_element(By.XPATH, ".//button[normalize-space()='Buat Patungan']"))

    assert "Patungan berhasil dibuat." in pesan_sukses(d)
    saya = baris_bagian(d, "Saya").text
    assert "Rp33.334" in saya and "Lunas" in saya  # Saya otomatis lunas + sisa pembulatan
    for nama in (TEMAN_A, TEMAN_B):
        teks = baris_bagian(d, nama).text
        assert "Rp33.333" in teks and "Belum" in teks
    assert "Rp33.334 / Rp100.000" in teks_ringkasan(d)
    assert "33,3 % terkumpul" in teks_ringkasan(d)


def test_3_tandai_lunas_satu_teman(penghuni):
    d = penghuni
    buka(d, halaman_pembelian())

    tombol = baris_bagian(d, TEMAN_A).find_element(By.XPATH, ".//button[normalize-space()='Tandai Lunas']")
    klik_lalu_tunggu_halaman_baru(d, tombol)

    assert f"Bagian {TEMAN_A} ditandai lunas." in pesan_sukses(d)
    baris = baris_bagian(d, TEMAN_A)
    assert "Lunas" in baris.text
    assert baris.find_elements(By.XPATH, ".//button[normalize-space()='Batalkan']")
    assert "Rp66.667 / Rp100.000" in teks_ringkasan(d)
    assert "66,7 % terkumpul" in teks_ringkasan(d)


def buka_modal_ubah_bagian(driver):
    """Klik "Ubah Bagian" lalu kembalikan form modal + daftar input bagian (urutan: Saya, Teman A, Teman B)."""
    buka(driver, halaman_pembelian())
    driver.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-ubah']").click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    form = driver.find_element(By.ID, "modal-ubah-form")
    return form, form.find_elements(By.CSS_SELECTOR, "input[name^='bagian[']")


def isi_bagian(kolom, nilai):
    for input_bagian, angka in zip(kolom, nilai):
        input_bagian.clear()
        input_bagian.send_keys(str(angka))


def test_4_ubah_bagian_total_tidak_sama_ditolak(penghuni):
    d = penghuni
    form, kolom = buka_modal_ubah_bagian(d)
    assert len(kolom) == 3

    isi_bagian(kolom, [40000, 33333, 33333])  # total 106.666 ≠ 100.000
    klik_lalu_tunggu_halaman_baru(d, d.find_element(By.CSS_SELECTOR, "button[form='modal-ubah-form']"))

    # Gagal validasi → modal ubah terbuka lagi berisi pesan error, tidak ada pesan sukses, angka tidak berubah.
    modal = tunggu(d).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
    assert "Total bagian harus Rp100.000." in modal.text
    assert not d.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert "Rp33.334" in baris_bagian(d, "Saya").text


def test_5_ubah_bagian_valid(penghuni):
    d = penghuni
    form, kolom = buka_modal_ubah_bagian(d)

    isi_bagian(kolom, [40000, 30000, 30000])  # total 100.000
    klik_lalu_tunggu_halaman_baru(d, d.find_element(By.CSS_SELECTOR, "button[form='modal-ubah-form']"))

    assert "Bagian patungan berhasil diperbarui." in pesan_sukses(d)
    assert "Rp40.000" in baris_bagian(d, "Saya").text
    teman_a = baris_bagian(d, TEMAN_A).text
    assert "Rp30.000" in teman_a and "Lunas" in teman_a  # status lunas tidak di-reset
    assert "Rp70.000 / Rp100.000" in teks_ringkasan(d)


def test_6_hapus_patungan_dengan_konfirmasi(penghuni):
    d = penghuni
    buka(d, halaman_pembelian())

    tombol = d.find_element(By.XPATH, "//button[normalize-space()='Hapus Patungan']")
    # Sama seperti klik_lalu_tunggu_halaman_baru(..., konfirmasi=True), tetapi teks dialog confirm() ikut dicek.
    d.execute_script("window.__penandaHalamanLama = true;")
    tombol.click()
    konfirmasi = tunggu(d).until(EC.alert_is_present())
    assert "Yakin hapus patungan pembelian" in konfirmasi.text
    konfirmasi.accept()
    tunggu(d).until(halaman_baru_dimuat)

    assert "Patungan dihapus." in pesan_sukses(d)
    assert d.find_elements(By.ID, "form-buat-patungan"), "Form Buat Patungan tidak muncul lagi"
    assert not d.find_elements(By.ID, "daftar-bagian")
