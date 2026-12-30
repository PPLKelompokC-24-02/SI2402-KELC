"""Functional browser tests for US-10 (Admin Monitoring Career Assessment) using an isolated, seeded SQLite database."""

import base64
import os
import secrets
import socket
import subprocess
from pathlib import Path
from urllib.error import URLError
from urllib.request import urlopen

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
SCREENSHOT_DIR = Path(__file__).resolve().parent / "screenshots"
MONITORING_PATH = "/admin/assessment/results"
TIMEOUT = 20

ADMIN_EMAIL = "admin@careercompass.test"
ASSESSOR_EMAIL = "assessor@careercompass.test"
PUBLISHED_STUDENT_NAME = "Mahasiswa Demo"
PUBLISHED_STUDENT_EMAIL = "mahasiswa@careercompass.test"
ASSESSOR_NAME = "Assessor Career Compass"

SCORE_TEXT = "88.5"
EVALUATION = "Mahasiswa menunjukkan kemampuan analisis kebutuhan bisnis dan pemodelan sistem yang sangat baik."
FEEDBACK = "Pertahankan performa akademik dan perbanyak portofolio proyek analisis data."
RECOMMENDATION = "Direkomendasikan meniti karier sebagai Data Analyst atau Business Analyst."
RECOMMENDED_CATEGORY = "Data & Analytics"
RECOMMENDED_PROFESSION = "Data Analyst"

DRAFT_STUDENT = ("Rina Draft", "rina.draft@careercompass.test")
UNDER_REVIEW_STUDENT = ("Budi Review", "budi.review@careercompass.test")
REVISION_STUDENT = ("Sari Revisi", "sari.revisi@careercompass.test")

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


@pytest.fixture
def application(tmp_path):
    """Siapkan database SQLite sementara, jalankan migrasi & seeder, lalu nyalakan server Laravel sementara."""
    database = tmp_path / "assessment.sqlite"
    database.touch()
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        port = listener.getsockname()[1]

    url = f"http://127.0.0.1:{port}"
    password = f"Test-{secrets.token_hex(10)}!"
    env = {
        **os.environ,
        "APP_ENV": "local",
        "APP_URL": url,
        "APP_KEY": "base64:" + base64.b64encode(os.urandom(32)).decode(),
        "APP_CONFIG_CACHE": str(tmp_path / "config.php"),
        "APP_ROUTES_CACHE": str(tmp_path / "routes.php"),
        "DB_CONNECTION": "sqlite",
        "DB_DATABASE": str(database),
        "DB_URL": "",
        "SESSION_DRIVER": "database",
        "CACHE_STORE": "array",
        "SANCTUM_STATEFUL_DOMAINS": f"127.0.0.1:{port}",
        "DEMO_USER_PASSWORD": password,
    }
    php = os.getenv("PHP_BINARY", "php")
    subprocess.run(
        [php, "artisan", "migrate", "--database=sqlite", "--seed", "--no-interaction"],
        cwd=ROOT,
        env=env,
        check=True,
    )

    def server_ready(server):
        if server.poll() is not None:
            pytest.fail(f"Laravel berhenti. Lihat {tmp_path / 'server.log'}")
        try:
            with urlopen(url + "/login", timeout=2) as response:
                return response.status == 200
        except (URLError, TimeoutError):
            return False

    with (tmp_path / "server.log").open("w", encoding="utf-8") as log:
        server = subprocess.Popen(
            [
                php,
                "-S",
                f"127.0.0.1:{port}",
                str(ROOT / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"),
            ],
            cwd=ROOT / "public",
            env=env,
            stdout=log,
            stderr=subprocess.STDOUT,
        )
        try:
            WebDriverWait(server, 30, poll_frequency=0.25).until(
                server_ready,
                f"Laravel belum siap. Lihat {tmp_path / 'server.log'}",
            )
            yield url, password, env, tmp_path
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()


@pytest.fixture
def browser(application, request):
    """Buka Chrome WebDriver per pengujian, simpan screenshot hasil/kegagalan, lalu tutup browser."""
    options = webdriver.ChromeOptions()
    options.add_argument("--window-size=1440,1000")

    if os.getenv("SELENIUM_HEADLESS", "0") == "1":
        options.add_argument("--headless=new")

    if binary := os.getenv("CHROME_BINARY"):
        options.binary_location = binary

    service = Service(os.environ["CHROMEDRIVER"]) if os.getenv("CHROMEDRIVER") else Service()
    driver = webdriver.Chrome(service=service, options=options)

    try:
        yield driver
    finally:
        filename = TEST_CASE_SCREENSHOTS.get(request.node.originalname)
        if filename:
            SCREENSHOT_DIR.mkdir(parents=True, exist_ok=True)
            try:
                driver.save_screenshot(str(SCREENSHOT_DIR / filename))
            except Exception:
                pass
        driver.quit()


def prepare_assessment_data(application, include_unpublished=False):
    """Siapkan data evaluasi Published (dan non-Published jika diperlukan) pada SQLite sementara."""
    _, password, env, directory = application
    script = directory / "prepare-us10-data.php"
    script.write_text(
        r"""<?php
use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Profession;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use App\Services\PublishAssessmentResult;
use App\Services\SubmitAssessmentSubmission;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$questions = AssessmentQuestion::with('options')->where('is_active', true)->orderBy('id')->get();
if ($questions->count() < 2) {
    throw new RuntimeException('Bank soal assessment belum lengkap.');
}

$submitStudent = function (User $student) use ($app, $questions): AssessmentDraft {
    $draft = $student->assessmentDrafts()->create();
    foreach ($questions as $question) {
        $draft->answers()->create([
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $question->options->firstOrFail()->id,
        ]);
    }

    StudentAcademicRecord::create([
        'user_id' => $student->id,
        'semester' => 3,
        'academic_term' => '2025/2026 Ganjil',
        'course_code' => 'SI301',
        'course_name' => 'Analisis Sistem Informasi',
        'sks' => 3,
        'grade' => 'A',
    ]);

    return $app->make(SubmitAssessmentSubmission::class)->submit($student);
};

// 1. Hasil evaluasi berstatus Published menggunakan mahasiswa demo seeder
$student = User::where('email', 'mahasiswa@careercompass.test')->firstOrFail();
$submission = $submitStudent($student);
$assessor = $submission->assessor;
$profession = Profession::where('name', 'Data Analyst')->firstOrFail();

$submission->evaluations()->create([
    'submission_version' => $submission->version,
    'assessor_id' => $assessor->id,
    'score' => (float) $argv[1],
    'evaluation_notes' => $argv[2],
    'feedback' => $argv[3],
    'career_recommendation' => $argv[4],
    'recommended_career_category_id' => $profession->career_category_id,
    'recommended_profession_id' => $profession->id,
    'evaluated_at' => now(),
]);
$app->make(PublishAssessmentResult::class)->publish($submission, $assessor);

// 2. Data non-Published (DRAFT, UNDER_REVIEW, REVISION_REQUIRED) untuk menguji filter AC-04
if (($argv[5] ?? '0') === '1') {
    $mahasiswaRole = Role::where('name', Role::MAHASISWA)->firstOrFail();
    $password = config('career_compass.demo_password');

    $createStudent = function (string $name, string $email) use ($mahasiswaRole, $password): User {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
        $user->role()->associate($mahasiswaRole);
        $user->save();

        return $user;
    };

    // Status DRAFT
    $draftStudent = $createStudent($argv[6], $argv[7]);
    $draftOnly = $draftStudent->assessmentDrafts()->create();
    $draftOnly->answers()->create([
        'assessment_question_id' => $questions->first()->id,
        'assessment_option_id' => $questions->first()->options->firstOrFail()->id,
    ]);

    // Status UNDER_REVIEW dengan evaluasi internal yang belum dipublikasikan
    $reviewStudent = $createStudent($argv[8], $argv[9]);
    $reviewSubmission = $submitStudent($reviewStudent);
    $reviewSubmission->evaluations()->create([
        'submission_version' => $reviewSubmission->version,
        'assessor_id' => $reviewSubmission->assessor_id,
        'score' => 72,
        'evaluation_notes' => 'Evaluasi internal yang belum dipublikasikan.',
        'feedback' => 'Feedback internal belum terbit.',
        'career_recommendation' => 'Rekomendasi internal belum terbit.',
        'evaluated_at' => now(),
    ]);

    // Status REVISION_REQUIRED
    $revisionStudent = $createStudent($argv[10], $argv[11]);
    $revisionSubmission = $submitStudent($revisionStudent);
    $revisionSubmission->update([
        'status' => AssessmentDraft::STATUS_REVISION_REQUIRED,
        'revision_notes' => 'Lengkapi KHS semester 4.',
    ]);
}
""",
        encoding="utf-8",
    )

    subprocess.run(
        [
            os.getenv("PHP_BINARY", "php"),
            str(script),
            SCORE_TEXT,
            EVALUATION,
            FEEDBACK,
            RECOMMENDATION,
            "1" if include_unpublished else "0",
            DRAFT_STUDENT[0],
            DRAFT_STUDENT[1],
            UNDER_REVIEW_STUDENT[0],
            UNDER_REVIEW_STUDENT[1],
            REVISION_STUDENT[0],
            REVISION_STUDENT[1],
        ],
        cwd=ROOT,
        env=env,
        check=True,
    )


@pytest.fixture
def published_assessment(application):
    prepare_assessment_data(application, include_unpublished=False)


@pytest.fixture
def mixed_assessments(application):
    prepare_assessment_data(application, include_unpublished=True)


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


def login_as(driver, application, email):
    url, password, _, _ = application
    driver.delete_all_cookies()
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
        pytest.fail(f"Login otomatis gagal: {errors[0]}")

    assert driver.current_url == home_url
    visible(driver, "#app-sidebar")
    return url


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
def test_tc_ass_001_admin_melihat_daftar_hasil_evaluasi_mahasiswa(application, published_assessment, browser):
    url = login_as(browser, application, ADMIN_EMAIL)
    assert "Monitoring Assessment" in visible(browser, "#app-sidebar").text

    # Step 1: Buka menu Monitoring Assessment melalui sidebar Admin.
    # Expected Result: Halaman Monitoring Assessment berhasil dibuka.
    open_monitoring_via_sidebar(browser)
    assert browser.current_url.startswith(url + MONITORING_PATH)
    assert visible(browser, "h1").text.strip() == "Monitoring Hasil Career Assessment"

    # Step 2: Amati tabel daftar hasil evaluasi mahasiswa.
    # Expected Result: Sistem menampilkan daftar mahasiswa beserta informasi hasil evaluasi yang tersedia dan berstatus Published.
    assert visible(browser, "[data-results]").is_displayed()
    assert visible(browser, "table.admin-results-table").is_displayed()
    rows = browser.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) == 1

    # Step 3: Periksa apakah data mahasiswa dan informasi ringkas tampil pada daftar.
    # Expected Result: Data hasil evaluasi yang dipublikasikan ditampilkan pada daftar monitoring.
    row = rows[0]
    assert row.find_element(By.CSS_SELECTOR, "[data-student-name]").text.strip() == PUBLISHED_STUDENT_NAME
    assert row.find_element(By.CSS_SELECTOR, "[data-student-email]").text.strip() == PUBLISHED_STUDENT_EMAIL
    assert row.find_element(By.CSS_SELECTOR, "[data-assessor-name]").text.strip() == ASSESSOR_NAME
    assert row.find_element(By.CSS_SELECTOR, "[data-published-at]").text.strip().endswith("WIB")
    assert row.find_element(By.CSS_SELECTOR, "[data-status]").text.strip() == "Published"


# Scenario ID: SC-10-02 – Detail Hasil Career Assessment
# Test Case ID: TC-ASS-002 – Membuka detail hasil evaluasi mahasiswa (AC-02)
# Type: Positive
# Test Case: Memastikan Admin dapat membuka detail hasil evaluasi mahasiswa dari daftar monitoring.
# Pre Condition: Admin sudah login dan berada pada halaman Monitoring Assessment. Terdapat minimal satu hasil evaluasi berstatus Published.
def test_tc_ass_002_admin_membuka_detail_hasil_evaluasi_mahasiswa(application, published_assessment, browser):
    login_as(browser, application, ADMIN_EMAIL)
    open_monitoring_via_sidebar(browser)
    visible(browser, "[data-results]")

    rows = browser.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) >= 1

    # Step 1: Pilih salah satu mahasiswa pada daftar monitoring.
    # Expected Result: Data mahasiswa yang dipilih dapat diidentifikasi.
    first_row = rows[0]
    selected_name = first_row.find_element(By.CSS_SELECTOR, "[data-student-name]").text.strip()
    selected_email = first_row.find_element(By.CSS_SELECTOR, "[data-student-email]").text.strip()
    assert selected_name == PUBLISHED_STUDENT_NAME
    assert selected_email == PUBLISHED_STUDENT_EMAIL

    # Step 2: Klik tombol atau tautan Lihat Detail pada baris mahasiswa tersebut.
    # Expected Result: Sistem membuka halaman detail hasil Career Assessment mahasiswa yang dipilih.
    detail_link = first_row.find_element(By.CSS_SELECTOR, "a[data-show]")
    assert detail_link.text.strip() == "Lihat Detail"
    expected_href = detail_link.get_attribute("href")
    detail_link.click()

    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(expected_href))
    assert f"{MONITORING_PATH}/" in browser.current_url
    wait_detail(browser)

    # Step 3: Amati halaman detail hasil evaluasi.
    # Expected Result: Detail hasil evaluasi ditampilkan sesuai mahasiswa yang dipilih.
    assert visible(browser, "h1").text.strip() == "Detail Hasil Career Assessment"
    assert visible(browser, "[data-detail] [data-student-name]").text.strip() == selected_name
    assert visible(browser, "[data-detail] [data-student-email]").text.strip() == selected_email


# Scenario ID: SC-10-03 – Informasi Hasil Evaluasi
# Test Case ID: TC-ASS-003 – Menampilkan nilai dan rekomendasi hasil evaluasi (AC-03)
# Type: Positive
# Test Case: Memastikan detail menampilkan nilai assessment, catatan evaluasi, feedback, dan rekomendasi karier dari Assessor.
# Pre Condition: Admin sudah login dan membuka detail hasil evaluasi mahasiswa yang telah dipublikasikan.
def test_tc_ass_003_menampilkan_nilai_dan_rekomendasi_hasil_evaluasi(application, published_assessment, browser):
    login_as(browser, application, ADMIN_EMAIL)
    open_monitoring_via_sidebar(browser)
    open_first_detail(browser)

    # Step 1: Periksa bagian nilai atau skor Career Assessment.
    # Expected Result: Sistem menampilkan nilai atau skor assessment mahasiswa sesuai data demo.
    assessment_section = visible(browser, 'section[aria-labelledby="section-assessment-heading"]')
    assert "Hasil Career Assessment" in assessment_section.text
    assert assessment_section.find_element(By.CSS_SELECTOR, "[data-score]").text.strip() == SCORE_TEXT

    # Step 2: Periksa bagian catatan evaluasi dan feedback Assessor.
    # Expected Result: Sistem menampilkan catatan evaluasi dan feedback yang diberikan Assessor.
    evaluation_section = visible(browser, 'section[aria-labelledby="section-evaluation-heading"]')
    assert "Catatan Evaluasi" in evaluation_section.text
    assert evaluation_section.find_element(By.CSS_SELECTOR, "[data-evaluation-notes]").text.strip() == EVALUATION

    feedback_section = visible(browser, 'section[aria-labelledby="section-feedback-heading"]')
    assert "Feedback Assessor" in feedback_section.text
    assert feedback_section.find_element(By.CSS_SELECTOR, "[data-feedback]").text.strip() == FEEDBACK

    # Step 3: Periksa bagian rekomendasi karier.
    # Expected Result: Sistem menampilkan rekomendasi karier yang diberikan Assessor.
    recommendation_section = visible(browser, 'section[aria-labelledby="section-recommendation-heading"]')
    assert "Rekomendasi Karier" in recommendation_section.text
    assert not recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-empty]").is_displayed()
    assert recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-category]").text.strip() == RECOMMENDED_CATEGORY
    assert recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-profession]").text.strip() == RECOMMENDED_PROFESSION
    assert recommendation_section.find_element(By.CSS_SELECTOR, "[data-rec-notes]").text.strip() == RECOMMENDATION


# Scenario ID: SC-10-04 – Filter Hasil Published
# Test Case ID: TC-ASS-004 – Hanya menampilkan hasil evaluasi berstatus Published (AC-04)
# Type: Positive
# Test Case: Memastikan daftar monitoring hanya menampilkan hasil evaluasi yang telah berstatus Published.
# Pre Condition: Admin sudah login dan berada pada halaman Monitoring Assessment. Tersedia data Published dan non-Published di database sementara.
def test_tc_ass_004_hanya_menampilkan_hasil_evaluasi_published(application, mixed_assessments, browser):
    login_as(browser, application, ADMIN_EMAIL)

    # Step 1: Buka halaman Monitoring Assessment.
    # Expected Result: Halaman daftar hasil evaluasi ditampilkan.
    open_monitoring_via_sidebar(browser)
    assert visible(browser, "h1").text.strip() == "Monitoring Hasil Career Assessment"
    assert visible(browser, "[data-results]").is_displayed()

    # Step 2: Amati data dan status hasil evaluasi pada daftar monitoring.
    # Expected Result: Daftar hanya menampilkan hasil evaluasi berstatus Published.
    rows = browser.find_elements(By.CSS_SELECTOR, "tbody[data-rows] tr")
    assert len(rows) == 1
    assert rows[0].find_element(By.CSS_SELECTOR, "[data-student-name]").text.strip() == PUBLISHED_STUDENT_NAME
    assert rows[0].find_element(By.CSS_SELECTOR, "[data-student-email]").text.strip() == PUBLISHED_STUDENT_EMAIL
    status_badge = rows[0].find_element(By.CSS_SELECTOR, "[data-status]")
    assert status_badge.text.strip() == "Published"
    assert "profession-status--published" in (status_badge.get_attribute("class") or "")

    # Step 3: Pastikan hasil evaluasi yang belum dipublikasikan tidak muncul pada daftar.
    # Expected Result: Data berstatus DRAFT, UNDER_REVIEW, dan REVISION_REQUIRED tidak ditampilkan.
    table_text = visible(browser, "table.admin-results-table tbody").text
    for forbidden_status in NON_PUBLISHED_LABELS:
        assert forbidden_status not in table_text

    for name, email in (DRAFT_STUDENT, UNDER_REVIEW_STUDENT, REVISION_STUDENT):
        assert name not in table_text
        assert email not in table_text

    api_payload = browser.execute_async_script(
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
    items = api_payload["body"].get("data", [])
    assert len(items) == 1
    assert items[0].get("status") == "PUBLISHED"
    assert items[0].get("student", {}).get("email") == PUBLISHED_STUDENT_EMAIL


# Scenario ID: SC-10-05 – Hak Akses Read-Only
# Test Case ID: TC-ASS-005 – Memastikan detail hasil evaluasi bersifat read-only (AC-05)
# Type: Negative
# Test Case: Memastikan Admin hanya dapat melihat hasil evaluasi dan tidak dapat mengubah nilai, catatan, feedback, atau rekomendasi Assessor.
# Pre Condition: Admin sudah login dan membuka halaman detail hasil evaluasi mahasiswa yang telah dipublikasikan.
def test_tc_ass_005_detail_hasil_evaluasi_bersifat_read_only(application, published_assessment, browser):
    login_as(browser, application, ADMIN_EMAIL)
    open_monitoring_via_sidebar(browser)
    open_first_detail(browser)

    # Step 1: Periksa bagian nilai assessment.
    # Expected Result: Nilai assessment ditampilkan tanpa kontrol untuk mengubah nilai.
    assessment_section = visible(browser, 'section[aria-labelledby="section-assessment-heading"]')
    assert assessment_section.find_element(By.CSS_SELECTOR, "[data-score]").text.strip() == SCORE_TEXT
    assert_no_editable_controls(assessment_section)

    # Step 2: Periksa bagian catatan evaluasi dan feedback.
    # Expected Result: Catatan evaluasi dan feedback ditampilkan dalam bentuk baca-saja.
    evaluation_section = visible(browser, 'section[aria-labelledby="section-evaluation-heading"]')
    feedback_section = visible(browser, 'section[aria-labelledby="section-feedback-heading"]')
    assert_no_editable_controls(evaluation_section)
    assert_no_editable_controls(feedback_section)

    # Step 3: Periksa bagian rekomendasi karier dan seluruh kontrol pada halaman.
    # Expected Result: Tidak tersedia tombol atau field untuk mengubah hasil evaluasi maupun rekomendasi Assessor.
    recommendation_section = visible(browser, 'section[aria-labelledby="section-recommendation-heading"]')
    assert_no_editable_controls(recommendation_section)

    detail_container = visible(browser, "[data-detail]")
    assert_no_editable_controls(detail_container)

    detail_text = detail_container.text
    for forbidden_action in ("Ubah Nilai", "Edit Evaluasi", "Simpan Perubahan", "Publikasikan Ulang"):
        assert forbidden_action not in detail_text

    assert visible(browser, ".admin-result-footer-actions a").text.strip() == "Kembali ke Monitoring Assessment"


# Scenario ID: SC-10-06 – Pembatasan Hak Akses Monitoring
# Test Case ID: TC-ASS-006 – Membatasi akses halaman monitoring untuk Admin (AC-06)
# Type: Negative
# Test Case: Memastikan halaman Monitoring Hasil Career Assessment hanya dapat diakses oleh pengguna dengan kewenangan Admin.
# Pre Condition: Tersedia akun pengguna non-Admin (Assessor) pada database seeder.
def test_tc_ass_006_membatasi_akses_halaman_monitoring_untuk_admin(application, browser):
    # Step 1: Login menggunakan akun non-Admin (Assessor).
    # Expected Result: Pengguna berhasil masuk menggunakan akun non-Admin.
    url = login_as(browser, application, ASSESSOR_EMAIL)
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
