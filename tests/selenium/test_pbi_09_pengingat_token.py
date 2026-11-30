"""
PBI 09 — Pengingat Token Hampir Habis (skenario Selenium di docs/pbi/PBI-09-pengingat-token.md).

WAJIB sebelum tes:  php artisan migrate:fresh --seed
Tes ini hanya lulus kalau penghuni2 BELUM punya data (tanpa sisa kWh, tanpa notifikasi). Tes juga mengubah
data penghuni2 (pembacaan 9 kWh, pengingat dimatikan), jadi ulangi migrate:fresh --seed sebelum menjalankan lagi.

Syarat lain: server jalan (php artisan serve + npm run dev), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 1 (penghuni2, fixture modul driver_penghuni2).
Tes saling bergantung dan berjalan berurutan sesuai urutan di file (langkah 1 → 4).

Jalankan:  pytest tests/selenium/test_pbi_09_pengingat_token.py -v
"""

import pytest
from selenium.common.exceptions import TimeoutException, WebDriverException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import EMAIL_PENGHUNI2, buat_driver, buka, login, sandi_uji, tunggu

HALAMAN_PENGINGAT = "/pengingat-token"
FORM_PENGINGAT = (By.CSS_SELECTOR, f"form[action$='{HALAMAN_PENGINGAT}']")


# --- fixture khusus file ini ----------------------------------------------------------


@pytest.fixture(scope="module")
def driver_penghuni2():
    """Browser yang sudah login sebagai penghuni2 (tanpa data). 1x login untuk semua tes di file ini."""
    sandi = sandi_uji()  # cek env dulu, sebelum Chrome dibuka
    d = buat_driver()
    try:
        login(d, EMAIL_PENGHUNI2, sandi)
        try:
            tunggu(d).until(lambda drv: "/masuk" not in drv.current_url)
        except TimeoutException:
            pytest.fail(
                "Login penghuni2 gagal (sandi salah, DB belum migrate:fresh --seed, atau terblokir throttle).",
                pytrace=False,
            )
        yield d
    finally:
        d.quit()


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def toggle_aktif(driver):
    """Input asli toggle memakai sr-only (tidak bisa diklik); yang diklik label pembungkusnya."""
    return driver.find_element(By.CSS_SELECTOR, "input[type='checkbox'][name='pengingat_aktif']")


def isi_batas_hari(form, nilai):
    kolom = form.find_element(By.NAME, "pengingat_batas_hari")
    kolom.clear()
    kolom.send_keys(nilai)


def halaman_baru_dimuat(driver):
    """
    Kondisi tunggu: dokumen lama sudah diganti dokumen baru yang selesai dimuat.
    Dokumen baru punya objek window baru, jadi penanda dari klik_lalu_tunggu_halaman_baru() hilang.
    """
    try:
        return driver.execute_script(
            "return window.__penandaHalamanLama === undefined && document.readyState === 'complete';"
        )
    except WebDriverException:
        # Selama dokumen berganti, Chrome kadang melempar WebDriverException (mis. "Node with given id does not
        # belong to the document"), bukan StaleElementReferenceException. Anggap belum selesai, lalu cek lagi.
        return False


def klik_lalu_tunggu_halaman_baru(driver, tombol):
    """Pengganti EC.staleness_of(form) yang tahan race condition saat pindah halaman."""
    driver.execute_script("window.__penandaHalamanLama = true;")
    tombol.click()
    tunggu(driver).until(halaman_baru_dimuat)


def kirim_form(driver, form):
    klik_lalu_tunggu_halaman_baru(driver, form.find_element(By.CSS_SELECTOR, "button[type='submit']"))


# --- tes ------------------------------------------------------------------------------


def test_simpan_sisa_kwh_9_memicu_pengingat(driver_penghuni2):
    """Langkah 1: simpan pembacaan 9 kWh → rata bawaan 3,0 kWh/hari → 3 hari ≤ batas 3."""
    buka(driver_penghuni2, "/meteran")

    driver_penghuni2.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']").click()
    tunggu(driver_penghuni2).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    form = driver_penghuni2.find_element(By.ID, "modal-tambah-form")
    kolom = form.find_element(By.NAME, "sisa_kwh")
    kolom.clear()
    kolom.send_keys("9")

    # Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=)
    klik_lalu_tunggu_halaman_baru(
        driver_penghuni2, driver_penghuni2.find_element(By.CSS_SELECTOR, "button[form='modal-tambah-form']")
    )

    sukses = tunggu(driver_penghuni2).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']")))
    assert "Sisa kWh berhasil dicatat." in sukses.text
    assert driver_penghuni2.find_element(By.XPATH, "//tr[td[normalize-space()='9,00 kWh']]")


def test_lonceng_menampilkan_1_dan_notifikasi_berisi_token_hampir_habis(driver_penghuni2):
    """Langkah 2: lonceng menampilkan 1 → buka Notifikasi → ada "Token hampir habis"."""
    buka(driver_penghuni2, "/beranda")

    badge = driver_penghuni2.find_element(By.CSS_SELECTOR, "[data-lonceng-notifikasi] [data-badge-notifikasi]")
    assert badge.text.strip() == "1"

    driver_penghuni2.find_element(By.CSS_SELECTOR, "[data-lonceng-notifikasi]").click()
    tunggu(driver_penghuni2).until(EC.url_contains("/notifikasi"))

    baris = tunggu(driver_penghuni2).until(
        EC.visibility_of_element_located((By.XPATH, "//tr[td[normalize-space()='Token hampir habis']]"))
    )
    assert "Token diperkirakan habis dalam 3 hari" in baris.text
    assert "Baru" in baris.text


def test_ubah_batas_5_dan_matikan_pengingat_tersimpan_setelah_reload(driver_penghuni2):
    """Langkah 3: batas 5 + pengingat dimatikan → pesan sukses → nilai tetap setelah dimuat ulang."""
    buka(driver_penghuni2, HALAMAN_PENGINGAT)
    form = driver_penghuni2.find_element(*FORM_PENGINGAT)

    isi_batas_hari(form, "5")
    assert toggle_aktif(driver_penghuni2).is_selected(), "Pengingat seharusnya aktif (nilai bawaan)"
    toggle_aktif(driver_penghuni2).find_element(By.XPATH, "./ancestor::label[1]").click()
    assert not toggle_aktif(driver_penghuni2).is_selected()
    kirim_form(driver_penghuni2, form)

    sukses = tunggu(driver_penghuni2).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']")))
    assert "Pengaturan pengingat disimpan." in sukses.text

    driver_penghuni2.refresh()
    form = tunggu(driver_penghuni2).until(EC.presence_of_element_located(FORM_PENGINGAT))
    assert form.find_element(By.NAME, "pengingat_batas_hari").get_attribute("value") == "5"
    assert not toggle_aktif(driver_penghuni2).is_selected()

    # Kartu "Pengingat Terakhir" berisi pengingat dari langkah 1
    assert driver_penghuni2.find_element(
        By.XPATH, "//tr[td[contains(normalize-space(), 'Token diperkirakan habis dalam 3 hari')]]"
    )


def test_batas_hari_0_menampilkan_error_validasi(driver_penghuni2):
    """Alternatif: batas 0 ditolak browser (min=1) dan server (min:1); nilai tersimpan tetap 5."""
    buka(driver_penghuni2, HALAMAN_PENGINGAT)
    form = driver_penghuni2.find_element(*FORM_PENGINGAT)
    isi_batas_hari(form, "0")

    # (a) Validasi browser menahan form
    assert driver_penghuni2.execute_script("return arguments[0].checkValidity();", form) is False

    # (b) Matikan validasi browser supaya isian sampai ke server
    driver_penghuni2.execute_script("arguments[0].noValidate = true;", form)
    kirim_form(driver_penghuni2, form)

    kolom = tunggu(driver_penghuni2).until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, "input[name='pengingat_batas_hari'][aria-invalid='true']"))
    )
    form = driver_penghuni2.find_element(*FORM_PENGINGAT)
    assert "Kolom batas hari minimal bernilai 1." in form.text
    assert kolom.get_attribute("value") == "0"  # old() mengisi ulang isian yang ditolak
    assert not driver_penghuni2.find_elements(By.CSS_SELECTOR, "[role='status']")

    buka(driver_penghuni2, HALAMAN_PENGINGAT)
    form = driver_penghuni2.find_element(*FORM_PENGINGAT)
    assert form.find_element(By.NAME, "pengingat_batas_hari").get_attribute("value") == "5"
