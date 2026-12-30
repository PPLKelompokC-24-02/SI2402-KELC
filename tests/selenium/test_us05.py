"""Functional browser tests for US-05 (Career Assessment Submission) using an isolated, seeded SQLite database."""

import base64
import json
import os
import secrets
import socket
import subprocess
from pathlib import Path
from urllib.error import URLError
from urllib.request import urlopen

import pytest
from selenium import webdriver
from selenium.common.exceptions import NoSuchElementException, StaleElementReferenceException
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
SCREENSHOT_DIR = Path(__file__).resolve().parent / "screenshots"
ASSESSMENT_PATH = "/assessment"
ASSESSMENT_FILL_PATH = "/assessment/fill"
ACADEMIC_PATH = "/academic-profile"
ASSESSOR_SUBMISSIONS_PATH = "/assessor/submissions"
TIMEOUT = 20

STUDENT_A_EMAIL = "mahasiswa@careercompass.test"
STUDENT_B_NAME = "Mahasiswa B Demo"
STUDENT_B_EMAIL = "mahasiswa.b@careercompass.test"
ASSESSOR_EMAIL = "assessor@careercompass.test"
OTHER_ASSESSOR_NAME = "Assessor Kedua Demo"
OTHER_ASSESSOR_EMAIL = "assessor.other@careercompass.test"

EXPECTED_INCOMPLETE_HEADING = "Pengajuan belum dapat dilakukan. Masih ada data yang perlu dilengkapi."
EXPECTED_INCOMPLETE_NOTICE = "Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap."
EXPECTED_SUBMIT_SUCCESS = (
    "Pengajuan berhasil dikirim. Career Assessment dan data akademik Anda sekarang sedang menunggu peninjauan Assessor."
)
EXPECTED_LOCKED_NOTICE = "Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini."
EXPECTED_MODAL_WARNING = (
    "Pastikan seluruh data Career Assessment dan Academic Profile & KHS sudah benar. "
    "Setelah pengajuan dikirim, data yang ditinjau akan dikunci selama proses review oleh Assessor."
)

TEST_CASE_SCREENSHOTS = {
    "test_tc_submission_001_memeriksa_kelengkapan_data": "TC-SUB-001.png",
    "test_tc_submission_002_menampilkan_data_belum_lengkap": "TC-SUB-002.png",
    "test_tc_submission_003_menolak_pengajuan_belum_lengkap": "TC-SUB-003.png",
    "test_tc_submission_004_menampilkan_ringkasan_dan_konfirmasi": "TC-SUB-004.png",
    "test_tc_submission_005_menyimpan_pengajuan_under_review": "TC-SUB-005.png",
    "test_tc_submission_006_akses_pengajuan_assessor": "TC-SUB-006.png",
    "test_tc_submission_007_pembatasan_edit_dan_revisi": "TC-SUB-007.png",
}


@pytest.fixture
def application(tmp_path):
    """Siapkan database SQLite sementara, jalankan migrasi & seeder, lalu nyalakan server Laravel sementara."""
    database = tmp_path / "submission_us05.sqlite"
    database.touch()

    port = 8000
    with socket.socket() as listener:
        try:
            listener.bind(("127.0.0.1", port))
        except OSError:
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
    """Buka Chrome WebDriver non-headless per pengujian, simpan screenshot evidence, lalu tutup browser."""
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


def run_php(application, filename, php_code, *args):
    """Jalankan script PHP terisolasi terhadap database SQLite sementara dan kembalikan output JSON."""
    _, _, env, directory = application
    script = directory / filename
    script.write_text(php_code, encoding="utf-8")
    output = subprocess.check_output(
        [os.getenv("PHP_BINARY", "php"), str(script), *[str(a) for a in args]],
        cwd=ROOT,
        env=env,
        text=True,
    )
    return json.loads(output)


def prepare_submission_state(
    application,
    skip_last_n=0,
    academic_mode="none",
    submit_under_review=False,
    create_student_b=False,
    create_other_assessor=False,
):
    """Siapkan state assessment US-03, KHS US-04, serta user terkait di SQLite sementara."""
    php_code = r"""<?php
use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use App\Services\SubmitAssessmentSubmission;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$studentA = User::where('email', 'mahasiswa@careercompass.test')->firstOrFail();
$questions = AssessmentQuestion::with(['category', 'options'])
    ->where('is_active', true)
    ->orderBy('code')
    ->orderBy('id')
    ->get()
    ->values();

if ($questions->count() < 3) {
    throw new RuntimeException('Bank soal US-01 aktif minimal harus memiliki 3 soal.');
}

AssessmentDraft::where('user_id', $studentA->id)->delete();
StudentAcademicRecord::where('user_id', $studentA->id)->delete();

$skipLastN = (int) ($argv[1] ?? 0);
$academicMode = (string) ($argv[2] ?? 'none');
$submitNow = ($argv[3] ?? '0') === '1';

$draft = AssessmentDraft::create([
    'user_id' => $studentA->id,
    'status' => AssessmentDraft::STATUS_DRAFT,
    'last_question_id' => $questions[0]->id,
    'last_saved_at' => now(),
]);

$answerCount = max(0, $questions->count() - $skipLastN);
foreach ($questions->take($answerCount) as $idx => $question) {
    $option = $question->options[$idx % $question->options->count()];
    AssessmentAnswer::create([
        'assessment_draft_id' => $draft->id,
        'assessment_question_id' => $question->id,
        'assessment_option_id' => $option->id,
    ]);
    $draft->update(['last_question_id' => $question->id]);
}

if ($academicMode === 'valid_one') {
    StudentAcademicRecord::create([
        'user_id' => $studentA->id,
        'semester' => 3,
        'academic_term' => '2025/2026 Ganjil',
        'course_code' => 'SI301',
        'course_name' => 'Analisis dan Perancangan Sistem Informasi',
        'sks' => 3,
        'grade' => 'A',
        'notes' => 'Memenuhi capaian pembelajaran mata kuliah.',
    ]);
} elseif ($academicMode === 'invalid') {
    StudentAcademicRecord::create([
        'user_id' => $studentA->id,
        'semester' => 99,
        'academic_term' => '2025/2026 Ganjil',
        'course_code' => 'INV01',
        'course_name' => 'Data Akademik Tidak Valid',
        'sks' => 0,
        'grade' => 'Z',
    ]);
}

if ($submitNow) {
    $draft = $app->make(SubmitAssessmentSubmission::class)->submit($studentA);
}

$makeUser = function (string $roleName, string $name, string $email): void {
    if (User::where('email', $email)->exists()) {
        return;
    }
    $role = Role::where('name', $roleName)->firstOrFail();
    $user = new User([
        'name' => $name,
        'email' => $email,
        'password' => config('career_compass.demo_password'),
    ]);
    $user->role()->associate($role);
    $user->save();
};

if (($argv[4] ?? '0') === '1') {
    $makeUser(Role::MAHASISWA, $argv[5], $argv[6]);
}
if (($argv[7] ?? '0') === '1') {
    $makeUser(Role::ASSESSOR, $argv[8], $argv[9]);
}

echo json_encode([
    'student_a_id' => $studentA->id,
    'student_a_name' => $studentA->name,
    'draft_id' => $draft->id,
    'status' => $draft->status,
    'active_count' => $questions->count(),
    'answered_count' => $answerCount,
    'q1_id' => $questions[0]->id,
    'q1_opt1_id' => $questions[0]->options[0]->id,
]);
"""
    return run_php(
        application,
        "prepare-us05-data.php",
        php_code,
        skip_last_n,
        academic_mode,
        "1" if submit_under_review else "0",
        "1" if create_student_b else "0",
        STUDENT_B_NAME,
        STUDENT_B_EMAIL,
        "1" if create_other_assessor else "0",
        OTHER_ASSESSOR_NAME,
        OTHER_ASSESSOR_EMAIL,
    )


def fetch_submission_db_state(application, email=STUDENT_A_EMAIL):
    """Baca status submission dan snapshot mahasiswa pada database SQLite sementara."""
    php_code = r"""<?php
use App\Models\AssessmentDraft;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::where('email', $argv[1])->firstOrFail();
$drafts = AssessmentDraft::with(['assessor'])
    ->where('user_id', $user->id)
    ->orderBy('id')
    ->get();
$latest = $drafts->last();

echo json_encode([
    'draft_count' => $drafts->count(),
    'id' => $latest?->id,
    'user_id' => $latest?->user_id,
    'status' => $latest?->status,
    'version' => $latest?->version,
    'assessor_email' => $latest?->assessor?->email,
    'submitted_at' => $latest?->submitted_at?->toISOString(),
    'revision_notes' => $latest?->revision_notes,
    'answer_snapshots_count' => $latest
        ? $latest->answerSnapshots()->where('version', $latest->version)->count()
        : 0,
    'academic_snapshots_count' => $latest
        ? $latest->academicSnapshots()->where('version', $latest->version)->count()
        : 0,
]);
"""
    return run_php(application, "inspect-us05-db.php", php_code, email)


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


def scroll_into_view(driver, element):
    driver.execute_script("arguments[0].scrollIntoView({block: 'center'});", element)


def login_as(driver, application, email):
    url, password, _, _ = application
    driver.delete_all_cookies()
    driver.get(url + "/login")
    fill(driver, "#email", email)
    fill(driver, "#password", password)
    click(driver, "[data-auth-form] button[type='submit']")

    home_url = url + "/home"
    WebDriverWait(
        driver,
        TIMEOUT,
        ignored_exceptions=(NoSuchElementException, StaleElementReferenceException),
    ).until(
        EC.any_of(
            EC.url_to_be(home_url),
            EC.visibility_of_element_located((By.CSS_SELECTOR, "[data-form-error]")),
        )
    )

    if driver.current_url != home_url:
        errors = [
            el.text.strip()
            for el in driver.find_elements(By.CSS_SELECTOR, "[data-form-error]")
            if el.is_displayed()
        ]
        if errors:
            pytest.fail(f"Login otomatis gagal: {errors[0]}")

    assert driver.current_url == home_url
    visible(driver, "#app-sidebar")
    return url


def logout_via_sidebar(driver):
    click(driver, "#app-sidebar button.nav-link--logout")
    visible(driver, "[data-auth-form]")


def open_assessment_via_sidebar(driver):
    click(driver, f'#app-sidebar a[href$="{ASSESSMENT_PATH}"]')
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(ASSESSMENT_PATH))
    visible(driver, '[aria-labelledby="hub-analysis-title"]')


# Scenario ID: SC-05-01 – Pemeriksaan kelengkapan data
# Test Case ID: TC-SUB-001 – Memeriksa kelengkapan Career Assessment dan Academic Profile & KHS (AC-01)
# Type: Positive
# Pre Condition: Mahasiswa login; sistem memeriksa kondisi belum lengkap hingga keduanya lengkap dan valid.
def test_tc_submission_001_memeriksa_kelengkapan_data(application, browser):
    # Fase 1: Assessment belum lengkap (kurang 2 soal) & KHS belum ada.
    prepare_submission_state(application, skip_last_n=2, academic_mode="none")
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)

    readiness = visible(browser, '[aria-labelledby="hub-analysis-title"]')
    scroll_into_view(browser, readiness)
    assert "Belum Lengkap" in readiness.text
    assert "Career Assessment Belum Lengkap" in readiness.text
    assert "Academic Profile & KHS Belum Lengkap" in readiness.text
    disabled_btn = readiness.find_element(By.CSS_SELECTOR, "button.sa-button--analysis-bar")
    assert not disabled_btn.is_enabled()

    # Fase 2: Lengkapi jawaban assessment + 1 mata kuliah KHS valid, lalu muat ulang halaman.
    prepare_submission_state(application, skip_last_n=0, academic_mode="valid_one")
    browser.refresh()
    readiness_ready = visible(browser, '[aria-labelledby="hub-analysis-title"]')
    scroll_into_view(browser, readiness_ready)

    assert "Siap Diajukan" in readiness_ready.text
    assert "Career Assessment Lengkap" in readiness_ready.text
    assert "Academic Profile & KHS Lengkap" in readiness_ready.text
    submit_btn = readiness_ready.find_element(By.CSS_SELECTOR, "[data-open-submit-modal]")
    assert submit_btn.is_enabled()
    assert "Submit for Review" in submit_btn.text


# Scenario ID: SC-05-02 – Menampilkan bagian yang belum lengkap
# Test Case ID: TC-SUB-002 – Menampilkan informasi spesifik bagian yang belum lengkap atau tidak valid (AC-02)
# Type: Negative
# Pre Condition: Assessment kurang 2 pertanyaan dan data KHS memiliki nilai/semester/SKS tidak valid.
def test_tc_submission_002_menampilkan_data_belum_lengkap(application, browser):
    prepare_submission_state(application, skip_last_n=2, academic_mode="invalid")
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)

    readiness = visible(browser, '[aria-labelledby="hub-analysis-title"]')
    scroll_into_view(browser, readiness)

    incomplete_box = visible(browser, ".sa-incomplete-box")
    assert EXPECTED_INCOMPLETE_HEADING in incomplete_box.text

    missing_items = incomplete_box.find_elements(By.CSS_SELECTOR, ".sa-missing-item")
    assert len(missing_items) == 2

    box_text = incomplete_box.text
    assert "Career Assessment" in box_text
    assert "2 pertanyaan belum dijawab" in box_text
    assert "Academic Profile & KHS" in box_text
    assert "Nilai KHS" in box_text or "Semester" in box_text

    # Pastikan tersedia tautan perbaikan menuju kedua halaman terkait
    links = [el.get_attribute("href") for el in incomplete_box.find_elements(By.CSS_SELECTOR, "a")]
    assert any(ASSESSMENT_FILL_PATH in href for href in links)
    assert any(ACADEMIC_PATH in href for href in links)


# Scenario ID: SC-05-03 – Menolak pengajuan yang belum lengkap
# Test Case ID: TC-SUB-003 – Server menolak pengajuan apabila data wajib belum lengkap (AC-03)
# Type: Negative
# Pre Condition: Assessment lengkap 50/50 tetapi data akademik/KHS masih kosong.
def test_tc_submission_003_menolak_pengajuan_belum_lengkap(application, browser):
    prepare_submission_state(application, skip_last_n=0, academic_mode="none")
    url = login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)

    # Tombol Submit for Review di UI nonaktif
    readiness = visible(browser, '[aria-labelledby="hub-analysis-title"]')
    submit_disabled = readiness.find_element(By.CSS_SELECTOR, "button.sa-button--analysis-bar")
    assert not submit_disabled.is_enabled()

    # Kirim POST /assessment/submit langsung dari browser untuk menguji penolakan server-side
    csrf_token = browser.find_element(By.CSS_SELECTOR, 'meta[name="csrf-token"]').get_attribute("content")
    browser.execute_script(
        """
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = arguments[0];
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = arguments[1];
        form.appendChild(token);
        document.body.appendChild(form);
        form.submit();
        """,
        url + "/assessment/submit",
        csrf_token,
    )

    error_notice = visible(browser, ".sa-notice--error")
    assert EXPECTED_INCOMPLETE_NOTICE in error_notice.text
    assert "Belum ada data mata kuliah dan nilai KHS yang dimasukkan." in error_notice.text

    db_state = fetch_submission_db_state(application)
    assert db_state["status"] == "DRAFT"
    assert db_state["submitted_at"] is None
    assert db_state["answer_snapshots_count"] == 0


# Scenario ID: SC-05-04 – Pemeriksaan ringkasan dan konfirmasi
# Test Case ID: TC-SUB-004 – Menampilkan ringkasan assessment & KHS dan modal konfirmasi sebelum kirim (AC-04)
# Type: Positive
# Pre Condition: Kedua bagian lengkap dan valid.
def test_tc_submission_004_menampilkan_ringkasan_dan_konfirmasi(application, browser):
    data = prepare_submission_state(application, skip_last_n=0, academic_mode="valid_one")
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)

    scroll_into_view(browser, visible(browser, "[data-open-submit-modal]"))
    click(browser, "[data-open-submit-modal]")

    modal = visible(browser, "[data-submit-modal]")
    assert visible(browser, "#submit-modal-title").text.strip() == "Konfirmasi Pengajuan Career Assessment"
    modal_text = modal.text
    assert f"Lengkap ({data['active_count']} dari {data['active_count']} jawaban valid)" in modal_text
    assert "Lengkap (1 Semester, 1 Mata Kuliah, 3 SKS)" in modal_text
    assert "Dikirimkan kepada Assessor untuk ditinjau" in modal_text
    assert EXPECTED_MODAL_WARNING in modal.find_element(By.ID, "submit-modal-desc").text

    # Uji klik Cancel: modal tertutup dan tidak mengirim pengajuan
    click(browser, "[data-close-submit-modal]")
    WebDriverWait(browser, TIMEOUT).until(
        lambda d: not d.find_element(By.CSS_SELECTOR, "[data-submit-modal]").is_displayed()
    )
    assert fetch_submission_db_state(application)["status"] == "DRAFT"

    # Buka kembali modal agar screenshot memperlihatkan ringkasan dan tombol Konfirmasi Pengajuan
    click(browser, "[data-open-submit-modal]")
    visible(browser, "[data-submit-modal]")
    assert visible(browser, "[data-confirm-submit-btn]").is_displayed()


# Scenario ID: SC-05-05 – Menyimpan pengajuan UNDER_REVIEW
# Test Case ID: TC-SUB-005 – Mahasiswa mengonfirmasi pengajuan dan status tersimpan sebagai UNDER_REVIEW (AC-05)
# Type: Positive
# Pre Condition: Mahasiswa login dengan jawaban assessment lengkap dan data KHS valid.
def test_tc_submission_005_menyimpan_pengajuan_under_review(application, browser):
    data = prepare_submission_state(application, skip_last_n=0, academic_mode="valid_one")
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)

    scroll_into_view(browser, visible(browser, "[data-open-submit-modal]"))
    click(browser, "[data-open-submit-modal]")
    visible(browser, "[data-submit-modal]")
    click(browser, "[data-confirm-submit-btn]")

    success_notice = visible(browser, ".sa-notice--success")
    assert EXPECTED_SUBMIT_SUCCESS in success_notice.text

    info_notice = visible(browser, ".sa-notice--info")
    assert "Status Pengajuan: UNDER_REVIEW" in info_notice.text

    # Pastikan status tetap UNDER_REVIEW setelah refresh halaman
    browser.refresh()
    submitted_box = visible(browser, ".sa-submitted-box")
    assert "Status: UNDER_REVIEW" in submitted_box.text
    assert browser.find_elements(By.CSS_SELECTOR, "[data-open-submit-modal]") == []

    db_state = fetch_submission_db_state(application)
    assert db_state["draft_count"] == 1
    assert db_state["user_id"] == data["student_a_id"]
    assert db_state["status"] == "UNDER_REVIEW"
    assert db_state["submitted_at"] is not None
    assert db_state["assessor_email"] == ASSESSOR_EMAIL
    assert db_state["answer_snapshots_count"] == data["active_count"]
    assert db_state["academic_snapshots_count"] == 1


# Scenario ID: SC-05-06 – Akses pengajuan oleh Assessor berwenang
# Test Case ID: TC-SUB-006 – Assessor berwenang membuka daftar dan detail pengajuan; role lain ditolak (AC-06)
# Type: Positive & Negative AuthZ
# Pre Condition: Mahasiswa A memiliki submission UNDER_REVIEW yang ditugaskan ke assessor@careercompass.test.
def test_tc_submission_006_akses_pengajuan_assessor(application, browser):
    data = prepare_submission_state(
        application,
        skip_last_n=0,
        academic_mode="valid_one",
        submit_under_review=True,
        create_student_b=True,
        create_other_assessor=True,
    )
    submission_id = data["draft_id"]

    # Step 1: Mahasiswa B tidak boleh membuka endpoint Assessor maupun detail pengajuan Mahasiswa A
    url = login_as(browser, application, STUDENT_B_EMAIL)
    for forbidden_url in (
        f"{url}{ASSESSOR_SUBMISSIONS_PATH}",
        f"{url}{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}",
        f"{url}/assessment/drafts/{submission_id}",
    ):
        browser.get(forbidden_url)
        WebDriverWait(browser, TIMEOUT).until(
            lambda d: d.execute_script("return document.readyState") == "complete"
        )
        body_text = browser.find_element(By.TAG_NAME, "body").text.upper()
        assert "403" in body_text or "THIS ACTION IS UNAUTHORIZED" in body_text or "TIDAK MEMILIKI IZIN" in body_text

    # Step 2: Assessor lain yang tidak ditugaskan tidak dapat melihat/membuka submission Mahasiswa A
    login_as(browser, application, OTHER_ASSESSOR_EMAIL)
    click(browser, f'#app-sidebar a[href$="{ASSESSOR_SUBMISSIONS_PATH}"]')
    WebDriverWait(browser, TIMEOUT).until(EC.url_contains(ASSESSOR_SUBMISSIONS_PATH))
    assert data["student_a_name"] not in visible(browser, ".as-table-card").text

    browser.get(f"{url}{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}")
    WebDriverWait(browser, TIMEOUT).until(
        lambda d: d.execute_script("return document.readyState") == "complete"
    )
    body_other = browser.find_element(By.TAG_NAME, "body").text.upper()
    assert "403" in body_other or "THIS ACTION IS UNAUTHORIZED" in body_other

    # Step 3: Assessor yang berwenang membuka daftar dan detail pengajuan Mahasiswa A
    login_as(browser, application, ASSESSOR_EMAIL)
    click(browser, f'#app-sidebar a[href$="{ASSESSOR_SUBMISSIONS_PATH}"]')
    WebDriverWait(browser, TIMEOUT).until(EC.url_contains(ASSESSOR_SUBMISSIONS_PATH))

    table_card = visible(browser, ".as-table-card")
    assert data["student_a_name"] in table_card.text
    assert "UNDER_REVIEW" in table_card.text

    detail_link = table_card.find_element(
        By.CSS_SELECTOR, f'a[href$="{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}"]'
    )
    detail_link.click()
    WebDriverWait(driver=browser, timeout=TIMEOUT).until(
        EC.url_contains(f"{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}")
    )

    assert visible(browser, "h1").text.strip() == "Pengajuan Analisis Karier"
    assert "Analisis dan Perancangan Sistem Informasi" in visible(browser, ".as-review-layout").text
    assert f"Snapshot Jawaban Career Assessment ({data['active_count']} Pertanyaan)" in browser.page_source


# Scenario ID: SC-05-07 – Pembatasan perubahan selama review & setelah permintaan revisi
# Test Case ID: TC-SUB-007 – Data dikunci saat UNDER_REVIEW dan terbuka kembali saat REVISION_REQUIRED (AC-07)
# Type: Negative + Positive State Transition
# Pre Condition: Submission Mahasiswa A berstatus UNDER_REVIEW.
def test_tc_submission_007_pembatasan_edit_dan_revisi(application, browser):
    data = prepare_submission_state(
        application,
        skip_last_n=0,
        academic_mode="valid_one",
        submit_under_review=True,
    )
    submission_id = data["draft_id"]

    # Step 1: Mahasiswa A tidak dapat mengubah jawaban assessment atau data akademik saat UNDER_REVIEW
    url = login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    assert "Dikunci selama peninjauan" in browser.page_source
    assert browser.find_elements(By.CSS_SELECTOR, f'form[action$="{ASSESSMENT_PATH}/start"]') == []

    # Mencoba akses langsung /assessment/fill ditolak server dan diarahkan kembali ke /assessment
    browser.get(url + ASSESSMENT_FILL_PATH)
    locked_alert = visible(browser, ".sa-notice--error")
    assert EXPECTED_LOCKED_NOTICE in locked_alert.text

    # Mencoba PUT jawaban langsung via request API browser harus ditolak (403)
    csrf_token = browser.find_element(By.CSS_SELECTOR, 'meta[name="csrf-token"]').get_attribute("content")
    locked_put = browser.execute_async_script(
        """
        const done = arguments[arguments.length - 1];
        fetch(`/assessment/drafts/${arguments[0]}/answers`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': arguments[3],
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                assessment_question_id: arguments[1],
                assessment_option_id: arguments[2]
            })
        })
        .then(r => done({ status: r.status }))
        .catch(err => done({ error: String(err) }));
        """,
        submission_id,
        data["q1_id"],
        data["q1_opt1_id"],
        csrf_token,
    )
    assert locked_put.get("status") == 403

    # Di halaman Academic Profile, form edit/tambah disembunyikan dan banner penguncian tampil
    browser.get(url + ACADEMIC_PATH)
    assert visible(browser, ".ac-notice--warning").is_displayed()
    assert browser.find_elements(By.CSS_SELECTOR, f'form[action$="{ACADEMIC_PATH}"]') == []

    # Step 2: Assessor meminta revisi melalui UI peninjauan -> status menjadi REVISION_REQUIRED
    login_as(browser, application, ASSESSOR_EMAIL)
    browser.get(f"{url}{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}")
    revision_note = "Mohon perbarui catatan nilai KHS semester 3 sebelum diajukan ulang."
    fill(browser, "#revision_notes", revision_note)
    click(browser, f'form[action$="{ASSESSOR_SUBMISSIONS_PATH}/{submission_id}/request-revision"] button[type="submit"]')

    assessor_status = visible(browser, ".sa-notice--success")
    assert "Revision Required" in assessor_status.text
    assert fetch_submission_db_state(application)["status"] == "REVISION_REQUIRED"

    # Step 3: Mahasiswa A kembali login, melihat status REVISION_REQUIRED, dan dapat mengubah data lagi
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    rev_notice = visible(browser, ".sa-notice--warning")
    assert "REVISION_REQUIRED" in rev_notice.text
    assert revision_note in rev_notice.text

    # Tombol Lanjutkan Assessment kembali tersedia & dapat mengubah jawaban
    click(browser, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]')
    WebDriverWait(driver=browser, timeout=TIMEOUT).until(EC.url_contains(ASSESSMENT_FILL_PATH))
    visible(browser, "[data-question-card]")

    # Pilih opsi yang berbeda dari sebelumnya untuk memverifikasi edit & simpan ulang aktif saat REVISION_REQUIRED
    target_opt_item = next(
        el
        for el in browser.find_elements(By.CSS_SELECTOR, ".sa-option-item")
        if not el.find_element(By.CSS_SELECTOR, 'input[type="radio"]').is_selected()
    )
    target_opt_id = int(target_opt_item.find_element(By.CSS_SELECTOR, 'input[type="radio"]').get_attribute("value"))
    target_opt_item.click()
    WebDriverWait(driver=browser, timeout=TIMEOUT).until(
        lambda d: (
            d.find_element(By.CSS_SELECTOR, f'input[type="radio"][value="{target_opt_id}"]').is_selected()
            and "Draft tersimpan" in d.find_element(By.CSS_SELECTOR, "[data-save-status-text]").text
        )
    )

    # Kembali ke /assessment dan pastikan status revisi serta tombol Submit for Review kembali aktif
    open_assessment_via_sidebar(browser)
    scroll_into_view(browser, visible(browser, ".sa-notice--warning"))
    assert visible(browser, "[data-open-submit-modal]").is_enabled()
