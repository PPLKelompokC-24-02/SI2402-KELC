"""Functional browser tests for US-03 (Student Career Assessment) using an isolated, seeded SQLite database."""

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
TIMEOUT = 20

STUDENT_A_EMAIL = "mahasiswa@careercompass.test"
STUDENT_B_NAME = "Mahasiswa B Demo"
STUDENT_B_EMAIL = "mahasiswa.b@careercompass.test"
EXPECTED_LI_LABELS = [
    "Tidak Setuju",
    "Cenderung Tidak Setuju",
    "Netral",
    "Setuju",
    "Sangat Setuju",
]
EXPECTED_SAVE_TOAST = "Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja."

TEST_CASE_SCREENSHOTS = {
    "test_tc_assessment_001_menampilkan_halaman_assessment": "TC-ASS-001.png",
    "test_tc_assessment_002_memilih_jawaban": "TC-ASS-002.png",
    "test_tc_assessment_003_menyimpan_draft": "TC-ASS-003.png",
    "test_tc_assessment_004_melanjutkan_draft": "TC-ASS-004.png",
    "test_tc_assessment_005_memperbarui_jawaban": "TC-ASS-005.png",
    "test_tc_assessment_006_navigasi_pertanyaan": "TC-ASS-006.png",
    "test_tc_assessment_007_persistensi_draft": "TC-ASS-007.png",
    "test_tc_assessment_008_keamanan_kepemilikan_draft": "TC-ASS-008.png",
    "test_tc_assessment_009_validasi_pilihan_jawaban": "TC-ASS-009.png",
}


@pytest.fixture
def application(tmp_path):
    """Siapkan database SQLite sementara, jalankan migrasi & seeder, lalu nyalakan server Laravel sementara."""
    database = tmp_path / "assessment_us03.sqlite"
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


def prepare_assessment_state(
    application,
    seed_draft=False,
    preanswered_count=0,
    create_student_b=False,
    deactivate_last_question=False,
):
    """Siapkan state draft US-03 pada database SQLite sementara dan kembalikan metadata soal & draft."""
    php_code = r"""<?php
use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\User;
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

$draft = null;
if (($argv[1] ?? '0') === '1') {
    $draft = AssessmentDraft::create([
        'user_id' => $studentA->id,
        'status' => AssessmentDraft::STATUS_DRAFT,
        'last_question_id' => $questions[0]->id,
        'last_saved_at' => now()->subMinutes(5),
    ]);

    $count = max(0, (int) ($argv[2] ?? 0));
    foreach ($questions->take($count) as $index => $question) {
        $option = $question->options[min($index + 1, $question->options->count() - 1)];
        AssessmentAnswer::create([
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $option->id,
        ]);
        $draft->update(['last_question_id' => $question->id]);
    }
}

if (($argv[3] ?? '0') === '1') {
    $role = Role::where('name', Role::MAHASISWA)->firstOrFail();
    $studentB = User::where('email', $argv[5])->first();
    if (! $studentB) {
        $studentB = new User([
            'name' => $argv[4],
            'email' => $argv[5],
            'password' => config('career_compass.demo_password'),
        ]);
        $studentB->role()->associate($role);
        $studentB->save();
    }
}

$inactiveQuestion = null;
if (($argv[6] ?? '0') === '1') {
    $inactiveQuestion = $questions->last();
    $inactiveQuestion->update(['is_active' => false]);
}

$activeCount = AssessmentQuestion::where('is_active', true)->count();

echo json_encode([
    'draft_id' => $draft?->id,
    'active_count' => $activeCount,
    'q1' => [
        'id' => $questions[0]->id,
        'code' => $questions[0]->code,
        'statement' => $questions[0]->statement,
        'category' => $questions[0]->category->name,
        'options' => $questions[0]->options->map->only(['id', 'value', 'label'])->values()->all(),
    ],
    'q2' => [
        'id' => $questions[1]->id,
        'code' => $questions[1]->code,
        'statement' => $questions[1]->statement,
        'category' => $questions[1]->category->name,
        'options' => $questions[1]->options->map->only(['id', 'value', 'label'])->values()->all(),
    ],
    'q3' => [
        'id' => $questions[2]->id,
        'code' => $questions[2]->code,
        'statement' => $questions[2]->statement,
        'category' => $questions[2]->category->name,
        'options' => $questions[2]->options->map->only(['id', 'value', 'label'])->values()->all(),
    ],
    'inactive_question' => $inactiveQuestion ? [
        'id' => $inactiveQuestion->id,
        'code' => $inactiveQuestion->code,
        'statement' => $inactiveQuestion->statement,
        'option_id' => $inactiveQuestion->options->first()->id,
    ] : null,
]);
"""
    return run_php(
        application,
        "prepare-us03-data.php",
        php_code,
        "1" if seed_draft else "0",
        preanswered_count,
        "1" if create_student_b else "0",
        STUDENT_B_NAME,
        STUDENT_B_EMAIL,
        "1" if deactivate_last_question else "0",
    )


def fetch_student_draft_state(application, email=STUDENT_A_EMAIL):
    """Baca kondisi aktual draft dan jawaban mahasiswa di database SQLite sementara."""
    php_code = r"""<?php
use App\Models\AssessmentDraft;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::where('email', $argv[1])->firstOrFail();
$drafts = AssessmentDraft::with('answers')->where('user_id', $user->id)->orderBy('id')->get();
$latest = $drafts->last();

echo json_encode([
    'draft_count' => $drafts->count(),
    'draft_id' => $latest?->id,
    'status' => $latest?->status,
    'last_question_id' => $latest?->last_question_id,
    'last_saved_at' => $latest?->last_saved_at?->toISOString(),
    'answers' => $latest
        ? $latest->answers->map(fn ($a) => [
            'id' => $a->id,
            'question_id' => $a->assessment_question_id,
            'option_id' => $a->assessment_option_id,
        ])->values()->all()
        : [],
]);
"""
    return run_php(application, "inspect-us03-db.php", php_code, email)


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
    visible(driver, "#hub-assessment-title")


def start_or_continue_assessment(driver):
    click(driver, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]')
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(ASSESSMENT_FILL_PATH))
    visible(driver, "[data-student-assessment]")
    visible(driver, "[data-question-card]")


def select_option_by_value(driver, scale_value):
    selector = f'.sa-option-item input[type="radio"][name="assessment_option_id"]'
    options = WebDriverWait(driver, TIMEOUT).until(
        lambda d: d.find_elements(By.CSS_SELECTOR, selector) or False
    )
    target_radio = None
    for radio in options:
        parent = radio.find_element(By.XPATH, "./..")
        scale = parent.find_element(By.CSS_SELECTOR, ".sa-option-scale").text.strip()
        if scale == str(scale_value):
            target_radio = radio
            parent.click()
            break

    assert target_radio is not None, f"Opsi skala {scale_value} tidak ditemukan."
    option_id = int(target_radio.get_attribute("value"))
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: (
            d.find_element(By.CSS_SELECTOR, f'input[type="radio"][value="{option_id}"]').is_selected()
            and "Draft tersimpan" in d.find_element(By.CSS_SELECTOR, "[data-save-status-text]").text
        )
    )
    return option_id


def wait_for_question_number(driver, question_number):
    expected_badge = f"Question {question_number}"
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: (
            d.find_element(By.CSS_SELECTOR, "[data-question-badge]").text.strip() == expected_badge
            and not "is-transitioning"
            in (d.find_element(By.CSS_SELECTOR, "[data-question-card]").get_attribute("class") or "").split()
        )
    )


def get_selected_option_info(driver):
    for item in driver.find_elements(By.CSS_SELECTOR, ".sa-option-item"):
        radio = item.find_element(By.CSS_SELECTOR, 'input[type="radio"]')
        if radio.is_selected():
            return {
                "id": int(radio.get_attribute("value")),
                "scale": item.find_element(By.CSS_SELECTOR, ".sa-option-scale").text.strip(),
                "label": item.find_element(By.CSS_SELECTOR, ".sa-option-label").text.strip(),
                "has_selected_class": "is-selected" in (item.get_attribute("class") or "").split(),
            }
    return None


# Scenario ID: SC-03-01 – Menampilkan halaman Career Assessment
# Test Case ID: TC-ASS-001 – Mahasiswa membuka halaman Career Assessment dan melihat pertanyaan bank soal US-01 (AC-01)
# Type: Positive
# Pre Condition: Mahasiswa sudah login ke Career Compass.
def test_tc_assessment_001_menampilkan_halaman_assessment(application, browser):
    data = prepare_assessment_state(application, seed_draft=False)
    url = login_as(browser, application, STUDENT_A_EMAIL)

    # Step 1: Buka menu Career Assessment melalui sidebar mahasiswa.
    open_assessment_via_sidebar(browser)
    assert browser.current_url.startswith(url + ASSESSMENT_PATH)
    assert visible(browser, "h1").text.strip() == "Career Assessment & Academic Analysis"
    assert visible(browser, "#hub-assessment-title").text.strip() == "Career Assessment"
    assert f"{data['active_count']} Pertanyaan Wajib" in visible(browser, ".sa-hub-metrics").text
    assert visible(browser, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]').text.strip() == "Start Assessment"

    # Step 2: Klik tombol Start Assessment.
    start_or_continue_assessment(browser)

    # Step 3: Verifikasi pertanyaan dan pilihan jawaban dari bank soal US-01 tampil.
    assert visible(browser, "h1").text.strip() == "Career Assessment"
    assert visible(browser, "[data-question-position]").text.strip() == f"Question 1 of {data['active_count']}"
    assert visible(browser, "[data-question-code]").text.strip() == data["q1"]["code"]
    assert visible(browser, "[data-question-category]").text.strip() == data["q1"]["category"]
    assert visible(browser, "[data-question-statement]").text.strip() == data["q1"]["statement"]

    option_labels = [el.text.strip() for el in browser.find_elements(By.CSS_SELECTOR, ".sa-option-label")]
    assert option_labels == EXPECTED_LI_LABELS


# Scenario ID: SC-03-02 – Memilih jawaban asesmen
# Test Case ID: TC-ASS-002 – Memilih dan mengganti pilihan jawaban sementara selama status DRAFT (AC-02)
# Type: Positive
# Pre Condition: Mahasiswa sudah login dan berada pada halaman pengisian Career Assessment.
def test_tc_assessment_002_memilih_jawaban(application, browser):
    data = prepare_assessment_state(application, seed_draft=False)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Step 1: Pilih opsi jawaban skala 4 ("Setuju") pada pertanyaan pertama.
    opt4_id = select_option_by_value(browser, 4)
    selected = get_selected_option_info(browser)
    assert selected is not None
    assert selected["id"] == opt4_id
    assert selected["label"] == "Setuju"
    assert selected["has_selected_class"] is True
    assert visible(browser, "[data-answered-summary]").text.strip() == f"1 of {data['active_count']} answered (2%)"
    assert visible(browser, "[data-save-status-text]").text.strip() == "Draft tersimpan"
    assert visible(browser, ".sa-header-meta .sa-status-pill").text.strip() == "Draft"

    # Step 2: Pastikan pilihan masih dapat diubah menjadi skala 5 ("Sangat Setuju") selama DRAFT.
    opt5_id = select_option_by_value(browser, 5)
    selected_after = get_selected_option_info(browser)
    assert selected_after is not None
    assert selected_after["id"] == opt5_id
    assert selected_after["label"] == "Sangat Setuju"
    assert selected_after["has_selected_class"] is True


# Scenario ID: SC-03-03 – Menyimpan draft asesmen
# Test Case ID: TC-ASS-003 – Menyimpan draft ke database dengan status tetap DRAFT dan feedback tersimpan (AC-03)
# Type: Positive
# Pre Condition: Mahasiswa sudah login dan mengisi sebagian pertanyaan asesmen.
def test_tc_assessment_003_menyimpan_draft(application, browser):
    data = prepare_assessment_state(application, seed_draft=False)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Step 1: Jawab pertanyaan 1 dan pertanyaan 2.
    q1_opt = select_option_by_value(browser, 4)
    click(browser, "[data-next-btn]")
    wait_for_question_number(browser, 2)
    q2_opt = select_option_by_value(browser, 3)

    # Step 2: Klik tombol Save Draft dan verifikasi toast feedback serta indikator status.
    click(browser, "[data-save-draft-btn]")
    toast = visible(browser, "#sa-toast-container .sa-toast--success")
    assert EXPECTED_SAVE_TOAST in toast.text
    assert visible(browser, "[data-save-status-text]").text.strip() == "Draft tersimpan"
    assert visible(browser, "[data-last-saved]").text.strip().startswith("Terakhir disimpan:")

    # Step 3: Verifikasi tersimpan di database dengan status tetap DRAFT.
    db_state = fetch_student_draft_state(application)
    assert db_state["draft_count"] == 1
    assert db_state["status"] == "DRAFT"
    assert db_state["last_saved_at"] is not None
    answer_map = {a["question_id"]: a["option_id"] for a in db_state["answers"]}
    assert answer_map == {data["q1"]["id"]: q1_opt, data["q2"]["id"]: q2_opt}


# Scenario ID: SC-03-04 – Melanjutkan draft asesmen
# Test Case ID: TC-ASS-004 – Membuka kembali halaman Career Assessment untuk melanjutkan draft sebelumnya (AC-04)
# Type: Positive
# Pre Condition: Mahasiswa sudah memiliki draft asesmen tersimpan (2 pertanyaan terjawab).
def test_tc_assessment_004_melanjutkan_draft(application, browser):
    data = prepare_assessment_state(application, seed_draft=True, preanswered_count=2)
    login_as(browser, application, STUDENT_A_EMAIL)

    # Step 1: Buka menu Career Assessment dan verifikasi ringkasan draft tampil.
    open_assessment_via_sidebar(browser)
    assert "Draft" in visible(browser, "[aria-labelledby='hub-assessment-title'] .sa-status-pill").text
    assert f"2 dari {data['active_count']} terjawab" in visible(browser, ".sa-hub-metrics").text
    continue_btn = visible(browser, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]')
    assert continue_btn.text.strip() == "Lanjutkan Assessment"

    # Step 2: Klik Lanjutkan Assessment.
    start_or_continue_assessment(browser)

    # Step 3: Sistem menampilkan soal dan jawaban sebelumnya serta tidak membuat draft baru.
    assert visible(browser, "[data-question-position]").text.strip() == f"Question 2 of {data['active_count']}"
    assert visible(browser, "[data-answered-summary]").text.strip() == f"2 of {data['active_count']} answered (4%)"
    selected_q2 = get_selected_option_info(browser)
    assert selected_q2 is not None
    assert selected_q2["scale"] == "3"

    # Lanjut ke soal berikutnya (Q3) dan pilih jawaban untuk melanjutkan pengisian.
    click(browser, "[data-next-btn]")
    wait_for_question_number(browser, 3)
    select_option_by_value(browser, 5)
    assert visible(browser, "[data-answered-summary]").text.strip() == f"3 of {data['active_count']} answered (6%)"

    db_state = fetch_student_draft_state(application)
    assert db_state["draft_count"] == 1
    assert db_state["status"] == "DRAFT"
    assert len(db_state["answers"]) == 3


# Scenario ID: SC-03-05 – Mengubah jawaban draft
# Test Case ID: TC-ASS-005 – Mengubah jawaban pada pertanyaan draft tanpa duplikasi record (AC-05)
# Type: Positive
# Pre Condition: Mahasiswa memiliki draft dengan Q1 terjawab (skala 2 / Cenderung Tidak Setuju).
def test_tc_assessment_005_memperbarui_jawaban(application, browser):
    data = prepare_assessment_state(application, seed_draft=True, preanswered_count=1)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Step 1: Verifikasi jawaban awal pada Q1 adalah skala 2.
    before = get_selected_option_info(browser)
    assert before is not None
    assert before["scale"] == "2"

    # Step 2: Ubah jawaban Q1 ke skala 5 ("Sangat Setuju") dan simpan draft.
    new_option_id = select_option_by_value(browser, 5)
    click(browser, "[data-save-draft-btn]")
    toast = visible(browser, "#sa-toast-container .sa-toast--success")
    assert EXPECTED_SAVE_TOAST in toast.text

    # Step 3: Muat ulang dan periksa database agar tidak ada jawaban duplikat.
    browser.refresh()
    visible(browser, "[data-question-card]")
    after = get_selected_option_info(browser)
    assert after is not None
    assert after["id"] == new_option_id
    assert after["label"] == "Sangat Setuju"
    assert visible(browser, "[data-answered-summary]").text.strip() == f"1 of {data['active_count']} answered (2%)"

    db_state = fetch_student_draft_state(application)
    q1_answers = [a for a in db_state["answers"] if a["question_id"] == data["q1"]["id"]]
    assert len(q1_answers) == 1
    assert q1_answers[0]["option_id"] == new_option_id
    assert db_state["status"] == "DRAFT"


# Scenario ID: SC-03-06 – Mempertahankan jawaban ketika berpindah pertanyaan
# Test Case ID: TC-ASS-006 – Navigasi Previous dan Next mempertahankan jawaban yang sudah dipilih (AC-06)
# Type: Positive
# Pre Condition: Mahasiswa login dan membuka halaman pengisian Career Assessment.
def test_tc_assessment_006_navigasi_pertanyaan(application, browser):
    data = prepare_assessment_state(application, seed_draft=False)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Step 1: Di Q1, Previous tidak aktif; pilih jawaban skala 4 ("Setuju").
    assert not browser.find_element(By.CSS_SELECTOR, "[data-prev-btn]").is_enabled()
    q1_opt = select_option_by_value(browser, 4)

    # Step 2: Klik Next ke Q2 dan pilih jawaban skala 2 ("Cenderung Tidak Setuju").
    click(browser, "[data-next-btn]")
    wait_for_question_number(browser, 2)
    q2_opt = select_option_by_value(browser, 2)

    # Step 3: Klik Next ke Q3 (lewati tanpa menjawab), lalu kembali via Previous ke Q2 dan Q1.
    click(browser, "[data-next-btn]")
    wait_for_question_number(browser, 3)

    click(browser, "[data-prev-btn]")
    wait_for_question_number(browser, 2)
    selected_q2 = get_selected_option_info(browser)
    assert selected_q2 is not None and selected_q2["id"] == q2_opt

    click(browser, "[data-prev-btn]")
    wait_for_question_number(browser, 1)
    selected_q1 = get_selected_option_info(browser)
    assert selected_q1 is not None and selected_q1["id"] == q1_opt
    assert visible(browser, "[data-answered-summary]").text.strip() == f"2 of {data['active_count']} answered (4%)"


# Scenario ID: SC-03-07 – Persistensi data
# Test Case ID: TC-ASS-007 – Jawaban draft tetap tersimpan setelah refresh halaman dan logout-login kembali (AC-07)
# Type: Positive
# Pre Condition: Mahasiswa login dan mengisi jawaban pada beberapa pertanyaan.
def test_tc_assessment_007_persistensi_draft(application, browser):
    data = prepare_assessment_state(application, seed_draft=False)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Step 1: Pilih jawaban Q1 & Q2, lalu klik Save Draft.
    q1_opt = select_option_by_value(browser, 4)
    click(browser, "[data-next-btn]")
    wait_for_question_number(browser, 2)
    q2_opt = select_option_by_value(browser, 5)
    click(browser, "[data-save-draft-btn]")
    assert EXPECTED_SAVE_TOAST in visible(browser, "#sa-toast-container .sa-toast--success").text

    # Step 2: Refresh halaman dan pastikan jawaban tetap terpilih.
    browser.refresh()
    visible(browser, "[data-question-card]")
    wait_for_question_number(browser, 2)
    assert get_selected_option_info(browser)["id"] == q2_opt
    assert visible(browser, "[data-answered-summary]").text.strip() == f"2 of {data['active_count']} answered (4%)"

    # Step 3: Logout lalu login kembali dengan akun yang sama, lalu lanjutkan draft.
    logout_via_sidebar(browser)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    assert visible(browser, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]').text.strip() == "Lanjutkan Assessment"
    start_or_continue_assessment(browser)

    wait_for_question_number(browser, 2)
    assert get_selected_option_info(browser)["id"] == q2_opt
    click(browser, "[data-prev-btn]")
    wait_for_question_number(browser, 1)
    assert get_selected_option_info(browser)["id"] == q1_opt
    assert visible(browser, "[data-save-status-text]").text.strip() == "Draft tersimpan"


# Scenario ID: SC-03-08 – Keamanan kepemilikan draft
# Test Case ID: TC-ASS-008 – Mahasiswa B ditolak saat mencoba mengakses atau mengubah draft Mahasiswa A (AC-08)
# Type: Negative
# Pre Condition: Terdapat draft tersimpan milik Mahasiswa A dan akun Mahasiswa B tersedia.
def test_tc_assessment_008_keamanan_kepemilikan_draft(application, browser):
    prepare_assessment_state(application, seed_draft=True, preanswered_count=1, create_student_b=True)
    before_a = fetch_student_draft_state(application, STUDENT_A_EMAIL)
    draft_a_id = before_a["draft_id"]
    assert draft_a_id is not None

    # Step 1: Login menggunakan akun Mahasiswa B.
    url = login_as(browser, application, STUDENT_B_EMAIL)
    open_assessment_via_sidebar(browser)

    # Mahasiswa B tidak melihat progress Mahasiswa A pada halaman utama.
    assert "0 dari" in visible(browser, ".sa-hub-metrics").text
    assert visible(browser, f'form[action$="{ASSESSMENT_PATH}/start"] button[type="submit"]').text.strip() == "Start Assessment"

    # Step 2: Melalui sesi browser Mahasiswa B, coba kirim request ubah jawaban ke draft milik Mahasiswa A.
    csrf_token = browser.find_element(By.CSS_SELECTOR, 'meta[name="csrf-token"]').get_attribute("content")
    q1_id = before_a["answers"][0]["question_id"]
    tamper_result = browser.execute_async_script(
        """
        const done = arguments[arguments.length - 1];
        const draftId = arguments[0];
        const qId = arguments[1];
        const csrf = arguments[2];
        fetch(`/assessment/drafts/${draftId}/answers`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                assessment_question_id: qId,
                assessment_option_id: 1
            })
        })
        .then(r => done({ status: r.status }))
        .catch(err => done({ error: String(err) }));
        """,
        draft_a_id,
        q1_id,
        csrf_token,
    )
    assert tamper_result.get("status") == 403

    # Step 3: Coba buka langsung URL draft milik Mahasiswa A di browser Mahasiswa B.
    browser.get(url + f"/assessment/drafts/{draft_a_id}")
    WebDriverWait(browser, TIMEOUT).until(
        lambda d: d.execute_script("return document.readyState") == "complete"
    )
    assert browser.find_elements(By.CSS_SELECTOR, "[data-student-assessment]") == []
    page_text = browser.find_element(By.TAG_NAME, "body").text
    assert "403" in page_text or "THIS ACTION IS UNAUTHORIZED" in page_text.upper()

    # Pastikan data draft dan jawaban Mahasiswa A di database tidak berubah.
    after_a = fetch_student_draft_state(application, STUDENT_A_EMAIL)
    assert after_a["answers"] == before_a["answers"]


# Scenario ID: SC-03-09 – Validasi pilihan jawaban
# Test Case ID: TC-ASS-009 – Sistem menolak pilihan jawaban milik pertanyaan lain atau pertanyaan nonaktif (AC-09)
# Type: Negative
# Pre Condition: Mahasiswa login dan memiliki draft aktif; tersedia opsi dari pertanyaan lain serta soal nonaktif.
def test_tc_assessment_009_validasi_pilihan_jawaban(application, browser):
    data = prepare_assessment_state(
        application,
        seed_draft=True,
        preanswered_count=0,
        deactivate_last_question=True,
    )
    draft_id = data["draft_id"]
    foreign_option_id = data["q2"]["options"][0]["id"]
    inactive_q = data["inactive_question"]

    login_as(browser, application, STUDENT_A_EMAIL)
    open_assessment_via_sidebar(browser)
    start_or_continue_assessment(browser)

    # Soal yang dinonaktifkan tidak muncul di daftar pertanyaan aktif.
    assert visible(browser, "[data-question-position]").text.strip() == f"Question 1 of {data['active_count']}"
    assert inactive_q["statement"] not in browser.page_source

    csrf_token = browser.find_element(By.CSS_SELECTOR, 'meta[name="csrf-token"]').get_attribute("content")

    # Step 1: Coba kirim pilihan jawaban milik Q2 untuk Q1 (server wajib menolak dengan 422).
    foreign_res = browser.execute_async_script(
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
        .then(r => r.json().then(body => done({ status: r.status, body })))
        .catch(err => done({ error: String(err) }));
        """,
        draft_id,
        data["q1"]["id"],
        foreign_option_id,
        csrf_token,
    )
    assert foreign_res.get("status") == 422
    assert "Pilihan jawaban tidak valid" in foreign_res["body"]["errors"]["assessment_option_id"][0]

    # Step 2: Coba kirim jawaban untuk pertanyaan nonaktif (server wajib menolak dengan 422).
    inactive_res = browser.execute_async_script(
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
        .then(r => r.json().then(body => done({ status: r.status, body })))
        .catch(err => done({ error: String(err) }));
        """,
        draft_id,
        inactive_q["id"],
        inactive_q["option_id"],
        csrf_token,
    )
    assert inactive_res.get("status") == 422
    assert "tidak aktif" in inactive_res["body"]["errors"]["assessment_question_id"][0]

    # Step 3: Simulasikan manipulasi DOM radio value dan submit form langsung untuk menampilkan error validasi di UI.
    browser.execute_script(
        """
        const form = document.querySelector('[data-assessment-form]');
        const radio = form.querySelector('input[type="radio"][name="assessment_option_id"]');
        radio.value = String(arguments[0]);
        radio.checked = true;
        form.submit();
        """,
        foreign_option_id,
    )
    error_notice = visible(browser, ".sa-notice--error")
    assert "Pilihan jawaban tidak valid untuk pertanyaan yang dipilih." in error_notice.text

    # Pastikan jawaban tidak valid tidak tersimpan di database.
    db_state = fetch_student_draft_state(application)
    assert db_state["answers"] == []
