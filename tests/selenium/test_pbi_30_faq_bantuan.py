"""
PBI 30 — Kelola FAQ & Bantuan (admin CRUD + penghuni membaca/mencari). Jira SCRUM-305.
Skenario dari bagian "Skenario Selenium" di docs/pbi/PBI-30-faq-bantuan.md, ditambah 2 tes
(tambah kosong ditolak, cari tanpa hasil / A1).

Syarat: server jalan (php artisan serve + npm run dev), DB dari `php artisan migrate:fresh --seed`
(FaqSeeder: 6 FAQ awal), env WATTKOST_SANDI_UJI sudah di-set.
Jumlah login di file ini: 2 (admin 1x, penghuni1 1x).

Setiap tes yang membuat FAQ menghapusnya lagi di `finally`, dan pertanyaannya diberi akhiran
"(Uji Selenium <jam>)", jadi file ini bisa diulang tanpa migrate:fresh.

Jalankan:  pytest tests/selenium/test_pbi_30_faq_bantuan.py -v
"""

from datetime import datetime
from urllib.parse import quote

from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.support import expected_conditions as EC

from conftest import buka, halaman_baru_dimuat, klik_lalu_tunggu_halaman_baru, tunggu

HALAMAN_ADMIN = "/admin/faq"
HALAMAN_BANTUAN = "/bantuan"

PERTANYAAN_TARIF = "Bagaimana cara mengisi tarif listrik?"  # dari FaqSeeder
PESAN_TIDAK_DITEMUKAN = "Tidak ada jawaban untuk kata kunci itu"
JAWABAN_UJI = "Beli token sebelum sisa kWh di meteran tinggal sedikit. (dibuat tes Selenium)"


# --- fungsi bantu: admin ---------------------------------------------------------------


def pertanyaan_uji(label):
    """Pertanyaan unik per jalan, supaya tes bisa diulang dan bersih-bersih tidak menyentuh FAQ asli."""
    return f"Kapan token perlu dibeli? (Uji Selenium {label} {datetime.now():%H%M%S})"


def xpath_baris(pertanyaan):
    """Baris tabel admin: pertanyaan ada di <p> pertama dalam sel, potongan jawaban di <p> kedua."""
    return f"//tbody/tr[.//p[normalize-space()='{pertanyaan}']]"


def buka_admin_cari(driver, pertanyaan):
    """Buka Kelola FAQ dengan ?q= supaya baris yang dicari pasti di halaman 1 (paginate 10)."""
    buka(driver, f"{HALAMAN_ADMIN}?q={quote(pertanyaan)}")


def pesan_sukses(driver):
    return tunggu(driver).until(EC.visibility_of_element_located((By.CSS_SELECTOR, "[role='status']")))


def buka_modal_tambah(driver):
    """Klik "+ Tambah FAQ" lalu kembalikan elemen <form> di dalam modal."""
    driver.find_element(By.CSS_SELECTOR, "[data-buka-modal='modal-tambah']").click()
    tunggu(driver).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    return driver.find_element(By.ID, "modal-tambah-form")


def isi_form(form, pertanyaan, jawaban):
    kolom_pertanyaan = form.find_element(By.NAME, "pertanyaan")
    kolom_jawaban = form.find_element(By.NAME, "jawaban")
    kolom_pertanyaan.clear()
    kolom_pertanyaan.send_keys(pertanyaan)
    kolom_jawaban.clear()
    kolom_jawaban.send_keys(jawaban)


def klik_simpan(driver, modal_id):
    """Tombol Simpan ada di footer modal (di luar <form>, terhubung lewat atribut form=)."""
    klik_lalu_tunggu_halaman_baru(driver, driver.find_element(By.CSS_SELECTOR, f"button[form='{modal_id}-form']"))


def tambah_faq_lewat_ui(driver, pertanyaan, jawaban):
    buka(driver, HALAMAN_ADMIN)
    form = buka_modal_tambah(driver)
    isi_form(form, pertanyaan, jawaban)
    klik_simpan(driver, "modal-tambah")


def hapus_lewat_ui(driver, pertanyaan):
    """Bersih-bersih: cari baris lalu klik Hapus + terima dialog confirm(). Diam saja kalau baris tidak ada."""
    buka_admin_cari(driver, pertanyaan)
    tombol = driver.find_elements(By.XPATH, f"{xpath_baris(pertanyaan)}//button[normalize-space()='Hapus']")
    if not tombol:
        return
    klik_lalu_tunggu_halaman_baru(driver, tombol[0], konfirmasi=True)


def daftar_pertanyaan_admin(driver):
    return [p.text for p in driver.find_elements(By.CSS_SELECTOR, "table tbody tr td p.font-medium")]


# --- fungsi bantu: penghuni (halaman Bantuan) ---------------------------------------------


def cari_bantuan(driver, kata_kunci):
    """Ketik kata kunci di kotak cari Bantuan lalu Enter (form GET tanpa tombol), tunggu halaman baru."""
    kolom = driver.find_element(By.CSS_SELECTOR, "form[role='search'] input[name='q']")
    kolom.clear()
    kolom.send_keys(kata_kunci)
    # Enter bukan klik, jadi klik_lalu_tunggu_halaman_baru() tidak bisa dipakai; pola penanda sama (lihat conftest).
    driver.execute_script("window.__penandaHalamanLama = true;")
    kolom.send_keys(Keys.ENTER)
    tunggu(driver).until(halaman_baru_dimuat)


def kartu_faq(driver):
    """Setiap FAQ di Bantuan = satu <details>. Jawaban tertutup, jadi pakai textContent (bukan .text)."""
    return driver.find_elements(By.CSS_SELECTOR, "details")


def pertanyaan_di_bantuan(driver):
    return [k.find_element(By.CSS_SELECTOR, "summary h2").text for k in kartu_faq(driver)]


# --- tes admin ------------------------------------------------------------------------


def test_admin_tambah_faq_valid(driver_admin):
    pertanyaan = pertanyaan_uji("tambah")

    try:
        tambah_faq_lewat_ui(driver_admin, pertanyaan, JAWABAN_UJI)
        assert "FAQ berhasil ditambahkan." in pesan_sukses(driver_admin).text

        buka_admin_cari(driver_admin, pertanyaan)
        baris = driver_admin.find_element(By.XPATH, xpath_baris(pertanyaan))
        assert "Beli token sebelum sisa kWh" in baris.text  # potongan jawaban (80 karakter)
    finally:
        hapus_lewat_ui(driver_admin, pertanyaan)


def test_admin_ubah_lalu_hapus_faq(driver_admin):
    pertanyaan_lama = pertanyaan_uji("ubah")
    pertanyaan_baru = pertanyaan_lama.replace("Kapan token perlu dibeli?", "Kapan sebaiknya membeli token?")

    try:
        tambah_faq_lewat_ui(driver_admin, pertanyaan_lama, JAWABAN_UJI)
        assert "FAQ berhasil ditambahkan." in pesan_sukses(driver_admin).text

        # Ubah: tombol di baris adalah link ?ubah=ID (teksnya "Edit"), memuat halaman dengan modal ubah terbuka.
        buka_admin_cari(driver_admin, pertanyaan_lama)
        tautan = driver_admin.find_element(By.XPATH, f"{xpath_baris(pertanyaan_lama)}//a[contains(@href, 'ubah=')]")
        klik_lalu_tunggu_halaman_baru(driver_admin, tautan)
        tunggu(driver_admin).until(EC.visibility_of_element_located((By.ID, "modal-ubah")))
        form = driver_admin.find_element(By.ID, "modal-ubah-form")
        assert form.find_element(By.NAME, "pertanyaan").get_attribute("value") == pertanyaan_lama
        isi_form(form, pertanyaan_baru, JAWABAN_UJI)
        klik_simpan(driver_admin, "modal-ubah")

        assert "FAQ berhasil diperbarui." in pesan_sukses(driver_admin).text
        buka_admin_cari(driver_admin, pertanyaan_baru)
        assert driver_admin.find_element(By.XPATH, xpath_baris(pertanyaan_baru))
        buka_admin_cari(driver_admin, pertanyaan_lama)
        assert not driver_admin.find_elements(By.XPATH, xpath_baris(pertanyaan_lama))

        # Hapus: tombol Hapus memunculkan confirm(), lalu halaman dimuat ulang dengan pesan.
        buka_admin_cari(driver_admin, pertanyaan_baru)
        tombol = driver_admin.find_element(
            By.XPATH, f"{xpath_baris(pertanyaan_baru)}//button[normalize-space()='Hapus']"
        )
        klik_lalu_tunggu_halaman_baru(driver_admin, tombol, konfirmasi=True)

        assert "FAQ dihapus." in pesan_sukses(driver_admin).text
        buka_admin_cari(driver_admin, pertanyaan_baru)
        assert not driver_admin.find_elements(By.XPATH, xpath_baris(pertanyaan_baru))
    finally:
        hapus_lewat_ui(driver_admin, pertanyaan_lama)
        hapus_lewat_ui(driver_admin, pertanyaan_baru)


def test_admin_tambah_kosong_ditolak(driver_admin):
    buka(driver_admin, HALAMAN_ADMIN)
    daftar_awal = daftar_pertanyaan_admin(driver_admin)

    form = buka_modal_tambah(driver_admin)
    form.find_element(By.NAME, "pertanyaan").clear()
    form.find_element(By.NAME, "jawaban").clear()
    klik_simpan(driver_admin, "modal-tambah")  # isian tanpa atribut required → terkirim, ditolak server

    # Gagal validasi → halaman dimuat ulang dan modal tambah terbuka lagi berisi pesan error.
    modal = tunggu(driver_admin).until(EC.visibility_of_element_located((By.ID, "modal-tambah")))
    assert "Kolom pertanyaan wajib diisi." in modal.text
    assert "Kolom jawaban wajib diisi." in modal.text
    assert modal.find_element(By.CSS_SELECTOR, "input[name='pertanyaan'][aria-invalid='true']")
    assert modal.find_element(By.CSS_SELECTOR, "textarea[name='jawaban'][aria-invalid='true']")

    # Tidak ada FAQ baru: tidak ada pesan sukses dan daftar sama persis.
    assert not driver_admin.find_elements(By.CSS_SELECTOR, "[role='status']")
    assert daftar_pertanyaan_admin(driver_admin) == daftar_awal


# --- tes penghuni ---------------------------------------------------------------------


def test_penghuni_cari_faq_tarif(driver_penghuni):
    buka(driver_penghuni, HALAMAN_BANTUAN)
    jumlah_semua = len(kartu_faq(driver_penghuni))
    assert jumlah_semua > 0, "Belum ada FAQ; sudah migrate:fresh --seed (FaqSeeder)?"

    cari_bantuan(driver_penghuni, "tarif")

    assert "q=tarif" in driver_penghuni.current_url
    assert PERTANYAAN_TARIF in pertanyaan_di_bantuan(driver_penghuni)
    assert len(kartu_faq(driver_penghuni)) < jumlah_semua, "Pencarian tidak menyaring daftar FAQ"
    # Setiap FAQ yang tampil memuat "tarif" di pertanyaan atau jawaban (LIKE, tidak peka huruf besar-kecil).
    for kartu in kartu_faq(driver_penghuni):
        assert "tarif" in kartu.get_attribute("textContent").lower()
    assert PESAN_TIDAK_DITEMUKAN not in driver_penghuni.find_element(By.TAG_NAME, "body").text


def test_penghuni_cari_tanpa_hasil(driver_penghuni):
    buka(driver_penghuni, HALAMAN_BANTUAN)
    semua_pertanyaan = pertanyaan_di_bantuan(driver_penghuni)
    assert semua_pertanyaan, "Belum ada FAQ; sudah migrate:fresh --seed (FaqSeeder)?"

    cari_bantuan(driver_penghuni, "xyz")

    # A1: pesan tampil, lalu SEMUA FAQ tetap tampil di bawahnya (urutan sama seperti tanpa kata kunci).
    pesan = tunggu(driver_penghuni).until(
        EC.visibility_of_element_located((By.XPATH, f"//*[@role='status'][contains(., '{PESAN_TIDAK_DITEMUKAN}')]"))
    )
    assert pertanyaan_di_bantuan(driver_penghuni) == semua_pertanyaan
    kartu_pertama = kartu_faq(driver_penghuni)[0]
    di_bawah = driver_penghuni.execute_script(
        "return (arguments[0].compareDocumentPosition(arguments[1]) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;",
        pesan,
        kartu_pertama,
    )
    assert di_bawah, "Daftar FAQ seharusnya berada di bawah pesan 'tidak ada jawaban'"


def test_penghuni_ditolak_403(driver_penghuni):
    buka(driver_penghuni, HALAMAN_ADMIN)

    assert "Akses Ditolak" in driver_penghuni.title
    # .text mengikuti tampilan CSS (class `uppercase` → "ERROR 403"), jadi bandingkan dalam huruf kecil.
    teks = driver_penghuni.find_element(By.TAG_NAME, "body").text.lower()
    assert "error 403" in teks
