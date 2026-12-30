"""Functional browser tests for US-22 (Career Progress Tracking) using an isolated, seeded SQLite database."""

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
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
SCREENSHOT_DIR = Path(__file__).resolve().parent / "screenshots"
PROGRESS_PATH = "/progress-tracking"
TIMEOUT = 20

STUDENT_A_EMAIL = "mahasiswa@careercompass.test"
STUDENT_B_NAME = "Mahasiswa B Demo"
STUDENT_B_EMAIL = "mahasiswa.b@careercompass.test"

EXPECTED_GROUPS = [
    "Career Assessment & Academic Analysis",
    "Career Exploration & Career Path",
    "Career Action Plan",
    "Event Management",
    "Portfolio & CV Builder",
    "Career Progress Tracking",
]

TEST_CASE_SCREENSHOTS = {
    "test_tc_progress_001_menampilkan_daftar_checklist": "TC-PROGRESS_001.png",
    "test_tc_progress_002_menandai_aktivitas_selesai": "TC-PROGRESS_002.png",
    "test_tc_progress_003_membatalkan_tanda_centang": "TC-PROGRESS_003.png",
    "test_tc_progress_004_menyimpan_status_berdasarkan_akun": "TC-PROGRESS_004.png",
    "test_tc_progress_005_checklist_terpisah_antar_akun": "TC-PROGRESS_005.png",
    "test_tc_progress_006_tanpa_verifikasi_otomatis": "TC-PROGRESS_006.png",
    "test_tc_progress_007_menampilkan_jumlah_dan_persentase_progres": "TC-PROGRESS_007.png",
    "test_tc_progress_008_memperbarui_progres_kelompok_checklist": "TC-PROGRESS_008.png",
}


@pytest.fixture
def application(tmp_path):
    """Siapkan database SQLite sementara, jalankan migrasi & seeder, lalu nyalakan server Laravel sementara."""
    database = tmp_path / "progress.sqlite"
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


def prepare_progress_data(application, prechecked_count=0, create_student_b=False):
    """Siapkan data checklist dan akun mahasiswa pada database SQLite sementara."""
    _, _, env, directory = application
    script = directory / "prepare-us22-data.php"
    script.write_text(
        r"""<?php
use App\Models\ProgressChecklistItem;
use App\Models\Role;
use App\Models\StudentProgressCheck;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$studentA = User::where('email', 'mahasiswa@careercompass.test')->firstOrFail();
$items = ProgressChecklistItem::active()->ordered()->get();
if ($items->isEmpty()) {
    throw new RuntimeException('Master checklist ProgressChecklistSeeder kosong.');
}

// Pastikan status awal mahasiswa A terkontrol sesuai jumlah prechecked_count
StudentProgressCheck::where('user_id', $studentA->id)->delete();

$precheckedCount = max(0, (int) ($argv[1] ?? 0));
$precheckedIds = [];
foreach ($items->take($precheckedCount) as $item) {
    $check = StudentProgressCheck::create([
        'user_id' => $studentA->id,
        'checklist_item_id' => $item->id,
        'is_completed' => true,
        'completed_at' => now(),
    ]);
    $precheckedIds[] = $check->checklist_item_id;
}

if (($argv[2] ?? '0') === '1') {
    $role = Role::where('name', Role::MAHASISWA)->firstOrFail();
    $studentB = User::where('email', $argv[4])->first();
    if (! $studentB) {
        $studentB = new User([
            'name' => $argv[3],
            'email' => $argv[4],
            'password' => config('career_compass.demo_password'),
        ]);
        $studentB->role()->associate($role);
        $studentB->save();
    }
    StudentProgressCheck::where('user_id', $studentB->id)->delete();
}

echo json_encode([
    'total' => $items->count(),
    'completed' => count($precheckedIds),
    'pending' => $items->count() - count($precheckedIds),
    'prechecked_ids' => $precheckedIds,
    'first_item_id' => $items->first()->id,
    'first_item_title' => $items->first()->title,
]);
""",
        encoding="utf-8",
    )

    output = subprocess.check_output(
        [
            os.getenv("PHP_BINARY", "php"),
            str(script),
            str(prechecked_count),
            "1" if create_student_b else "0",
            STUDENT_B_NAME,
            STUDENT_B_EMAIL,
        ],
        cwd=ROOT,
        env=env,
        text=True,
    )
    return json.loads(output)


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


def logout_via_sidebar(driver):
    click(driver, "#app-sidebar button.nav-link--logout")
    visible(driver, "[data-auth-form]")


def open_progress_via_sidebar(driver):
    click(driver, f'#app-sidebar a[href$="{PROGRESS_PATH}"]')
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(PROGRESS_PATH))
    visible(driver, ".progress-page")
    assert visible(driver, ".progress-page-header h1").text.strip() == "Career Progress Tracking"


def toggle_item_and_wait(driver, item_id, expected_pressed):
    row_selector = f"#item-row-{item_id}"
    btn_selector = f"{row_selector} button.progress-checkbox"
    click(driver, btn_selector)

    expected_str = "true" if expected_pressed else "false"
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: (
            d.find_element(By.CSS_SELECTOR, btn_selector).get_attribute("aria-pressed") == expected_str
            and d.find_element(By.CSS_SELECTOR, btn_selector).is_enabled()
        )
    )

    row = driver.find_element(By.CSS_SELECTOR, row_selector)
    has_checked_class = "is-checked" in (row.get_attribute("class") or "").split()
    assert has_checked_class is expected_pressed


def read_overall_summary(driver):
    done = int(visible(driver, ".progress-stat-num--done").text.strip())
    pending = int(visible(driver, ".progress-stat-num--pending").text.strip())
    total = int(visible(driver, ".progress-stat-num--total").text.strip())
    pct_text = visible(driver, ".progress-ring-pct").text.strip()
    pct_val = int(visible(driver, ".progress-ring").get_attribute("aria-valuenow"))
    return {
        "done": done,
        "pending": pending,
        "total": total,
        "pct_text": pct_text,
        "pct_val": pct_val,
    }


def read_group_summary(driver, group_key):
    group = visible(driver, f"#group-{group_key}")
    count_text = group.find_element(By.CSS_SELECTOR, ".progress-group-count").text.strip()
    pct_text = group.find_element(By.CSS_SELECTOR, ".progress-group-pct").text.strip()
    status_text = group.find_element(By.CSS_SELECTOR, ".progress-group-status").text.strip()
    bar_width = group.find_element(By.CSS_SELECTOR, ".progress-group-bar-fill").get_attribute("style")
    sidebar_pct = driver.find_element(
        By.CSS_SELECTOR,
        f'.progress-summary-item[data-group-key="{group_key}"] .progress-summary-pct',
    ).text.strip()
    return {
        "count": count_text,
        "pct": pct_text,
        "status": status_text,
        "bar_width": bar_width,
        "sidebar_pct": sidebar_pct,
    }


def calc_percentage(completed, total):
    return round((completed / total) * 100) if total > 0 else 0


# Scenario ID: SC-22-01 – Menampilkan daftar checklist aktivitas persiapan karier (AC-01)
# Jenis: Positive
# Precondition: Mahasiswa sudah login ke Career Compass.
def test_tc_progress_001_menampilkan_daftar_checklist(application, browser):
    data = prepare_progress_data(application, prechecked_count=0)
    url = login_as(browser, application, STUDENT_A_EMAIL)

    # Langkah 1: Buka menu Career Progress melalui navigasi mahasiswa.
    open_progress_via_sidebar(browser)
    assert browser.current_url.startswith(url + PROGRESS_PATH)
    assert visible(browser, ".progress-page-header h1").text.strip() == "Career Progress Tracking"

    # Langkah 2: Amati daftar kelompok dan aktivitas checklist yang tersedia.
    groups = browser.find_elements(By.CSS_SELECTOR, "section.progress-group-card")
    assert len(groups) == len(EXPECTED_GROUPS)
    titles = [g.find_element(By.CSS_SELECTOR, ".progress-group-title").text.strip() for g in groups]
    assert titles == EXPECTED_GROUPS

    # Langkah 3: Periksa beberapa item aktivitas pada setiap kelompok checklist.
    all_items = browser.find_elements(By.CSS_SELECTOR, "li.progress-checklist-item")
    assert len(all_items) == data["total"]
    for group in groups:
        items = group.find_elements(By.CSS_SELECTOR, "li.progress-checklist-item")
        assert len(items) >= 1
        for item in items:
            label = item.find_element(By.CSS_SELECTOR, ".progress-checklist-label").text.strip()
            checkbox = item.find_element(By.CSS_SELECTOR, "button.progress-checkbox")
            assert label != ""
            assert checkbox.is_displayed()
            assert checkbox.get_attribute("aria-pressed") in ("true", "false")


# Scenario ID: SC-22-02 – Menandai aktivitas yang telah dilakukan (AC-02, AC-07)
# Jenis: Positive
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Terdapat aktivitas yang belum dicentang.
def test_tc_progress_002_menandai_aktivitas_selesai(application, browser):
    data = prepare_progress_data(application, prechecked_count=0)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Pilih salah satu aktivitas yang belum dicentang.
    item_id = data["first_item_id"]
    row = visible(browser, f"#item-row-{item_id}")
    btn = row.find_element(By.CSS_SELECTOR, "button.progress-checkbox")
    assert btn.get_attribute("aria-pressed") == "false"
    assert "is-checked" not in (row.get_attribute("class") or "").split()

    before = read_overall_summary(browser)
    assert before["done"] == 0

    # Langkah 2: Klik checkbox pada aktivitas tersebut.
    toggle_item_and_wait(browser, item_id, expected_pressed=True)

    # Langkah 3: Amati ringkasan progres setelah aktivitas dicentang.
    after = read_overall_summary(browser)
    assert after["done"] == before["done"] + 1
    assert after["pending"] == before["pending"] - 1
    assert after["total"] == data["total"]
    expected_pct = calc_percentage(after["done"], after["total"])
    assert after["pct_val"] == expected_pct
    assert after["pct_text"] == f"{expected_pct}%"


# Scenario ID: SC-22-03 – Membatalkan tanda centang aktivitas (AC-03, AC-07)
# Jenis: Positive
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Terdapat minimal satu aktivitas yang sudah dicentang.
def test_tc_progress_003_membatalkan_tanda_centang(application, browser):
    data = prepare_progress_data(application, prechecked_count=2)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Pilih salah satu aktivitas yang sebelumnya sudah dicentang.
    item_id = data["prechecked_ids"][0]
    row = visible(browser, f"#item-row-{item_id}")
    btn = row.find_element(By.CSS_SELECTOR, "button.progress-checkbox")
    assert btn.get_attribute("aria-pressed") == "true"
    assert "is-checked" in (row.get_attribute("class") or "").split()

    before = read_overall_summary(browser)
    assert before["done"] == 2

    # Langkah 2: Klik kembali checkbox aktivitas tersebut.
    toggle_item_and_wait(browser, item_id, expected_pressed=False)

    # Langkah 3: Amati ringkasan progres setelah tanda centang dibatalkan.
    after = read_overall_summary(browser)
    assert after["done"] == before["done"] - 1
    assert after["pending"] == before["pending"] + 1
    assert after["total"] == data["total"]
    expected_pct = calc_percentage(after["done"], after["total"])
    assert after["pct_val"] == expected_pct
    assert after["pct_text"] == f"{expected_pct}%"


# Scenario ID: SC-22-04 – Menyimpan status checklist berdasarkan akun mahasiswa (AC-04)
# Jenis: Positive
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Terdapat aktivitas checklist yang dapat diubah.
def test_tc_progress_004_menyimpan_status_berdasarkan_akun(application, browser):
    data = prepare_progress_data(application, prechecked_count=0)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Centang salah satu aktivitas yang belum selesai.
    item_id = data["first_item_id"]
    toggle_item_and_wait(browser, item_id, expected_pressed=True)
    summary_before_reload = read_overall_summary(browser)

    # Langkah 2: Muat ulang halaman Career Progress.
    browser.refresh()
    visible(browser, ".progress-page")
    assert visible(browser, ".progress-page-header h1").text.strip() == "Career Progress Tracking"

    # Langkah 3: Periksa kembali aktivitas yang sebelumnya dicentang.
    row_after = visible(browser, f"#item-row-{item_id}")
    btn_after = row_after.find_element(By.CSS_SELECTOR, "button.progress-checkbox")
    assert btn_after.get_attribute("aria-pressed") == "true"
    assert "is-checked" in (row_after.get_attribute("class") or "").split()

    summary_after_reload = read_overall_summary(browser)
    assert summary_after_reload == summary_before_reload


# Scenario ID: SC-22-05 – Memastikan checklist terpisah untuk setiap akun mahasiswa (AC-04, AC-08)
# Jenis: Positive
# Precondition: Tersedia dua akun mahasiswa berbeda. Masing-masing dapat login ke Career Compass.
def test_tc_progress_005_checklist_terpisah_antar_akun(application, browser):
    data = prepare_progress_data(application, prechecked_count=0, create_student_b=True)
    item_id = data["first_item_id"]

    # Langkah 1: Login menggunakan akun mahasiswa A dan ubah status salah satu aktivitas checklist.
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)
    toggle_item_and_wait(browser, item_id, expected_pressed=True)
    summary_a = read_overall_summary(browser)
    assert summary_a["done"] == 1

    # Langkah 2: Logout, kemudian login menggunakan akun mahasiswa B dan buka Career Progress.
    logout_via_sidebar(browser)
    login_as(browser, application, STUDENT_B_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 3: Periksa status aktivitas yang sama pada akun mahasiswa B.
    row_b = visible(browser, f"#item-row-{item_id}")
    btn_b = row_b.find_element(By.CSS_SELECTOR, "button.progress-checkbox")
    assert btn_b.get_attribute("aria-pressed") == "false"
    assert "is-checked" not in (row_b.get_attribute("class") or "").split()

    summary_b = read_overall_summary(browser)
    assert summary_b["done"] == 0
    assert summary_b["pending"] == data["total"]
    assert summary_b["pct_text"] == "0%"


# Scenario ID: SC-22-06 – Tidak melakukan verifikasi otomatis atas aktivitas yang dicentang (AC-09)
# Jenis: Negative
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Terdapat aktivitas yang belum dicentang.
def test_tc_progress_006_tanpa_verifikasi_otomatis(application, browser):
    data = prepare_progress_data(application, prechecked_count=0)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Pilih aktivitas yang belum dicentang.
    item_id = data["first_item_id"]
    row = visible(browser, f"#item-row-{item_id}")
    assert row.find_element(By.CSS_SELECTOR, "button.progress-checkbox").get_attribute("aria-pressed") == "false"

    # Pastikan tidak ada input file / form bukti pada halaman sebelum atau saat centang
    assert browser.find_elements(By.CSS_SELECTOR, "input[type='file']") == []

    # Langkah 2: Centang aktivitas tersebut tanpa mengunggah bukti atau meminta persetujuan pihak lain.
    toggle_item_and_wait(browser, item_id, expected_pressed=True)

    # Langkah 3: Amati status aktivitas setelah dicentang.
    assert browser.find_elements(By.CSS_SELECTOR, "input[type='file'], dialog[open], .modal.show") == []
    page_text = visible(browser, ".progress-page").text
    for forbidden_verification in (
        "Unggah Bukti",
        "Upload Bukti",
        "Menunggu Verifikasi",
        "Persetujuan Admin",
        "Verifikasi Assessor",
    ):
        assert forbidden_verification not in page_text

    summary = read_overall_summary(browser)
    assert summary["done"] == 1


# Scenario ID: SC-22-07 – Menampilkan jumlah aktivitas dan persentase progres (AC-05, AC-06, AC-07)
# Jenis: Positive
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Daftar checklist memiliki aktivitas yang dapat dihitung.
def test_tc_progress_007_menampilkan_jumlah_dan_persentase_progres(application, browser):
    data = prepare_progress_data(application, prechecked_count=3)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Amati jumlah aktivitas selesai, belum selesai, dan total aktivitas pada ringkasan progres.
    initial = read_overall_summary(browser)
    assert initial["done"] == data["completed"]
    assert initial["pending"] == data["pending"]
    assert initial["total"] == data["total"]

    # Langkah 2: Hitung persentase progres berdasarkan jumlah aktivitas selesai dibagi total aktivitas checklist.
    expected_initial_pct = calc_percentage(data["completed"], data["total"])
    assert initial["pct_val"] == expected_initial_pct
    assert initial["pct_text"] == f"{expected_initial_pct}%"

    # Langkah 3: Centang satu aktivitas yang belum selesai, lalu amati kembali ringkasan progres.
    unchecked_row = next(
        el for el in browser.find_elements(By.CSS_SELECTOR, "li.progress-checklist-item")
        if "is-checked" not in (el.get_attribute("class") or "").split()
    )
    unchecked_id = int(unchecked_row.get_attribute("id").replace("item-row-", ""))
    toggle_item_and_wait(browser, unchecked_id, expected_pressed=True)

    updated = read_overall_summary(browser)
    expected_done = data["completed"] + 1
    expected_pending = data["pending"] - 1
    expected_updated_pct = calc_percentage(expected_done, data["total"])

    assert updated["done"] == expected_done
    assert updated["pending"] == expected_pending
    assert updated["total"] == data["total"]
    assert updated["pct_val"] == expected_updated_pct
    assert updated["pct_text"] == f"{expected_updated_pct}%"


# Scenario ID: SC-22-08 – Memperbarui progres pada setiap kelompok checklist (AC-07)
# Jenis: Positive
# Precondition: Mahasiswa sudah login dan berada pada halaman Career Progress. Terdapat kelompok checklist dengan beberapa aktivitas.
def test_tc_progress_008_memperbarui_progres_kelompok_checklist(application, browser):
    prepare_progress_data(application, prechecked_count=0)
    login_as(browser, application, STUDENT_A_EMAIL)
    open_progress_via_sidebar(browser)

    # Langkah 1: Pilih salah satu kelompok aktivitas dan amati jumlah atau indikator progres kelompok tersebut.
    target_group = "career_exploration"
    group_card = visible(browser, f"#group-{target_group}")
    group_items = group_card.find_elements(By.CSS_SELECTOR, "li.progress-checklist-item")
    group_total = len(group_items)
    assert group_total >= 1

    before_group = read_group_summary(browser, target_group)
    assert before_group["count"] == f"0/{group_total}"
    assert before_group["pct"] == "0%"
    assert before_group["status"] == "Belum Dimulai"
    assert before_group["sidebar_pct"] == "0%"

    # Langkah 2: Centang satu aktivitas yang belum selesai pada kelompok tersebut.
    first_group_item_id = int(group_items[0].get_attribute("id").replace("item-row-", ""))
    toggle_item_and_wait(browser, first_group_item_id, expected_pressed=True)

    # Langkah 3: Amati kembali indikator progres kelompok aktivitas.
    after_group = read_group_summary(browser, target_group)
    expected_group_pct = calc_percentage(1, group_total)
    expected_status = "Selesai" if expected_group_pct == 100 else "Dalam Proses"

    assert after_group["count"] == f"1/{group_total}"
    assert after_group["pct"] == f"{expected_group_pct}%"
    assert after_group["status"] == expected_status
    assert after_group["sidebar_pct"] == f"{expected_group_pct}%"
    assert f"{expected_group_pct}%" in (after_group["bar_width"] or "")
