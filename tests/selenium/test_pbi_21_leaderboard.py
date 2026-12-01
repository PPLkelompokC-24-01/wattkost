"""
PBI 21 — Leaderboard (penghuni1, admin, tamu). Skenario Selenium dari docs/pbi/PBI-21-leaderboard.md.

Syarat: server jalan (php artisan serve + npm run dev), env WATTKOST_SANDI_UJI sudah di-set, dan DB disiapkan
dengan DUA perintah ini (hanya di DB lokalmu):

    php artisan migrate:fresh --seed
    php artisan db:seed --class=LeaderboardSeeder

LeaderboardSeeder TIDAK ikut `--seed` (sengaja, Keputusan no. 3). Seeder membuat penghuni3–5@wattkost.test
dan memberi poin ke penghuni1–5. Kalau penghuni1 belum ada, seeder berhenti dengan pesan jelas.

Jumlah login di file ini: 2 (penghuni1 1x, admin 1x). Tes tamu memakai fixture `driver` (tanpa login).
Setiap tes membuka halamannya sendiri, jadi boleh dijalankan satu per satu (`::nama_test`).

Isi data hanya dicek di tab Semua (tidak bergantung tanggal hari ini). Nama samaran ("Penghuni #XXXX")
bergantung APP_KEY tiap laptop, jadi TIDAK ada pengecekan kode samaran tertentu, hanya polanya.

Jalankan:  pytest tests/selenium/test_pbi_21_leaderboard.py -v
"""

import re

from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from conftest import buka, tunggu

HALAMAN = "/leaderboard"
TAB = ["Minggu", "Bulan", "Semua"]

# Identitas asli penghuni LAIN dari UserSeeder + LeaderboardSeeder: tidak boleh ada di HTML.
NAMA_ASLI_LAIN = ["Penghuni Dua", "Penghuni Tiga", "Penghuni Empat", "Penghuni Lima"]
EMAIL_LAIN = [f"penghuni{n}@wattkost.test" for n in range(2, 6)]
POLA_SAMARAN = re.compile(r"^Penghuni #[0-9A-F]{4}$")

PESAN_SEEDER = (
    "Data leaderboard kosong. Jalankan dulu `php artisan migrate:fresh --seed` "
    "lalu `php artisan db:seed --class=LeaderboardSeeder`."
)


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def tab_aktif(driver):
    """Teks tab x-tabs yang tersorot (aria-current='page'), di antara Minggu/Bulan/Semua."""
    aktif = [
        a.text.strip()
        for a in driver.find_elements(By.CSS_SELECTOR, "a[aria-current='page']")
        if a.text.strip() in TAB
    ]
    assert len(aktif) == 1, f"harus tepat 1 tab tersorot, ternyata {aktif}"
    return aktif[0]


def kartu_podium(driver):
    return driver.find_elements(By.CSS_SELECTOR, "[data-podium] > div")


def baris_tabel(driver):
    return driver.find_elements(By.CSS_SELECTOR, "table tbody tr")


def nama_di_tabel(driver):
    """Isi kolom Nama (kolom ke-2) setiap baris, kecuali baris pemisah "…"."""
    return [
        tr.find_elements(By.TAG_NAME, "td")[1].text.strip()
        for tr in baris_tabel(driver)
        if len(tr.find_elements(By.TAG_NAME, "td")) == 4
    ]


def bukan_halaman_error(driver):
    teks = driver.find_element(By.TAG_NAME, "body").text.lower()
    assert "server error" not in teks and "error 500" not in teks and "error 404" not in teks, "halaman error"
    assert "Akses Ditolak" not in driver.title


# --- tes ------------------------------------------------------------------------------


def test_1_dari_tantangan_ke_leaderboard(driver_penghuni):
    """Skenario 1 spesifikasi: Tantangan → kartu Total Poin berisi peringkat → tombol "Leaderboard →"."""
    buka(driver_penghuni, "/tantangan")
    teks = driver_penghuni.find_element(By.TAG_NAME, "body").text
    assert re.search(r"Peringkat \d+ dari \d+", teks), "catatan 'Peringkat X dari Y' tidak ada. " + PESAN_SEEDER

    tombol = driver_penghuni.find_element(By.XPATH, "//a[normalize-space()='Leaderboard →']")
    tombol.click()
    tunggu(driver_penghuni).until(EC.url_contains(HALAMAN))

    assert tab_aktif(driver_penghuni) == "Bulan"  # periode default
    bukan_halaman_error(driver_penghuni)


def test_2_tab_semua_podium_saya_dan_privasi(driver_penghuni):
    """Normal: tab Semua → podium 3 kartu, baris "Saya" disorot, nama asli & email penghuni lain tidak ada."""
    buka(driver_penghuni, f"{HALAMAN}?periode=semua")
    assert tab_aktif(driver_penghuni) == "Semua"

    podium = kartu_podium(driver_penghuni)
    assert len(podium) == 3, f"podium harus 3 kartu, ternyata {len(podium)}. " + PESAN_SEEDER
    assert all("poin" in k.text for k in podium)

    saya = driver_penghuni.find_elements(By.CSS_SELECTOR, "tr[data-saya]")
    assert len(saya) == 1, "baris 'Saya' harus tepat 1"
    assert "Saya" in saya[0].text
    assert saya[0].get_attribute("data-sorot") is not None  # disorot (highlight)
    assert int(saya[0].value_of_css_property("font-weight")) >= 700  # ditebalkan

    # Nama lain berupa samaran (polanya saja, kodenya beda per laptop karena APP_KEY)
    lain = [n for n in nama_di_tabel(driver_penghuni) if n != "Saya"]
    assert len(lain) >= 4, PESAN_SEEDER
    assert all(POLA_SAMARAN.match(n) for n in lain), f"nama bukan samaran: {lain}"

    html = driver_penghuni.page_source
    for nama in NAMA_ASLI_LAIN:
        assert nama not in html, f"nama asli '{nama}' muncul di HTML"
    for email in EMAIL_LAIN:
        assert email not in html, f"email '{email}' muncul di HTML"


def test_3_pindah_tab_minggu_bulan_semua(driver_penghuni):
    """Klik tab Minggu / Bulan / Semua → tab yang diklik tersorot dan halaman tidak error."""
    buka(driver_penghuni, HALAMAN)

    for label in ["Minggu", "Semua", "Bulan"]:
        tab = driver_penghuni.find_element(By.XPATH, f"//nav//a[normalize-space()='{label}']")
        tab.click()
        tunggu(driver_penghuni).until(EC.staleness_of(tab))

        assert tab_aktif(driver_penghuni) == label
        bukan_halaman_error(driver_penghuni)
        # Isi periode bisa kosong (A1) atau berisi tabel, tergantung tanggal — keduanya sah.
        teks = driver_penghuni.find_element(By.TAG_NAME, "body").text
        assert baris_tabel(driver_penghuni) or "Belum ada poin" in teks


def test_4_periode_tidak_valid_dianggap_bulan(driver_penghuni):
    """Validasi: ?periode=tahun tidak ditolak dan tidak error; tab Bulan tersorot."""
    buka(driver_penghuni, f"{HALAMAN}?periode=tahun")

    bukan_halaman_error(driver_penghuni)
    assert tab_aktif(driver_penghuni) == "Bulan"


def test_5_tamu_diarahkan_ke_masuk(driver):
    """Hak akses: tamu (belum login) membuka /leaderboard → diarahkan ke /masuk."""
    buka(driver, HALAMAN)

    tunggu(driver).until(EC.url_contains("/masuk"))
    assert driver.find_elements(By.CSS_SELECTOR, "form[action$='/masuk']")


def test_6_admin_terbuka_tanpa_baris_saya(driver_admin):
    """Admin boleh membuka, tidak masuk peringkat, tidak ada baris "Saya" (Keputusan no. 4)."""
    buka(driver_admin, f"{HALAMAN}?periode=semua")

    bukan_halaman_error(driver_admin)
    assert tab_aktif(driver_admin) == "Semua"
    assert len(kartu_podium(driver_admin)) == 3, PESAN_SEEDER
    assert not driver_admin.find_elements(By.CSS_SELECTOR, "tr[data-saya]")
    assert "Saya" not in nama_di_tabel(driver_admin)
    assert "Kamu belum punya poin di periode ini." in driver_admin.find_element(By.TAG_NAME, "body").text
