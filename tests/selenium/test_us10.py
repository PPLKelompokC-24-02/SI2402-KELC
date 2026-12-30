"""Functional browser tests for US-10 (Monitoring Hasil Career Assessment) using Selenium and pytest."""

import json
import os
import subprocess
from functools import lru_cache
from pathlib import Path

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

try:
    from dotenv import load_dotenv
except ImportError:
    load_dotenv = None


ROOT = Path(__file__).resolve().parents[2]
SCREENSHOT_DIR = Path(__file__).resolve().parent / "screenshots"
MONITORING_PATH = "/admin/assessment/results"
TIMEOUT = 20

NON_PUBLISHED_LABELS = (
    "DRAFT",
    "UNDER_REVIEW",
    "REVISION_REQUIRED",
    "Sedang Ditinjau",
    "Perlu Revisi",
    "Belum Dipublikasikan",
)

TEST_CASE_SCREENSHOTS = {
    "test_tc_ass_001_admin_melihat_daftar_hasil_evaluasi_mahasiswa": "TC-ASS-001.png",
    "test_tc_ass_002_admin_membuka_detail_hasil_evaluasi_mahasiswa": "TC-ASS-002.png",
    "test_tc_ass_003_menampilkan_nilai_dan_rekomendasi_hasil_evaluasi": "TC-ASS-003.png",
    "test_tc_ass_004_hanya_menampilkan_hasil_evaluasi_published": "TC-ASS-004.png",
    "test_tc_ass_005_detail_hasil_evaluasi_bersifat_read_only": "TC-ASS-005.png",
    "test_tc_ass_006_membatasi_akses_halaman_monitoring_untuk_admin": "TC-ASS-006.png",
}


def load_project_env():
    """Muat file .env lokal via python-dotenv (atau parser fallback jika belum terpasang)."""
    env_file = ROOT / ".env"
    if not env_file.is_file():
        return

    if load_dotenv is not None:
        load_dotenv(env_file, override=False)
        return

    for raw_line in env_file.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        key = key.strip()
        value = value.strip().strip('"').strip("'")
        if key and value and not os.getenv(key):
            os.environ[key] = value


load_project_env()


def base_url():
    return os.getenv("BASE_URL", "http://127.0.0.1:8000").rstrip("/")


@lru_cache(maxsize=1)
def project_demo_credentials():
    """Baca kredensial seeder dari konfigurasi Laravel (DemoUserSeeder & config/career_compass.php)."""
    php = os.getenv("PHP_BINARY", "php")
    script = (
        "require 'vendor/autoload.php';"
        "$app = require 'bootstrap/app.php';"
        "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"
        "echo json_encode(["
        "'ADMIN' => ['email' => App\\Models\\Role::ADMIN.'@careercompass.test', 'password' => config('career_compass.demo_password')],"
        "'ASSESSOR' => ['email' => App\\Models\\Role::ASSESSOR.'@careercompass.test', 'password' => config('career_compass.demo_password')]"
        "]);"
    )
    output = subprocess.check_output([php, "-r", script], cwd=ROOT, text=True)
    return json.loads(output)


def credentials(role_prefix):
    """Ambil kredensial sesuai role dari env/.env atau konfigurasi seeder tanpa hardcode password."""
    email = os.getenv(f"{role_prefix}_EMAIL", "").strip()
    password = os.getenv(f"{role_prefix}_PASSWORD", "")

    if not email or not password:
        defaults = project_demo_credentials().get(role_prefix, {})
        email = email or str(defaults.get("email", "")).strip()
        password = password or str(defaults.get("password", ""))

    if not email or not password:
        pytest.fail(
            f"Kredensial {role_prefix} ({role_prefix}_EMAIL / {role_prefix}_PASSWORD) tidak tersedia."
        )

    return email, password


@pytest.fixture(scope="session")
def browser():
    options = webdriver.ChromeOptions()
    options.add_argument("--window-size=1440,1000")

    if os.getenv("SELENIUM_HEADLESS", "0") == "1":
        options.add_argument("--headless=new")

    if binary := os.getenv("CHROME_BINARY"):
        options.binary_location = binary

    service = (
        Service(os.environ["CHROMEDRIVER"])
        if os.getenv("CHROMEDRIVER")
        else Service()
    )

    driver = webdriver.Chrome(service=service, options=options)

    try:
        yield driver
    finally:
        driver.quit()


@pytest.fixture(autouse=True)
def screenshot_evidence(request, browser):
    """Simpan screenshot setelah setiap test case selesai (PASSED maupun FAILED) sebelum browser ditutup."""
    try:
        yield
    finally:
        filename = TEST_CASE_SCREENSHOTS.get(request.node.originalname)
        if filename:
            SCREENSHOT_DIR.mkdir(parents=True, exist_ok=True)
            try:
                browser.save_screenshot(str(SCREENSHOT_DIR / filename))
            except Exception:
                pass


def visible(driver, selector):
    return WebDriverWait(driver, TIMEOUT).until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, selector))
    )


def click(driver, selector):
    WebDriverWait(driver, TIMEOUT).until(
        EC.element_to_be_clickable((By.CSS_SELECTOR, selector))
    ).click()


def fill(driver, selector, value):
    field = visible(driver, selector)
    field.clear()
    if value:
        field.send_keys(value)


def login(driver, role_prefix, reuse_session=False):
    url = base_url()
    if reuse_session and getattr(driver, "_current_role", None) == role_prefix:
        driver.get(url + "/home")
        if driver.current_url == url + "/home":
            visible(driver, "#app-sidebar")
            return url

    email, password = credentials(role_prefix)
    driver.delete_all_cookies()
    driver._current_role = None
    driver.get(url + "/login")
    fill(driver, "#email", email)
    fill(driver, "#password", password)
    click(driver, "[data-auth-form] button[type='submit']")

    home_url = url + "/home"
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: d.current_url == home_url
        or any(el.is_displayed() for el in d.find_elements(By.CSS_SELECTOR, "[data-form-error]"))
    )

    errors = [el.text.strip() for el in driver.find_elements(By.CSS_SELECTOR, "[data-form-error]") if el.is_displayed()]
    if errors:
        pytest.fail(f"Login otomatis {role_prefix} gagal: {errors[0]}")

    assert driver.current_url == home_url
    visible(driver, "#app-sidebar")
    driver._current_role = role_prefix
    return url


@pytest.fixture
def admin(browser):
    url = login(browser, "ADMIN", reuse_session=True)
    return browser, url


def wait_list(driver):
    visible(driver, "[data-admin-results='index']")
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: any(
            d.find_element(By.CSS_SELECTOR, selector).is_displayed()
            for selector in ("[data-results]", "[data-empty]", "[data-read-error]")
        )
    )
    error = driver.find_element(By.CSS_SELECTOR, "[data-read-error]")
    assert not error.is_displayed(), error.text


def wait_detail(driver):
    visible(driver, "[data-admin-results='show']")
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: any(
            d.find_element(By.CSS_SELECTOR, selector).is_displayed()
            for selector in ("[data-detail]", "[data-read-error]")
        )
    )
    error = driver.find_element(By.CSS_SELECTOR, "[data-read-error]")
    assert not error.is_displayed(), error.text


def open_monitoring_via_sidebar(driver):
    click(driver, f'#app-sidebar a[href$="{MONITORING_PATH}"]')
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(MONITORING_PATH))
    wait_list(driver)


def open_first_detail(driver):
    assert visible(driver, "[data-results]").is_displayed()
    rows = driver.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) >= 1, "Minimal harus ada satu hasil evaluasi berstatus Published."
    detail_link = rows[0].find_element(By.CSS_SELECTOR, "a[data-show]")
    expected_href = detail_link.get_attribute("href")
    detail_link.click()
    WebDriverWait(driver, TIMEOUT).until(EC.url_to_be(expected_href))
    wait_detail(driver)
    return rows


def assert_no_editable_controls(section):
    controls = section.find_elements(
        By.CSS_SELECTOR,
        "form, input, textarea, select, button, [contenteditable='true']",
    )
    assert controls == []


# Scenario ID: SC-10-01 – Monitoring Hasil Career Assessment
# Test Case ID: TC-ASS-001 – Melihat daftar hasil evaluasi mahasiswa (AC-01)
# Type: Positive
# Test Case: Memastikan Admin dapat melihat daftar mahasiswa yang memiliki hasil Career Assessment yang telah dipublikasikan.
# Pre Condition: Admin sudah login dan memiliki hak akses ke menu Monitoring Assessment.
def test_tc_ass_001_admin_melihat_daftar_hasil_evaluasi_mahasiswa(admin):
    driver, url = admin
    assert "Monitoring Assessment" in visible(driver, "#app-sidebar").text

    # Step 1: Buka menu Monitoring Assessment melalui sidebar Admin.
    # Expected Result: Halaman Monitoring Assessment berhasil dibuka.
    open_monitoring_via_sidebar(driver)
    assert driver.current_url.startswith(url + MONITORING_PATH)
    assert visible(driver, "h1").text.strip() == "Monitoring Hasil Career Assessment"

    # Step 2: Amati tabel daftar hasil evaluasi mahasiswa.
    # Expected Result: Sistem menampilkan daftar mahasiswa beserta informasi hasil evaluasi yang tersedia dan berstatus Published.
    assert visible(driver, "[data-results]").is_displayed()
    assert visible(driver, "table.admin-results-table").is_displayed()
    rows = driver.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) >= 1, "Tidak ditemukan baris hasil evaluasi berstatus Published pada tabel monitoring."

    # Step 3: Periksa apakah data mahasiswa dan informasi ringkas tampil pada daftar.
    # Expected Result: Data hasil evaluasi yang dipublikasikan ditampilkan pada daftar monitoring.
    for row in rows:
        student_name = row.find_element(By.CSS_SELECTOR, "[data-student-name]").text.strip()
        student_email = row.find_element(By.CSS_SELECTOR, "[data-student-email]").text.strip()
        assessor_name = row.find_element(By.CSS_SELECTOR, "[data-assessor-name]").text.strip()
        published_at = row.find_element(By.CSS_SELECTOR, "[data-published-at]").text.strip()
        status_text = row.find_element(By.CSS_SELECTOR, "[data-status]").text.strip()

        assert student_name != ""
        assert "@" in student_email
        assert assessor_name != ""
        assert published_at != ""
        assert status_text == "Published"


# Scenario ID: SC-10-02 – Detail Hasil Career Assessment
# Test Case ID: TC-ASS-002 – Membuka detail hasil evaluasi mahasiswa (AC-02)
# Type: Positive
# Test Case: Memastikan Admin dapat membuka detail hasil evaluasi mahasiswa dari daftar monitoring.
# Pre Condition: Admin sudah login dan berada pada halaman Monitoring Assessment. Terdapat minimal satu hasil evaluasi berstatus Published.
def test_tc_ass_002_admin_membuka_detail_hasil_evaluasi_mahasiswa(admin):
    driver, _ = admin
    open_monitoring_via_sidebar(driver)
    visible(driver, "[data-results]")

    rows = driver.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) >= 1, "Minimal harus ada satu hasil evaluasi berstatus Published."

    # Step 1: Pilih salah satu mahasiswa pada daftar monitoring.
    # Expected Result: Data mahasiswa yang dipilih dapat diidentifikasi.
    first_row = rows[0]
    selected_name = first_row.find_element(By.CSS_SELECTOR, "[data-student-name]").text.strip()
    selected_email = first_row.find_element(By.CSS_SELECTOR, "[data-student-email]").text.strip()
    assert selected_name != ""
    assert "@" in selected_email

    # Step 2: Klik tombol atau tautan Lihat Detail pada baris mahasiswa tersebut.
    # Expected Result: Sistem membuka halaman detail hasil Career Assessment mahasiswa yang dipilih.
    detail_link = first_row.find_element(By.CSS_SELECTOR, "a[data-show]")
    assert detail_link.text.strip() == "Lihat Detail"
    expected_href = detail_link.get_attribute("href")
    detail_link.click()

    WebDriverWait(driver, TIMEOUT).until(EC.url_to_be(expected_href))
    assert f"{MONITORING_PATH}/" in driver.current_url
    wait_detail(driver)

    # Step 3: Amati halaman detail hasil evaluasi.
    # Expected Result: Detail hasil evaluasi ditampilkan sesuai mahasiswa yang dipilih.
    assert visible(driver, "h1").text.strip() == "Detail Hasil Career Assessment"
    assert visible(driver, "[data-detail] [data-student-name]").text.strip() == selected_name
    assert visible(driver, "[data-detail] [data-student-email]").text.strip() == selected_email


# Scenario ID: SC-10-03 – Informasi Hasil Evaluasi
# Test Case ID: TC-ASS-003 – Menampilkan nilai dan rekomendasi hasil evaluasi (AC-03)
# Type: Positive
# Test Case: Memastikan detail menampilkan nilai assessment, catatan evaluasi, feedback, dan rekomendasi karier dari Assessor.
# Pre Condition: Admin sudah login dan membuka detail hasil evaluasi mahasiswa yang telah dipublikasikan.
def test_tc_ass_003_menampilkan_nilai_dan_rekomendasi_hasil_evaluasi(admin):
    driver, _ = admin
    open_monitoring_via_sidebar(driver)
    open_first_detail(driver)

    # Step 1: Periksa bagian nilai atau skor Career Assessment.
    # Expected Result: Sistem menampilkan nilai atau skor assessment mahasiswa.
    assessment_section = visible(driver, 'section[aria-labelledby="section-assessment-heading"]')
    assert "Hasil Career Assessment" in assessment_section.text
    score_text = assessment_section.find_element(By.CSS_SELECTOR, "[data-score]").text.strip()
    assert score_text != "", "Bagian nilai assessment tidak menampilkan nilai atau status penilaian."

    # Step 2: Periksa bagian catatan evaluasi dan feedback Assessor.
    # Expected Result: Sistem menampilkan catatan evaluasi dan feedback yang diberikan Assessor.
    evaluation_section = visible(driver, 'section[aria-labelledby="section-evaluation-heading"]')
    assert "Catatan Evaluasi" in evaluation_section.text
    evaluation_notes = evaluation_section.find_element(By.CSS_SELECTOR, "[data-evaluation-notes]")
    assert evaluation_notes.is_displayed() and evaluation_notes.text.strip() != ""

    feedback_section = visible(driver, 'section[aria-labelledby="section-feedback-heading"]')
    assert "Feedback Assessor" in feedback_section.text
    feedback_text = feedback_section.find_element(By.CSS_SELECTOR, "[data-feedback]")
    assert feedback_text.is_displayed() and feedback_text.text.strip() != ""

    # Step 3: Periksa bagian rekomendasi karier.
    # Expected Result: Sistem menampilkan rekomendasi karier yang diberikan Assessor.
    recommendation_section = visible(driver, 'section[aria-labelledby="section-recommendation-heading"]')
    assert "Rekomendasi Karier" in recommendation_section.text
    assert not recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-empty]").is_displayed()

    has_category = recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-category-wrap]").is_displayed()
    has_profession = recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-profession-wrap]").is_displayed()
    has_notes = recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-notes-wrap]").is_displayed()
    assert has_category or has_profession or has_notes


# Scenario ID: SC-10-04 – Filter Hasil Published
# Test Case ID: TC-ASS-004 – Hanya menampilkan hasil evaluasi berstatus Published (AC-04)
# Type: Positive
# Test Case: Memastikan daftar monitoring hanya menampilkan hasil evaluasi yang telah berstatus Published.
# Pre Condition: Admin sudah login dan berada pada halaman Monitoring Assessment. Tersedia data evaluasi dengan status Published.
def test_tc_ass_004_hanya_menampilkan_hasil_evaluasi_published(admin):
    driver, _ = admin

    # Step 1: Buka halaman Monitoring Assessment.
    # Expected Result: Halaman daftar hasil evaluasi ditampilkan.
    open_monitoring_via_sidebar(driver)
    assert visible(driver, "h1").text.strip() == "Monitoring Hasil Career Assessment"
    assert visible(driver, "[data-results]").is_displayed()

    # Step 2: Amati data dan status hasil evaluasi pada daftar monitoring.
    # Expected Result: Daftar hanya menampilkan hasil evaluasi berstatus Published.
    rows = driver.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) >= 1, "Tidak ada data hasil evaluasi berstatus Published pada daftar monitoring."
    for row in rows:
        status_badge = row.find_element(By.CSS_SELECTOR, "[data-status]")
        assert status_badge.text.strip() == "Published"
        assert "profession-status--published" in (status_badge.get_attribute("class") or "")

    # Step 3: Pastikan hasil evaluasi yang belum dipublikasikan tidak muncul pada daftar.
    # Expected Result: Hasil evaluasi yang belum berstatus Published tidak ditampilkan.
    table_text = visible(driver, "table.admin-results-table tbody").text
    for forbidden_status in NON_PUBLISHED_LABELS:
        assert forbidden_status not in table_text

    api_payload = driver.execute_async_script(
        """
        const done = arguments[arguments.length - 1];
        fetch('/api/admin/assessment/results', {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(r => r.json().then(body => done({ status: r.status, body })))
        .catch(err => done({ error: String(err) }));
        """
    )
    assert api_payload.get("status") == 200
    for item in api_payload["body"].get("data", []):
        assert item.get("status") == "PUBLISHED"
        assert item.get("published_at") is not None

    if unpublished_email := os.getenv("UNPUBLISHED_STUDENT_EMAIL", "").strip():
        assert unpublished_email not in table_text


# Scenario ID: SC-10-05 – Hak Akses Read-Only
# Test Case ID: TC-ASS-005 – Memastikan detail hasil evaluasi bersifat read-only (AC-05)
# Type: Negative
# Test Case: Memastikan Admin hanya dapat melihat hasil evaluasi dan tidak dapat mengubah nilai, catatan, feedback, atau rekomendasi Assessor.
# Pre Condition: Admin sudah login dan membuka halaman detail hasil evaluasi mahasiswa yang telah dipublikasikan.
def test_tc_ass_005_detail_hasil_evaluasi_bersifat_read_only(admin):
    driver, _ = admin
    open_monitoring_via_sidebar(driver)
    open_first_detail(driver)

    # Step 1: Periksa bagian nilai assessment.
    # Expected Result: Nilai assessment ditampilkan tanpa kontrol untuk mengubah nilai.
    assessment_section = visible(driver, 'section[aria-labelledby="section-assessment-heading"]')
    assert assessment_section.find_element(By.CSS_SELECTOR, "[data-score]").text.strip() != ""
    assert_no_editable_controls(assessment_section)

    # Step 2: Periksa bagian catatan evaluasi dan feedback.
    # Expected Result: Catatan evaluasi dan feedback ditampilkan dalam bentuk baca-saja.
    evaluation_section = visible(driver, 'section[aria-labelledby="section-evaluation-heading"]')
    feedback_section = visible(driver, 'section[aria-labelledby="section-feedback-heading"]')
    assert_no_editable_controls(evaluation_section)
    assert_no_editable_controls(feedback_section)

    # Step 3: Periksa bagian rekomendasi karier dan seluruh kontrol pada halaman.
    # Expected Result: Tidak tersedia tombol atau field untuk mengubah hasil evaluasi maupun rekomendasi Assessor.
    recommendation_section = visible(driver, 'section[aria-labelledby="section-recommendation-heading"]')
    assert_no_editable_controls(recommendation_section)

    detail_container = visible(driver, "[data-detail]")
    assert_no_editable_controls(detail_container)

    detail_text = detail_container.text
    for forbidden_action in ("Ubah Nilai", "Edit Evaluasi", "Simpan Perubahan", "Publikasikan Ulang"):
        assert forbidden_action not in detail_text

    assert visible(driver, ".admin-result-footer-actions a").text.strip() == "Kembali ke Monitoring Assessment"


# Scenario ID: SC-10-06 – Pembatasan Hak Akses Monitoring
# Test Case ID: TC-ASS-006 – Membatasi akses halaman monitoring untuk Admin (AC-06)
# Type: Negative
# Test Case: Memastikan halaman Monitoring Hasil Career Assessment hanya dapat diakses oleh pengguna dengan kewenangan Admin.
# Pre Condition: Tersedia akun pengguna non-Admin (Assessor) pada database seeder.
def test_tc_ass_006_membatasi_akses_halaman_monitoring_untuk_admin(browser):
    # Step 1: Login menggunakan akun non-Admin (Assessor).
    # Expected Result: Pengguna berhasil masuk menggunakan akun non-Admin.
    url = login(browser, "ASSESSOR", reuse_session=False)
    assert browser.current_url == url + "/home"

    # Step 2: Periksa menu navigasi yang tersedia pada akun tersebut.
    # Expected Result: Menu Monitoring Assessment khusus Admin tidak ditampilkan pada navigasi pengguna non-Admin.
    sidebar = visible(browser, "#app-sidebar")
    assert "Monitoring Assessment" not in sidebar.text
    assert browser.find_elements(By.CSS_SELECTOR, f'#app-sidebar a[href$="{MONITORING_PATH}"]') == []

    # Step 3: Coba akses URL halaman Monitoring Assessment secara langsung.
    # Expected Result: Sistem menolak akses atau mengarahkan pengguna ke halaman yang sesuai dengan hak aksesnya.
    browser.get(url + MONITORING_PATH)
    WebDriverWait(browser, TIMEOUT).until(
        lambda d: d.execute_script("return document.readyState") == "complete"
    )

    assert browser.find_elements(By.CSS_SELECTOR, "[data-admin-results='index']") == []
    assert "Monitoring Hasil Career Assessment" not in browser.page_source
    page_text = browser.find_element(By.TAG_NAME, "body").text
    assert (
        "403" in page_text
        or "Anda tidak memiliki izin" in page_text
        or MONITORING_PATH not in browser.current_url
    )
