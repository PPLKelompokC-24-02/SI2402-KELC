"""Functional browser tests for US-04 (Academic Profile & KHS) aligned with Testcase.xlsx."""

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
from selenium.webdriver.support.ui import Select, WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
SCREENSHOT_DIR = Path(__file__).resolve().parent / "screenshots"
ACADEMIC_PATH = "/academic-profile"
TIMEOUT = 20

STUDENT_A_EMAIL = "mahasiswa@careercompass.test"
STUDENT_B_NAME = "Mahasiswa B Demo"
STUDENT_B_EMAIL = "mahasiswa.b@careercompass.test"

TEST_CASE_SCREENSHOTS = {
    "test_tc_ak_001_01_menambah_data_akademik_manual": "TC-AK-001-01.png",
    "test_tc_ak_001_02_menambah_data_akademik_dari_katalog": "TC-AK-001-02.png",
    "test_tc_ak_002_01_melihat_daftar_riwayat_akademik_per_semester": "TC-AK-002-01.png",
    "test_tc_ak_002_02_melihat_ringkasan_jumlah_data_akademik": "TC-AK-002-02.png",
    "test_tc_ak_003_01_mengubah_data_akademik_tersimpan": "TC-AK-003-01.png",
    "test_tc_ak_003_02_mencegah_perubahan_data_saat_under_review": "TC-AK-003-02.png",
    "test_tc_ak_003_03_mencegah_perubahan_data_saat_published": "TC-AK-003-03.png",
    "test_tc_ak_004_01_menghapus_data_akademik_tidak_terkunci": "TC-AK-004-01.png",
    "test_tc_ak_004_02_mencegah_hapus_data_saat_pengajuan_terkunci": "TC-AK-004-02.png",
    "test_tc_ak_005_01_validasi_kelengkapan_data_wajib": "TC-AK-005-01.png",
    "test_tc_ak_005_02_validasi_batas_semester_dan_bobot_sks": "TC-AK-005-02.png",
    "test_tc_ak_005_03_validasi_format_nilai_khs": "TC-AK-005-03.png",
    "test_tc_ak_005_04_mencegah_duplikat_mata_kuliah_semester_sama": "TC-AK-005-04.png",
    "test_tc_ak_006_01_mahasiswa_hanya_melihat_data_miliknya": "TC-AK-006-01.png",
    "test_tc_ak_006_02_mencegah_akses_edit_ubah_hapus_data_mahasiswa_lain": "TC-AK-006-02.png",
    "test_tc_ak_007_01_input_manual_tanpa_integrasi_kampus": "TC-AK-007-01.png",
}


@pytest.fixture
def application(tmp_path):
    """Siapkan database SQLite sementara, jalankan migrasi & seeder, lalu nyalakan server Laravel sementara."""
    database = tmp_path / "academic_us04.sqlite"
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
    """Buka Chrome WebDriver per pengujian, simpan screenshot evidence, lalu tutup browser."""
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


def prepare_academic_state(
    application,
    seed_catalog=False,
    records_a=None,
    records_b=None,
    draft_status=None,
):
    """Siapkan state data akademik US-04 pada database SQLite sementara."""
    php_code = r"""<?php
use App\Models\AssessmentDraft;
use App\Models\Course;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$payload = json_decode($argv[1], true);

$studentA = User::where('email', 'mahasiswa@careercompass.test')->firstOrFail();
StudentAcademicRecord::where('user_id', $studentA->id)->delete();
AssessmentDraft::where('user_id', $studentA->id)->delete();

$catalogCourse = null;
if (! empty($payload['seed_catalog'])) {
    $catalogCourse = Course::firstOrCreate(
        ['code' => 'SI201'],
        [
            'name' => 'Analisis dan Perancangan Sistem',
            'sks' => 4,
            'semester' => 3,
            'description' => 'Mata kuliah inti pemodelan proses bisnis dan sistem informasi.',
            'is_active' => true,
        ]
    );
}

$createdA = [];
foreach ($payload['records_a'] ?? [] as $item) {
    $createdA[] = StudentAcademicRecord::create([
        'user_id' => $studentA->id,
        'course_id' => $item['course_id'] ?? null,
        'semester' => (int) $item['semester'],
        'academic_term' => $item['academic_term'] ?? null,
        'course_code' => $item['course_code'] ?? null,
        'course_name' => $item['course_name'],
        'sks' => (int) $item['sks'],
        'grade' => $item['grade'],
        'notes' => $item['notes'] ?? null,
    ])->only(['id', 'semester', 'course_code', 'course_name', 'sks', 'grade']);
}

$createdB = [];
if (! empty($payload['records_b'])) {
    $role = Role::where('name', Role::MAHASISWA)->firstOrFail();
    $studentB = User::where('email', 'mahasiswa.b@careercompass.test')->first();
    if (! $studentB) {
        $studentB = new User([
            'name' => 'Mahasiswa B Demo',
            'email' => 'mahasiswa.b@careercompass.test',
            'password' => config('career_compass.demo_password'),
        ]);
        $studentB->role()->associate($role);
        $studentB->save();
    }
    StudentAcademicRecord::where('user_id', $studentB->id)->delete();

    foreach ($payload['records_b'] as $item) {
        $createdB[] = StudentAcademicRecord::create([
            'user_id' => $studentB->id,
            'course_id' => $item['course_id'] ?? null,
            'semester' => (int) $item['semester'],
            'academic_term' => $item['academic_term'] ?? null,
            'course_code' => $item['course_code'] ?? null,
            'course_name' => $item['course_name'],
            'sks' => (int) $item['sks'],
            'grade' => $item['grade'],
            'notes' => $item['notes'] ?? null,
        ])->only(['id', 'semester', 'course_code', 'course_name', 'sks', 'grade']);
    }
}

if (! empty($payload['draft_status'])) {
    AssessmentDraft::create([
        'user_id' => $studentA->id,
        'status' => $payload['draft_status'],
        'submitted_at' => now(),
    ]);
}

echo json_encode([
    'student_a_id' => $studentA->id,
    'catalog_course' => $catalogCourse?->only(['id', 'code', 'name', 'sks', 'semester']),
    'records_a' => $createdA,
    'records_b' => $createdB,
]);
"""
    config_json = json.dumps({
        "seed_catalog": seed_catalog,
        "records_a": records_a or [],
        "records_b": records_b or [],
        "draft_status": draft_status,
    })
    return run_php(application, "prepare-us04-data.php", php_code, config_json)


def fetch_academic_db_state(application, email=STUDENT_A_EMAIL):
    """Baca seluruh record akademik milik mahasiswa dari database SQLite sementara."""
    php_code = r"""<?php
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::where('email', $argv[1])->firstOrFail();
$records = StudentAcademicRecord::where('user_id', $user->id)
    ->orderBy('semester')
    ->orderBy('id')
    ->get();

echo json_encode([
    'count' => $records->count(),
    'semester_count' => $records->pluck('semester')->unique()->count(),
    'total_sks' => (int) $records->sum('sks'),
    'records' => $records->map->only([
        'id', 'user_id', 'course_id', 'semester', 'academic_term',
        'course_code', 'course_name', 'sks', 'grade', 'notes',
    ])->values()->all(),
]);
"""
    return run_php(application, "inspect-us04-db.php", php_code, email)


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
    if value is not None and value != "":
        field.send_keys(str(value))


def login_as(driver, application, email=STUDENT_A_EMAIL):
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
    assert driver.current_url == home_url
    visible(driver, "#app-sidebar")
    return url


def open_academic_profile(driver, url):
    driver.get(url + ACADEMIC_PATH)
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(ACADEMIC_PATH))
    visible(driver, ".ac-page h1")


def switch_entry_mode(driver, mode):
    buttons = driver.find_elements(By.CSS_SELECTOR, f'[data-entry-mode-btn="{mode}"]')
    if buttons:
        buttons[0].click()
        WebDriverWait(driver, TIMEOUT).until(
            lambda d: d.find_element(By.CSS_SELECTOR, "[data-entry-mode-input]").get_attribute("value") == mode
        )
    else:
        mode_input = driver.find_element(By.CSS_SELECTOR, "[data-entry-mode-input]")
        assert mode_input.get_attribute("value") == mode


def get_summary_values(driver):
    cards = driver.find_elements(By.CSS_SELECTOR, ".ac-summary-card")
    result = {}
    for card in cards:
        label = card.find_element(By.CSS_SELECTOR, ".ac-summary-label").text.strip()
        value = card.find_element(By.CSS_SELECTOR, ".ac-summary-value").text.strip()
        result[label] = value
    return result


def submit_method_request_from_browser(driver, action_url, method, form_data=None):
    """Kirim permintaan HTTP (PUT/DELETE) dari konteks browser ber-session menggunakan form tersembunyi."""
    data = form_data or {}
    driver.execute_script(
        """
        const actionUrl = arguments[0];
        const method = arguments[1];
        const fields = arguments[2];
        const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = actionUrl;
        const add = (name, val) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = val;
            form.appendChild(input);
        };
        add('_token', csrf);
        add('_method', method);
        for (const [k, v] of Object.entries(fields)) {
            add(k, v);
        }
        document.body.appendChild(form);
        form.submit();
        """,
        action_url,
        method,
        data,
    )


# Scenario ID: TS_AK_001 | Case ID: TC_AK_001_01
# Test Scenario: Menambahkan Data Akademik Secara Manual (AC-01) | Type: Positive
def test_tc_ak_001_01_menambah_data_akademik_manual(application, browser):
    prepare_academic_state(application, seed_catalog=True)
    url = login_as(browser, application)
    open_academic_profile(browser, url)

    switch_entry_mode(browser, "manual")
    Select(visible(browser, "#semester")).select_by_value("1")
    fill(browser, "#course_name", "Pengantar Sistem Informasi")
    fill(browser, "#sks", "3")
    Select(visible(browser, "#grade")).select_by_value("B")
    fill(browser, "#academic_term", "2024/2025 Ganjil")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    notice = visible(browser, ".ac-notice--success")
    assert "Pengantar Sistem Informasi" in notice.text
    assert "Semester 1" in notice.text

    history_table = visible(browser, ".ac-semester-card")
    assert "Semester 1" in history_table.text
    assert "Pengantar Sistem Informasi" in history_table.text
    assert "3 SKS" in history_table.text
    assert "B" in history_table.text

    db = fetch_academic_db_state(application)
    assert db["count"] == 1
    assert db["records"][0]["course_name"] == "Pengantar Sistem Informasi"
    assert db["records"][0]["semester"] == 1
    assert db["records"][0]["sks"] == 3
    assert db["records"][0]["grade"] == "B"


# Scenario ID: TS_AK_001 | Case ID: TC_AK_001_02
# Test Scenario: Menambahkan Data Akademik dari Katalog Mata Kuliah (AC-01) | Type: Positive
def test_tc_ak_001_02_menambah_data_akademik_dari_katalog(application, browser):
    state = prepare_academic_state(application, seed_catalog=True)
    course = state["catalog_course"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    switch_entry_mode(browser, "catalog")
    Select(visible(browser, "#semester")).select_by_value("3")
    Select(visible(browser, "#course_id")).select_by_value(str(course["id"]))
    preview = visible(browser, "[data-course-preview]")
    assert course["code"] in preview.text
    assert course["name"] in preview.text

    Select(visible(browser, "#grade")).select_by_value("A")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    notice = visible(browser, ".ac-notice--success")
    assert course["name"] in notice.text

    card = visible(browser, ".ac-semester-card")
    assert "Semester 3" in card.text
    assert course["code"] in card.text
    assert course["name"] in card.text
    assert f"{course['sks']} SKS" in card.text
    assert "A" in card.text

    db = fetch_academic_db_state(application)
    assert db["count"] == 1
    assert db["records"][0]["course_id"] == course["id"]
    assert db["records"][0]["course_code"] == course["code"]
    assert db["records"][0]["course_name"] == course["name"]
    assert db["records"][0]["sks"] == course["sks"]
    assert db["records"][0]["grade"] == "A"


# Scenario ID: TS_AK_002 | Case ID: TC_AK_002_01
# Test Scenario: Melihat Daftar Data Akademik yang Tersimpan (AC-02) | Type: Positive
def test_tc_ak_002_01_melihat_daftar_riwayat_akademik_per_semester(application, browser):
    prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 1,
                "course_code": "SI101",
                "course_name": "Algoritma dan Pemrograman",
                "sks": 3,
                "grade": "A",
            },
            {
                "semester": 2,
                "course_code": "SI202",
                "course_name": "Struktur Data",
                "sks": 4,
                "grade": "AB",
            },
        ],
    )

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    toolbar = visible(browser, ".ac-section-toolbar")
    browser.execute_script("arguments[0].scrollIntoView({block: 'start'});", toolbar)

    semester_cards = browser.find_elements(By.CSS_SELECTOR, ".ac-semester-card")
    assert len(semester_cards) == 2

    assert "Semester 1" in semester_cards[0].text
    assert "SI101" in semester_cards[0].text
    assert "Algoritma dan Pemrograman" in semester_cards[0].text
    assert "3 SKS" in semester_cards[0].text
    assert "A" in semester_cards[0].text

    assert "Semester 2" in semester_cards[1].text
    assert "SI202" in semester_cards[1].text
    assert "Struktur Data" in semester_cards[1].text
    assert "4 SKS" in semester_cards[1].text
    assert "AB" in semester_cards[1].text


# Scenario ID: TS_AK_002 | Case ID: TC_AK_002_02
# Test Scenario: Melihat Ringkasan Jumlah Data Akademik (AC-02) | Type: Positive
def test_tc_ak_002_02_melihat_ringkasan_jumlah_data_akademik(application, browser):
    prepare_academic_state(
        application,
        records_a=[
            {"semester": 1, "course_code": "SI101", "course_name": "Pengantar TI", "sks": 3, "grade": "A"},
            {"semester": 2, "course_code": "SI201", "course_name": "Basis Data", "sks": 4, "grade": "AB"},
            {"semester": 2, "course_code": "SI203", "course_name": "Matematika Diskrit", "sks": 2, "grade": "B"},
        ],
    )

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    summary = get_summary_values(browser)
    assert summary["SEMESTER TERCATAT"] == "2 Semester"
    assert summary["TOTAL MATA KULIAH"] == "3 Mata Kuliah"
    assert summary["TOTAL SKS TERCATAT"] == "9 SKS"
    assert summary["STATUS DATA AKADEMIK"] == "Tersimpan"


# Scenario ID: TS_AK_003 | Case ID: TC_AK_003_01
# Test Scenario: Mengubah Data Akademik yang Sudah Tersimpan (AC-03) | Type: Positive
def test_tc_ak_003_01_mengubah_data_akademik_tersimpan(application, browser):
    state = prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 2,
                "course_code": "SI204",
                "course_name": "Pemrograman Berorientasi Objek",
                "sks": 3,
                "grade": "B",
            }
        ],
    )
    record_id = state["records_a"][0]["id"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    click(browser, f'a[href$="/academic-profile/{record_id}/edit"]')
    WebDriverWait(browser, TIMEOUT).until(EC.url_contains(f"/academic-profile/{record_id}/edit"))
    visible(browser, "#edit-academic-heading")

    Select(visible(browser, "#grade")).select_by_value("A")
    fill(browser, "#notes", "Peningkatan nilai setelah perbaikan tugas besar")
    click(browser, f'form[action$="/academic-profile/{record_id}"] button[type="submit"]')

    notice = visible(browser, ".ac-notice--success")
    assert "berhasil diperbarui" in notice.text

    card = visible(browser, ".ac-semester-card")
    assert "A" in card.text
    assert "Peningkatan nilai setelah perbaikan tugas besar" in card.text

    db = fetch_academic_db_state(application)
    assert db["records"][0]["grade"] == "A"
    assert db["records"][0]["notes"] == "Peningkatan nilai setelah perbaikan tugas besar"


# Scenario ID: TS_AK_003 | Case ID: TC_AK_003_02
# Test Scenario: Mencegah Perubahan Data Saat Pengajuan Sedang Ditinjau (AC-03) | Type: Negative
def test_tc_ak_003_02_mencegah_perubahan_data_saat_under_review(application, browser):
    state = prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 3,
                "course_code": "SI301",
                "course_name": "Rekayasa Perangkat Lunak",
                "sks": 3,
                "grade": "B",
            }
        ],
        draft_status="UNDER_REVIEW",
    )
    record_id = state["records_a"][0]["id"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    lock_banner = visible(browser, ".ac-notice--warning")
    assert "dikunci" in lock_banner.text.lower()
    assert "under review" in lock_banner.text.lower()
    assert not browser.find_elements(By.CSS_SELECTOR, f'a[href$="/academic-profile/{record_id}/edit"]')
    assert not browser.find_elements(By.CSS_SELECTOR, 'form[action$="/academic-profile"] button[type="submit"]')

    # Coba akses langsung halaman edit
    browser.get(url + f"/academic-profile/{record_id}/edit")
    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(url + ACADEMIC_PATH))
    err_notice = visible(browser, ".ac-notice--error")
    assert "dikunci" in err_notice.text.lower()

    # Coba kirim permintaan PUT langsung
    submit_method_request_from_browser(
        browser,
        url + f"/academic-profile/{record_id}",
        "PUT",
        {
            "entry_mode": "manual",
            "semester": "3",
            "course_name": "Rekayasa Perangkat Lunak Hacked",
            "sks": "3",
            "grade": "A",
        },
    )
    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(url + ACADEMIC_PATH))
    err_notice = visible(browser, ".ac-notice--error")
    assert "dikunci" in err_notice.text.lower()

    db = fetch_academic_db_state(application)
    assert db["records"][0]["course_name"] == "Rekayasa Perangkat Lunak"
    assert db["records"][0]["grade"] == "B"


# Scenario ID: TS_AK_003 | Case ID: TC_AK_003_03
# Test Scenario: Mencegah Perubahan Data Setelah Hasil Assessment Dipublikasikan (AC-03) | Type: Negative
def test_tc_ak_003_03_mencegah_perubahan_data_saat_published(application, browser):
    state = prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 4,
                "course_code": "SI402",
                "course_name": "Manajemen Proyek TI",
                "sks": 3,
                "grade": "AB",
            }
        ],
        draft_status="PUBLISHED",
    )
    record_id = state["records_a"][0]["id"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    lock_banner = visible(browser, ".ac-notice--warning")
    assert "dikunci" in lock_banner.text.lower()
    assert "published" in lock_banner.text.lower()
    assert not browser.find_elements(By.CSS_SELECTOR, f'a[href$="/academic-profile/{record_id}/edit"]')

    browser.get(url + f"/academic-profile/{record_id}/edit")
    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(url + ACADEMIC_PATH))
    assert "dikunci" in visible(browser, ".ac-notice--error").text.lower()

    submit_method_request_from_browser(
        browser,
        url + f"/academic-profile/{record_id}",
        "PUT",
        {
            "entry_mode": "manual",
            "semester": "4",
            "course_name": "Manajemen Proyek Diubah",
            "sks": "3",
            "grade": "A",
        },
    )
    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(url + ACADEMIC_PATH))
    assert "dikunci" in visible(browser, ".ac-notice--error").text.lower()

    db = fetch_academic_db_state(application)
    assert db["records"][0]["course_name"] == "Manajemen Proyek TI"
    assert db["records"][0]["grade"] == "AB"


# Scenario ID: TS_AK_004 | Case ID: TC_AK_004_01
# Test Scenario: Menghapus Data Akademik yang Tidak Terkunci (AC-04) | Type: Positive
def test_tc_ak_004_01_menghapus_data_akademik_tidak_terkunci(application, browser):
    state = prepare_academic_state(
        application,
        records_a=[
            {"semester": 1, "course_code": "SI101", "course_name": "Matematika Informatika", "sks": 3, "grade": "B"},
            {"semester": 2, "course_code": "SI202", "course_name": "Jaringan Komputer", "sks": 4, "grade": "A"},
        ],
    )
    delete_id = state["records_a"][0]["id"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    click(browser, f'form[action$="/academic-profile/{delete_id}"] button[type="submit"]')
    WebDriverWait(browser, TIMEOUT).until(EC.alert_is_present()).accept()

    notice = visible(browser, ".ac-notice--success")
    assert "Matematika Informatika" in notice.text
    assert "berhasil dihapus" in notice.text

    summary = get_summary_values(browser)
    assert summary["SEMESTER TERCATAT"] == "1 Semester"
    assert summary["TOTAL MATA KULIAH"] == "1 Mata Kuliah"
    assert summary["TOTAL SKS TERCATAT"] == "4 SKS"

    page_text = visible(browser, ".ac-semester-card").text
    assert "Matematika Informatika" not in page_text
    assert "Jaringan Komputer" in page_text

    db = fetch_academic_db_state(application)
    assert db["count"] == 1
    assert db["records"][0]["course_name"] == "Jaringan Komputer"


# Scenario ID: TS_AK_004 | Case ID: TC_AK_004_02
# Test Scenario: Mencegah Penghapusan Data Saat Pengajuan Terkunci (AC-04) | Type: Negative
def test_tc_ak_004_02_mencegah_hapus_data_saat_pengajuan_terkunci(application, browser):
    state = prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 3,
                "course_code": "SI305",
                "course_name": "Sistem Enterprise",
                "sks": 3,
                "grade": "A",
            }
        ],
        draft_status="UNDER_REVIEW",
    )
    record_id = state["records_a"][0]["id"]

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    lock_banner = visible(browser, ".ac-notice--warning")
    assert "dikunci" in lock_banner.text.lower()
    assert not browser.find_elements(By.CSS_SELECTOR, f'form[action$="/academic-profile/{record_id}"] button')

    submit_method_request_from_browser(browser, url + f"/academic-profile/{record_id}", "DELETE")
    WebDriverWait(browser, TIMEOUT).until(EC.url_to_be(url + ACADEMIC_PATH))
    err_notice = visible(browser, ".ac-notice--error")
    assert "dikunci" in err_notice.text.lower()

    db = fetch_academic_db_state(application)
    assert db["count"] == 1
    assert db["records"][0]["course_name"] == "Sistem Enterprise"


# Scenario ID: TS_AK_005 | Case ID: TC_AK_005_01
# Test Scenario: Memvalidasi Kelengkapan Data Wajib (AC-05) | Type: Negative
def test_tc_ak_005_01_validasi_kelengkapan_data_wajib(application, browser):
    prepare_academic_state(application)
    url = login_as(browser, application)
    open_academic_profile(browser, url)

    switch_entry_mode(browser, "manual")
    # Nonaktifkan validasi HTML5 browser untuk menguji validasi wajib di server
    browser.execute_script(
        "document.querySelector('form[action$=\"/academic-profile\"]').setAttribute('novalidate', 'novalidate');"
    )
    fill(browser, "#sks", "")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    err_banner = visible(browser, ".ac-notice--error")
    assert err_banner.is_displayed()
    inline_errors = [el.text.strip() for el in browser.find_elements(By.CSS_SELECTOR, ".ac-error")]
    assert any("Semester wajib dipilih" in msg for msg in inline_errors)
    assert any("Nama mata kuliah wajib diisi" in msg for msg in inline_errors)
    assert any("Jumlah SKS wajib diisi" in msg for msg in inline_errors)
    assert any("Nilai KHS wajib dipilih" in msg for msg in inline_errors)

    assert fetch_academic_db_state(application)["count"] == 0


# Scenario ID: TS_AK_005 | Case ID: TC_AK_005_02
# Test Scenario: Memvalidasi Batas Semester dan Bobot SKS (AC-05) | Type: Negative
def test_tc_ak_005_02_validasi_batas_semester_dan_bobot_sks(application, browser):
    prepare_academic_state(application)
    url = login_as(browser, application)
    open_academic_profile(browser, url)

    switch_entry_mode(browser, "manual")
    browser.execute_script(
        """
        const form = document.querySelector('form[action$="/academic-profile"]');
        form.setAttribute('novalidate', 'novalidate');
        const sem = document.getElementById('semester');
        const opt = document.createElement('option');
        opt.value = '15';
        opt.text = 'Semester 15';
        sem.appendChild(opt);
        sem.value = '15';
        """
    )
    fill(browser, "#course_name", "Uji Batas Semester dan SKS")
    fill(browser, "#sks", "7")
    Select(visible(browser, "#grade")).select_by_value("A")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    visible(browser, ".ac-notice--error")
    inline_errors = [el.text.strip() for el in browser.find_elements(By.CSS_SELECTOR, ".ac-error")]
    assert any("maksimal Semester 14" in msg for msg in inline_errors)
    assert any("maksimal 6" in msg for msg in inline_errors)
    assert fetch_academic_db_state(application)["count"] == 0


# Scenario ID: TS_AK_005 | Case ID: TC_AK_005_03
# Test Scenario: Memvalidasi Format Nilai KHS (AC-05) | Type: Negative
def test_tc_ak_005_03_validasi_format_nilai_khs(application, browser):
    prepare_academic_state(application)
    url = login_as(browser, application)
    open_academic_profile(browser, url)

    switch_entry_mode(browser, "manual")
    Select(visible(browser, "#semester")).select_by_value("2")
    fill(browser, "#course_name", "Uji Nilai Tidak Valid")
    fill(browser, "#sks", "3")
    browser.execute_script(
        """
        const gradeSelect = document.getElementById('grade');
        const opt = document.createElement('option');
        opt.value = 'Z';
        opt.text = 'Z — Invalid';
        gradeSelect.appendChild(opt);
        gradeSelect.value = 'Z';
        """
    )
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    visible(browser, ".ac-notice--error")
    inline_errors = [el.text.strip() for el in browser.find_elements(By.CSS_SELECTOR, ".ac-error")]
    assert any("Nilai KHS harus salah satu dari: A, AB, B, BC, C, D, E" in msg for msg in inline_errors)
    assert fetch_academic_db_state(application)["count"] == 0


# Scenario ID: TS_AK_005 | Case ID: TC_AK_005_04
# Test Scenario: Mencegah Data Mata Kuliah Duplikat pada Semester yang Sama (AC-05) | Type: Negative
def test_tc_ak_005_04_mencegah_duplikat_mata_kuliah_semester_sama(application, browser):
    prepare_academic_state(
        application,
        records_a=[
            {
                "semester": 1,
                "course_code": "SI105",
                "course_name": "Pemrograman Web",
                "sks": 3,
                "grade": "C",
            }
        ],
    )

    url = login_as(browser, application)
    open_academic_profile(browser, url)

    # Coba input nama mata kuliah yang sama pada Semester 1 -> harus ditolak
    switch_entry_mode(browser, "manual")
    Select(visible(browser, "#semester")).select_by_value("1")
    fill(browser, "#course_name", "pemrograman web")
    fill(browser, "#sks", "3")
    Select(visible(browser, "#grade")).select_by_value("B")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    err_banner = visible(browser, ".ac-notice--error")
    assert "sudah tercatat pada Semester 1" in err_banner.text
    assert fetch_academic_db_state(application)["count"] == 1

    # Mata kuliah yang sama tetap dapat dicatat pada Semester berbeda (Semester 3)
    Select(visible(browser, "#semester")).select_by_value("3")
    fill(browser, "#course_name", "Pemrograman Web")
    fill(browser, "#sks", "3")
    Select(visible(browser, "#grade")).select_by_value("A")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    visible(browser, ".ac-notice--success")
    assert fetch_academic_db_state(application)["count"] == 2


# Scenario ID: TS_AK_006 | Case ID: TC_AK_006_01
# Test Scenario: Memastikan Mahasiswa Hanya Melihat Data Akademik Miliknya (AC-06) | Type: Positive
def test_tc_ak_006_01_mahasiswa_hanya_melihat_data_miliknya(application, browser):
    prepare_academic_state(
        application,
        records_a=[
            {"semester": 1, "course_code": "SIA01", "course_name": "Mata Kuliah Mahasiswa A", "sks": 3, "grade": "A"}
        ],
        records_b=[
            {"semester": 2, "course_code": "SIB99", "course_name": "Rahasia Akademik Mahasiswa B", "sks": 4, "grade": "B"}
        ],
    )

    url = login_as(browser, application, STUDENT_A_EMAIL)
    open_academic_profile(browser, url)

    page_source = browser.page_source
    assert "Mata Kuliah Mahasiswa A" in page_source
    assert "Rahasia Akademik Mahasiswa B" not in page_source
    assert "SIB99" not in page_source


# Scenario ID: TS_AK_006 | Case ID: TC_AK_006_02
# Test Scenario: Mencegah Akses dan Pengelolaan Data Akademik Mahasiswa Lain (AC-06) | Type: Negative
def test_tc_ak_006_02_mencegah_akses_edit_ubah_hapus_data_mahasiswa_lain(application, browser):
    state = prepare_academic_state(
        application,
        records_b=[
            {
                "semester": 4,
                "course_code": "SIB404",
                "course_name": "Keamanan Sistem Mahasiswa B",
                "sks": 3,
                "grade": "A",
            }
        ],
    )
    record_b_id = state["records_b"][0]["id"]

    url = login_as(browser, application, STUDENT_A_EMAIL)

    # 1. Coba akses halaman edit milik Mahasiswa B -> 403 Forbidden
    browser.get(url + f"/academic-profile/{record_b_id}/edit")
    WebDriverWait(browser, TIMEOUT).until(lambda d: "403" in d.title or "403" in d.page_source)

    # Kembali ke halaman academic milik A agar memiliki <meta name="csrf-token">
    open_academic_profile(browser, url)

    # 2. Coba kirim PUT update terhadap record milik Mahasiswa B -> 403 Forbidden
    submit_method_request_from_browser(
        browser,
        url + f"/academic-profile/{record_b_id}",
        "PUT",
        {
            "entry_mode": "manual",
            "semester": "4",
            "course_name": "Diubah Mahasiswa A",
            "sks": "3",
            "grade": "E",
        },
    )
    WebDriverWait(browser, TIMEOUT).until(lambda d: "403" in d.title or "403" in d.page_source)

    # 3. Coba kirim DELETE terhadap record milik Mahasiswa B -> 403 Forbidden
    open_academic_profile(browser, url)
    submit_method_request_from_browser(browser, url + f"/academic-profile/{record_b_id}", "DELETE")
    WebDriverWait(browser, TIMEOUT).until(lambda d: "403" in d.title or "403" in d.page_source)

    db_b = fetch_academic_db_state(application, STUDENT_B_EMAIL)
    assert db_b["count"] == 1
    assert db_b["records"][0]["course_name"] == "Keamanan Sistem Mahasiswa B"
    assert db_b["records"][0]["grade"] == "A"


# Scenario ID: TS_AK_007 | Case ID: TC_AK_007_01
# Test Scenario: Menambahkan Data Akademik Secara Manual Tanpa Integrasi Otomatis (AC-07) | Type: Positive
def test_tc_ak_007_01_input_manual_tanpa_integrasi_kampus(application, browser):
    prepare_academic_state(application, seed_catalog=False)
    url = login_as(browser, application)
    open_academic_profile(browser, url)

    # Pastikan tidak ada data KHS yang tertarik otomatis dari SIAKAD/kampus
    empty_heading = visible(browser, "#empty-academic-title")
    assert "Belum ada data akademik & KHS tercatat" in empty_heading.text

    switch_entry_mode(browser, "manual")
    Select(visible(browser, "#semester")).select_by_value("4")
    fill(browser, "#course_code", "SI205")
    fill(browser, "#course_name", "Tata Kelola Teknologi Informasi")
    fill(browser, "#sks", "3")
    Select(visible(browser, "#grade")).select_by_value("AB")
    click(browser, 'form[action$="/academic-profile"] button[type="submit"]')

    visible(browser, ".ac-notice--success")
    card = visible(browser, ".ac-semester-card")
    assert "Semester 4" in card.text
    assert "SI205" in card.text
    assert "Tata Kelola Teknologi Informasi" in card.text
    assert "3 SKS" in card.text
    assert "AB" in card.text

    db = fetch_academic_db_state(application)
    assert db["count"] == 1
    assert db["records"][0]["course_id"] is None
    assert db["records"][0]["course_code"] == "SI205"
    assert db["records"][0]["course_name"] == "Tata Kelola Teknologi Informasi"

