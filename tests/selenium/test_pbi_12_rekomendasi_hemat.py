"""
PBI 12 — Rekomendasi Hemat (kartu tips untuk alat paling boros + tandai sudah dilakukan). Jira SCRUM-251.
Skenario 1–4 dari bagian "Skenario Selenium" di docs/pbi/PBI-12-rekomendasi-hemat.md,
ditambah 5 (validasi ?tab=asal) dan 6 (hak akses tamu).

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(penghuni1 punya alat & pemakaian 30 hari terakhir; penghuni2 tidak punya alat → A1),
env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 2 (penghuni1 1x lewat driver_penghuni, penghuni2 1x lewat login() di browser baru;
tes tamu tanpa login).

Tanda "sudah dilakukan" yang dipasang tes dibatalkan lagi di `finally`, jadi file ini bisa diulang
tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_12_rekomendasi_hemat.py -v
"""

from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import EMAIL_PENGHUNI2, buka, klik_lalu_tunggu_halaman_baru, login, sandi_uji, tunggu

HALAMAN = "/rekomendasi-hemat"

TOMBOL_TANDAI = "Tandai Sudah Dilakukan"
TOMBOL_BATAL = "Batalkan Tanda"
BADGE_SUDAH = "✓ Sudah dilakukan"


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def kartu_rekomendasi(driver):
    """Setiap kartu punya data-rekomendasi="<tipsId>-<alatId>" (alatId kosong untuk tips umum A1)."""
    return driver.find_elements(By.CSS_SELECTOR, "[data-rekomendasi]")


def kartu_dengan_kunci(driver, kunci):
    return driver.find_elements(By.CSS_SELECTOR, f"[data-rekomendasi='{kunci}']")


def tombol_di_kartu(kartu, teks):
    return kartu.find_elements(By.XPATH, f".//button[normalize-space()='{teks}']")


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']")))


# Tab halaman (x-tabs) ada di dalam <main>. Sidebar (<aside><nav>) juga memakai aria-current="page"
# dan menu "Target Hemat" aktif untuk rekomendasi.*, jadi selektor tab WAJIB dibatasi ke <main>.
SELEKTOR_TAB = "main nav a"


def klik_tab(driver, label):
    tab = driver.find_element(By.XPATH, f"//main//nav//a[normalize-space()='{label}']")
    klik_lalu_tunggu_halaman_baru(driver, tab)


def tab_aktif(driver):
    aktif = driver.find_elements(By.CSS_SELECTOR, f"{SELEKTOR_TAB}[aria-current='page']")
    assert len(aktif) == 1, f"Harus tepat 1 tab tersorot di halaman Rekomendasi, ditemukan {len(aktif)}"
    return aktif[0].text.strip()


def tandai_kartu_pertama_belum(driver):
    """
    Buka tab Semua, klik "Tandai Sudah Dilakukan" pada kartu PERTAMA yang belum ditandai, kembalikan kuncinya.
    Di DB hasil seed yang baru, kartu itu = kartu pertama di daftar.
    """
    buka(driver, HALAMAN)
    for kartu in kartu_rekomendasi(driver):
        tombol = tombol_di_kartu(kartu, TOMBOL_TANDAI)
        if tombol:
            kunci = kartu.get_attribute("data-rekomendasi")
            klik_lalu_tunggu_halaman_baru(driver, tombol[0])
            return kunci
    raise AssertionError("Tidak ada kartu dengan tombol 'Tandai Sudah Dilakukan'; sudah migrate:fresh --seed?")


def batalkan_tanda(driver, kunci):
    """Bersih-bersih: kalau kartu `kunci` ada di tab Sudah Dilakukan, klik "Batalkan Tanda". Diam saja kalau tidak ada."""
    if not kunci:
        return
    buka(driver, f"{HALAMAN}?tab=sudah")
    kartu = kartu_dengan_kunci(driver, kunci)
    if not kartu:
        return
    tombol = tombol_di_kartu(kartu[0], TOMBOL_BATAL)
    if tombol:
        klik_lalu_tunggu_halaman_baru(driver, tombol[0])


# --- tes penghuni1 --------------------------------------------------------------------


def test_penghuni_buka_rekomendasi_dari_target_hemat(driver_penghuni):
    buka(driver_penghuni, "/beranda")

    # Menu sidebar "Target Hemat" (isi <a> = ikon + label, jadi pakai contains).
    menu = [
        a
        for a in driver_penghuni.find_elements(By.XPATH, "//a[contains(normalize-space(), 'Target Hemat')]")
        if a.is_displayed()
    ]
    assert menu, "Menu 'Target Hemat' tidak terlihat"
    klik_lalu_tunggu_halaman_baru(driver_penghuni, menu[0])
    assert driver_penghuni.title.startswith("Target Hemat")

    tombol = driver_penghuni.find_element(By.XPATH, "//a[contains(normalize-space(), 'Lihat Rekomendasi Hemat')]")
    klik_lalu_tunggu_halaman_baru(driver_penghuni, tombol)

    assert HALAMAN in driver_penghuni.current_url
    assert driver_penghuni.title.startswith("Rekomendasi Hemat")
    daftar = kartu_rekomendasi(driver_penghuni)
    assert daftar, "Tidak ada kartu rekomendasi"

    # penghuni1 punya pemakaian bulan ini → kartu untuk alat boros, lengkap dengan potensi hemat.
    pertama = daftar[0]
    assert "Potensi hemat" in pertama.text
    assert "kWh/bulan" in pertama.text
    assert tombol_di_kartu(pertama, TOMBOL_TANDAI) or tombol_di_kartu(pertama, TOMBOL_BATAL)
    assert "Belum ada data pemakaian bulan ini" not in driver_penghuni.find_element(By.TAG_NAME, "body").text


def test_penghuni_tandai_kartu_pertama(driver_penghuni):
    kunci = None
    try:
        kunci = tandai_kartu_pertama_belum(driver_penghuni)

        assert "Rekomendasi ditandai sudah dilakukan." in pesan_sukses(driver_penghuni).text
        kartu = kartu_dengan_kunci(driver_penghuni, kunci)
        assert kartu, f"Kartu {kunci} hilang setelah ditandai"
        assert kartu[0].find_element(By.XPATH, f".//span[normalize-space()='{BADGE_SUDAH}']")
        assert tombol_di_kartu(kartu[0], TOMBOL_BATAL)
        assert not tombol_di_kartu(kartu[0], TOMBOL_TANDAI)
    finally:
        batalkan_tanda(driver_penghuni, kunci)


def test_penghuni_tab_sudah_lalu_batalkan_tanda(driver_penghuni):
    kunci = None
    try:
        kunci = tandai_kartu_pertama_belum(driver_penghuni)  # persiapan: sama dengan langkah 2

        klik_tab(driver_penghuni, "Sudah Dilakukan")
        assert "tab=sudah" in driver_penghuni.current_url
        assert tab_aktif(driver_penghuni) == "Sudah Dilakukan"
        daftar = kartu_rekomendasi(driver_penghuni)
        assert [k.get_attribute("data-rekomendasi") for k in daftar] == [kunci], "Tab Sudah Dilakukan harus berisi kartu itu saja"

        klik_lalu_tunggu_halaman_baru(driver_penghuni, tombol_di_kartu(daftar[0], TOMBOL_BATAL)[0])

        # Form mengirim tab=sudah, jadi kembali ke tab Sudah Dilakukan yang kini kosong.
        assert "Tanda rekomendasi dibatalkan." in pesan_sukses(driver_penghuni).text
        assert "tab=sudah" in driver_penghuni.current_url
        assert not kartu_dengan_kunci(driver_penghuni, kunci)
        assert "Belum ada yang ditandai" in driver_penghuni.find_element(By.TAG_NAME, "body").text
    finally:
        batalkan_tanda(driver_penghuni, kunci)


def test_tab_tidak_dikenal_menyorot_semua(driver_penghuni):
    buka(driver_penghuni, f"{HALAMAN}?tab=asal")

    # Tidak error: halaman Rekomendasi tampil seperti tab Semua.
    assert driver_penghuni.title.startswith("Rekomendasi Hemat")
    assert tab_aktif(driver_penghuni) == "Semua"
    assert kartu_rekomendasi(driver_penghuni), "Tab Semua seharusnya menampilkan kartu rekomendasi"


# --- tes penghuni2 & tamu (browser baru per tes) ------------------------------------------


def test_penghuni2_tanpa_pemakaian_tampil_tips_umum(driver):
    login(driver, EMAIL_PENGHUNI2, sandi_uji())
    tunggu(driver).until(lambda d: "/masuk" not in d.current_url)

    buka(driver, HALAMAN)

    # A1: penghuni2 tidak punya alat/pemakaian → kartu ajakan mencatat + tips Umum tanpa angka potensi.
    teks = driver.find_element(By.TAG_NAME, "body").text
    assert "Belum ada data pemakaian bulan ini" in teks
    daftar = kartu_rekomendasi(driver)
    assert daftar, "Tips umum tidak tampil"
    for kartu in daftar:
        assert kartu.find_element(By.XPATH, ".//span[normalize-space()='Umum']")
        assert "Potensi hemat" not in kartu.text
        assert not tombol_di_kartu(kartu, TOMBOL_TANDAI)
    assert "Potensi hemat" not in teks


def test_tamu_diarahkan_ke_masuk(driver):
    buka(driver, HALAMAN)

    tunggu(driver).until(EC.url_contains("/masuk"))
    assert driver.find_element(By.CSS_SELECTOR, "form[action$='/masuk']")
