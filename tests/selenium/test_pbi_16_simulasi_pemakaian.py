"""
PBI 16 — Simulasi Hemat (penghuni). Skenario dari docs/pbi/PBI-16-simulasi-pemakaian.md.

Syarat: server jalan (php artisan serve + npm run dev), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 2 (penghuni1 lewat fixture, penghuni2 di test_09) — masih di bawah throttle 5/menit.

SEBAIKNYA jalankan `php artisan migrate:fresh --seed` dulu sebelum tes.
PemakaianHarianSeeder mengisi catatan 30 hari terakhir RELATIF terhadap hari seeding (bukan tanggal tetap),
jadi bulan yang punya catatan "Kipas angin" bergantung kapan seeder terakhir dijalankan. Tes ini mencari
sendiri bulan yang punya data: bulan ini dulu, kalau muncul pesan "belum punya catatan" (A2) coba bulan lalu.
Kalau dua-duanya kosong (seeding sudah lebih dari ±1 bulan lalu), tes gagal dengan pesan jelas.
Seeder juga menjamin penghuni2 TIDAK punya alat (dipakai test_09).

Simulasi tidak menyimpan data apa pun, jadi tidak ada yang perlu dibersihkan dan file ini bisa diulang.

Tes di file ini BERURUTAN dan memakai satu browser yang sama: test_09 keluar lalu masuk sebagai penghuni2,
test_10 keluar lagi (tamu). Jangan menjalankan test_09/test_10 sebelum test lain dalam satu sesi.

Jalankan:  pytest tests/selenium/test_pbi_16_simulasi_pemakaian.py -v
"""

import calendar
from datetime import date, timedelta

import pytest
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

from conftest import EMAIL_PENGHUNI2, buka, login, sandi_uji, tunggu

HALAMAN = "/simulasi-hemat"
ALAT = "Kipas angin"  # teks pilihan: "Kipas angin (45 W)", jumlah 1 di AlatListrikSeeder
DAYA_KIPAS_WATT = 45
PESAN_TANPA_CATATAN = "pesan-tanpa-catatan"  # id pesan A2

PESAN_SEEDER_LAMA = """
Kipas angin milik penghuni1 tidak punya catatan pemakaian di bulan ini ({ini}) maupun bulan lalu ({lalu}).
PemakaianHarianSeeder mengisi 30 hari terakhir relatif terhadap hari seeding, jadi kemungkinan seeder
sudah lama tidak dijalankan. Jalankan ulang:

  php artisan migrate:fresh --seed

lalu ulangi pytest.
"""


# --- fungsi bantu khusus halaman ini --------------------------------------------------


def bulan_ini_dan_lalu() -> tuple[str, str]:
    """("2026-12", "2026-11") dari tanggal laptop (server & browser di laptop yang sama)."""
    awal_bulan = date.today().replace(day=1)
    return awal_bulan.strftime("%Y-%m"), (awal_bulan - timedelta(days=1)).strftime("%Y-%m")


def format_kwh(nilai: float) -> str:
    """Sama dengan helper kwh() di Laravel: 2.79 → "2,79 kWh"."""
    return f"{nilai:.2f}".replace(".", ",") + " kWh"


def pilih_alat(form, nama):
    """Pilih opsi yang teksnya diawali nama alat (daya di belakangnya, mis. "Kipas angin (45 W)")."""
    pilihan = Select(form.find_element(By.NAME, "alat"))
    for opsi in pilihan.options:
        if opsi.text.strip().startswith(f"{nama} ("):
            pilihan.select_by_value(opsi.get_attribute("value"))
            return
    pytest.fail(f'Alat "{nama}" tidak ada di pilihan. Pastikan DB sudah `php artisan migrate:fresh --seed`.')


def isi_kurangi_jam(driver, form, nilai: str):
    """
    Isi kolom angka lewat JS: input type=number di Chrome --lang=id-ID bergantung locale saat diketik
    ("1.3" bisa ditolak/diubah), jadi nilainya di-set langsung (pola sama dengan isi_jam di test PBI 28).
    nilai "" = kolom dikosongkan.
    """
    kolom = form.find_element(By.NAME, "kurangi_jam")
    driver.execute_script(
        "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles: true}));",
        kolom,
        nilai,
    )


def hitung(driver, nama_alat, kurangi_jam, bulan=None):
    """Buka halaman (opsional ?bulan=), pilih alat, isi pengurangan jam, klik Hitung, tunggu hasil dimuat."""
    buka(driver, f"{HALAMAN}?bulan={bulan}" if bulan else HALAMAN)
    form = tunggu(driver).until(EC.presence_of_element_located((By.CSS_SELECTOR, "#kartu-parameter form")))

    pilih_alat(form, nama_alat)
    isi_kurangi_jam(driver, form, str(kurangi_jam))

    form.find_element(By.XPATH, ".//button[normalize-space()='Hitung']").click()
    tunggu(driver).until(EC.staleness_of(form))


def ada_pesan_tanpa_catatan(driver):
    return bool(driver.find_elements(By.ID, PESAN_TANPA_CATATAN))


def teks_kartu(driver, id_kartu):
    return tunggu(driver).until(EC.visibility_of_element_located((By.ID, id_kartu))).text


def pesan_error(driver, teks):
    """Tunggu pesan error validasi (di bawah kolom) yang teksnya persis `teks`."""
    return tunggu(driver).until(
        EC.visibility_of_element_located((By.XPATH, f"//*[normalize-space()='{teks}']"))
    )


def klik_tautan_simulasi(driver, path_asal):
    """Buka halaman asal, klik tombol "Coba Simulasi Hemat" di header, tunggu halaman simulasi."""
    buka(driver, path_asal)
    tautan = tunggu(driver).until(
        EC.element_to_be_clickable((By.XPATH, "//a[normalize-space()='Coba Simulasi Hemat']"))
    )
    tautan.click()
    tunggu(driver).until(EC.staleness_of(tautan))


def keluar(driver):
    """Klik "Keluar" di sidebar (form POST /keluar). Kalau sudah tidak login (tombol tidak ada), tidak apa-apa."""
    tombol = driver.find_elements(By.CSS_SELECTOR, "form[action$='/keluar'] button[type='submit']")
    if not tombol:
        buka(driver, "/beranda")
        tombol = driver.find_elements(By.CSS_SELECTOR, "form[action$='/keluar'] button[type='submit']")
    if tombol:
        tombol[0].click()
        tunggu(driver).until(EC.staleness_of(tombol[0]))


def login_penghuni2(driver):
    """Login penghuni2 (sandi dari env WATTKOST_SANDI_UJI) dan pastikan sudah keluar dari /masuk."""
    login(driver, EMAIL_PENGHUNI2, sandi_uji())
    try:
        tunggu(driver).until(lambda d: "/masuk" not in d.current_url)
    except TimeoutException:
        pytest.fail(
            "Login penghuni2 gagal. Cek WATTKOST_SANDI_UJI, `php artisan migrate:fresh --seed`, "
            "atau tunggu 1 menit kalau terblokir throttle (maks. 5 login per menit).",
            pytrace=False,
        )


@pytest.fixture(scope="module")
def bulan_berdata(driver_penghuni):
    """Bulan (YYYY-MM) yang punya catatan Kipas angin: bulan ini, kalau tidak ada → bulan lalu."""
    ini, lalu = bulan_ini_dan_lalu()
    for bulan in (ini, lalu):
        hitung(driver_penghuni, ALAT, 2, bulan)
        if not ada_pesan_tanpa_catatan(driver_penghuni):
            return bulan
    pytest.fail(PESAN_SEEDER_LAMA.format(ini=ini, lalu=lalu), pytrace=False)


# --- tes ------------------------------------------------------------------------------


def test_01_hitung_simulasi(driver_penghuni, bulan_berdata):
    d = driver_penghuni
    hitung(d, ALAT, 2, bulan_berdata)

    assert d.title.startswith("Simulasi Hemat")
    assert not ada_pesan_tanpa_catatan(d)

    sebelum = teks_kartu(d, "kartu-sebelum")
    sesudah = teks_kartu(d, "kartu-sesudah")
    hemat = teks_kartu(d, "kartu-hemat")

    for nama, teks in (("Sebelum", sebelum), ("Sesudah", sesudah)):
        assert "kWh" in teks, f"Kartu {nama} tidak menampilkan kWh: {teks!r}"
        assert "Rp" in teks, f"Kartu {nama} tidak menampilkan biaya: {teks!r}"

    # Rata jam Kipas angin di seeder ≥ 7 jam, jadi semua 2 jam terpotong:
    # hemat = 45 W × 1 × 2 jam ÷ 1000 × jumlah hari = 0,09 × hari (31 hari → 2,79; 30 hari → 2,70)
    tahun, bulan = map(int, bulan_berdata.split("-"))
    jumlah_hari = calendar.monthrange(tahun, bulan)[1]
    harapan = format_kwh(DAYA_KIPAS_WATT * 2 / 1000 * jumlah_hari)
    assert "Potensi Hemat" in hemat
    assert harapan in hemat, f"Potensi hemat {bulan_berdata} ({jumlah_hari} hari) harus {harapan}: {hemat!r}"
    assert "Rp" in hemat, f"Kartu Potensi Hemat tidak menampilkan rupiah: {hemat!r}"

    # Alat & pengurangan jam tetap terisi di form setelah Hitung
    form = d.find_element(By.CSS_SELECTOR, "#kartu-parameter form")
    assert Select(form.find_element(By.NAME, "alat")).first_selected_option.text.strip().startswith(ALAT)
    assert form.find_element(By.NAME, "kurangi_jam").get_attribute("value") == "2"


def test_02_masuk_dari_estimasi_konsumsi(driver_penghuni):
    d = driver_penghuni
    klik_tautan_simulasi(d, "/estimasi-konsumsi")

    assert HALAMAN in d.current_url
    assert d.title.startswith("Simulasi Hemat")
    assert d.find_element(By.ID, "kartu-parameter").is_displayed()


def test_03_masuk_dari_jadwal_alat(driver_penghuni):
    d = driver_penghuni
    klik_tautan_simulasi(d, "/jadwal-alat")

    assert HALAMAN in d.current_url
    assert d.title.startswith("Simulasi Hemat")
    assert d.find_element(By.ID, "kartu-parameter").is_displayed()


def test_04_kurangi_25_jam_ditolak(driver_penghuni):
    d = driver_penghuni
    hitung(d, ALAT, 25)

    # Form memakai novalidate, jadi nilai 25 sampai ke server dan ditolak validasi Laravel
    assert pesan_error(d, "Pengurangan jam harus antara 0 sampai 24 jam.").is_displayed()
    assert not d.find_elements(By.ID, "kartu-hemat"), "Hasil simulasi tidak boleh tampil saat input ditolak"
    assert d.find_element(By.NAME, "kurangi_jam").get_attribute("value") == "25"


def test_05_kurangi_bukan_kelipatan_setengah_ditolak(driver_penghuni):
    d = driver_penghuni
    hitung(d, ALAT, "1.3")

    assert pesan_error(d, "Pengurangan jam harus kelipatan 0,5 jam.").is_displayed()
    assert not d.find_elements(By.ID, "kartu-hemat")


def test_06_alat_dipilih_jam_kosong_ditolak(driver_penghuni):
    d = driver_penghuni
    hitung(d, ALAT, "")

    assert pesan_error(d, "Isi pengurangan jam per hari.").is_displayed()
    assert not d.find_elements(By.ID, "kartu-hemat")


def test_07_kurangi_nol_hemat_nol(driver_penghuni, bulan_berdata):
    d = driver_penghuni
    hitung(d, ALAT, 0, bulan_berdata)

    hemat = teks_kartu(d, "kartu-hemat")
    assert "0,00 kWh" in hemat, f"Kurangi 0 jam harus hemat 0,00 kWh: {hemat!r}"
    assert "Rp0 " in hemat, f"Kurangi 0 jam harus hemat Rp0: {hemat!r}"  # "Hemat Rp0 per bulan"


def test_08_jam_sesudah_tidak_negatif(driver_penghuni, bulan_berdata):
    d = driver_penghuni
    hitung(d, ALAT, 24, bulan_berdata)

    sesudah = teks_kartu(d, "kartu-sesudah")
    # View menampilkan jam dengan 1 desimal ("0,0 jam"), bukan "0 jam"; tidak boleh ada tanda minus
    assert "0,0 jam" in sesudah, f"Jam sesudah harus 0,0 jam (tidak negatif): {sesudah!r}"
    assert "0,00 kWh" in sesudah, f"kWh sesudah harus 0,00 kWh: {sesudah!r}"
    assert "-" not in sesudah, f"Ada angka negatif di kartu Sesudah: {sesudah!r}"


def test_09_penghuni_tanpa_alat_empty_state(driver_penghuni):
    d = driver_penghuni
    keluar(d)
    login_penghuni2(d)

    buka(d, HALAMAN)
    assert tunggu(d).until(
        EC.visibility_of_element_located((By.XPATH, "//*[normalize-space()='Belum ada alat listrik']"))
    ).is_displayed()
    tombol = d.find_element(By.XPATH, "//a[normalize-space()='Tambah Alat']")
    assert tombol.get_attribute("href").rstrip("/").endswith("/alat-listrik")
    assert not d.find_elements(By.ID, "kartu-parameter"), "Form simulasi tidak boleh tampil kalau belum punya alat"


def test_10_tamu_diarahkan_ke_login(driver_penghuni):
    d = driver_penghuni
    keluar(d)

    buka(d, HALAMAN)
    tunggu(d).until(EC.url_contains("/masuk"))
    assert d.find_elements(By.CSS_SELECTOR, "form[action$='/masuk']"), "Halaman login tidak tampil"
