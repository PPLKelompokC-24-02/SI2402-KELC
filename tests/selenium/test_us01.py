"""Functional browser tests for US-01 using an isolated, seeded Laravel database."""

import base64
import os
import secrets
import socket
import subprocess
import time
from pathlib import Path
from urllib.error import URLError
from urllib.request import urlopen
from uuid import uuid4

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
LIST = "/admin/assessment/questions"
LABELS = ["Tidak Setuju", "Cenderung Tidak Setuju", "Netral", "Setuju", "Sangat Setuju"]


@pytest.fixture(scope="session")
def application(tmp_path_factory):
    """Start Laravel on a temporary SQLite database, never the development DB."""
    directory = tmp_path_factory.mktemp("career-compass-us01")
    database = directory / "assessment.sqlite"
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
        "APP_CONFIG_CACHE": str(directory / "config.php"),
        "APP_ROUTES_CACHE": str(directory / "routes.php"),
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
        cwd=ROOT, env=env, check=True,
    )
    with (directory / "server.log").open("w", encoding="utf-8") as log:
        server = subprocess.Popen(
            [php, "-S", f"127.0.0.1:{port}",
             str(ROOT / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php")],
            cwd=ROOT / "public", env=env, stdout=log, stderr=subprocess.STDOUT,
        )
        try:
            deadline = time.monotonic() + 30
            while time.monotonic() < deadline:
                if server.poll() is not None:
                    pytest.fail(f"Laravel berhenti. Lihat {directory / 'server.log'}")
                try:
                    with urlopen(url + "/login", timeout=2) as response:
                        if response.status == 200:
                            break
                except (URLError, TimeoutError):
                    time.sleep(0.25)
            else:
                pytest.fail(f"Laravel belum siap. Lihat {directory / 'server.log'}")
            yield url, password
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()


@pytest.fixture(scope="session")
def browser(application):
    options = webdriver.ChromeOptions()
    options.add_argument("--start-maximized")

    if os.getenv("SELENIUM_HEADLESS", "0") == "1":
        options.add_argument("--headless=new")

    if binary := os.getenv("CHROME_BINARY"):
        options.binary_location = binary

    service = (
        Service(os.environ["CHROMEDRIVER"])
        if os.getenv("CHROMEDRIVER")
        else Service()
    )

    driver = webdriver.Chrome(
        service=service,
        options=options
    )

    try:
        yield driver
    finally:
        driver.quit()


def visible(driver, selector):
    return WebDriverWait(driver, 20).until(EC.visibility_of_element_located((By.CSS_SELECTOR, selector)))


def click(driver, selector):
    WebDriverWait(driver, 20).until(EC.element_to_be_clickable((By.CSS_SELECTOR, selector))).click()


def fill(driver, selector, value):
    field = visible(driver, selector)
    field.clear()
    if value:
        field.send_keys(value)


def login(driver, application, role="admin"):
    url, password = application
    driver.get(url + "/login")
    fill(driver, "#email", f"{role}@careercompass.test")
    fill(driver, "#password", password)
    click(driver, "[data-auth-form] [type=submit]")
    WebDriverWait(driver, 20).until(EC.url_to_be(url + "/home"))


@pytest.fixture
def admin(browser, application):
    login_url, _ = application
    browser.delete_all_cookies()
    login(browser, application)
    return browser, login_url


def wait_list(driver):
    WebDriverWait(driver, 20).until(
        lambda d: any(d.find_element(By.CSS_SELECTOR, selector).is_displayed()
                      for selector in ("[data-results]", "[data-empty]", "[data-read-error]"))
    )
    error = driver.find_element(By.CSS_SELECTOR, "[data-read-error]")
    assert not error.is_displayed(), error.text


def open_list(driver, url):
    driver.get(url + LIST)
    wait_list(driver)


def category(driver, selector, code):
    select = Select(visible(driver, selector))
    option = next(option for option in select.options if option.text.startswith(code + " "))
    select.select_by_value(option.get_attribute("value"))
    return option.text.split(" — ", 1)[1]


def new_code():
    return "SEL-US01-" + uuid4().hex[:12]


def open_form(driver, url, code, statement, category_code="K01"):
    open_list(driver, url)
    click(driver, 'a[href$="/assessment/questions/create"]')
    visible(driver, "[data-editor]")
    fill(driver, "#code", code)
    fill(driver, "#statement", statement)
    if category_code:
        category(driver, "#assessment_category_id", category_code)


def search(driver, keyword, category_code=None, status=""):
    fill(driver, "#keyword", keyword)
    if category_code:
        category(driver, "#category-filter", category_code)
    else:
        Select(visible(driver, "#category-filter")).select_by_value("")
    Select(visible(driver, "#status-filter")).select_by_value(status)
    old_form = driver.find_element(By.CSS_SELECTOR, "[data-filters]")
    click(driver, "[data-filters] button[type=submit]")
    WebDriverWait(driver, 20).until(EC.staleness_of(old_form))
    wait_list(driver)


def question_row(driver, code):
    locator = (By.XPATH, f"//tbody[@data-rows]/tr[.//*[@data-code and text()='{code}']]")
    return WebDriverWait(driver, 20).until(EC.visibility_of_element_located(locator))


def create_question(driver, url, category_code="K01"):
    code = new_code()
    statement = f"Pernyataan pengujian Selenium {code}."
    open_form(driver, url, code, statement, category_code)
    click(driver, "[data-save]")
    assert "berhasil ditambahkan" in visible(driver, "[data-success]").text
    wait_list(driver)
    return code, statement


@pytest.fixture
def question(admin):
    driver, url = admin
    code, statement = create_question(driver, url)
    return driver, url, code, statement


# AC-01, AC-02, AC-03, AC-04, AC-05 from the PRD and existing US-01 feature tests.
def test_us01_01_login_admin(admin):
    driver, url = admin
    assert driver.current_url == url + "/home"
    assert "Bank Soal Assessment" in visible(driver, "#app-sidebar").text


def test_us01_02_open_management(admin):
    driver, _ = admin
    click(driver, '#app-sidebar a[href$="/admin/assessment/questions"]')
    wait_list(driver)
    assert visible(driver, "h1").text == "Manajemen Career Assessment"
    assert len(Select(visible(driver, "#category-filter")).options) == 4
    assert visible(driver, "[data-result-count]").text
    assert visible(driver, "[data-option-count]").text == "5"


def test_us01_03_create_valid(admin):
    driver, url = admin
    code, statement = create_question(driver, url)
    row = question_row(driver, code)
    assert row.find_element(By.CSS_SELECTOR, "[data-statement]").text == statement
    assert row.find_element(By.CSS_SELECTOR, "[data-status]").text == "Aktif"
    assert row.find_element(By.CSS_SELECTOR, "[data-option-count]").text == "5"
    driver.refresh()
    wait_list(driver)
    assert question_row(driver, code).is_displayed()


@pytest.mark.parametrize("missing", ["statement", "category", "code", "option-1"])
def test_us01_required_fields(admin, missing):
    driver, url = admin
    code = new_code()
    open_form(driver, url, code, "Pernyataan valid.", None if missing == "category" else "K01")
    field = "#assessment_category_id" if missing == "category" else "#" + missing
    if missing != "category":
        fill(driver, field, "")
    click(driver, "[data-save]")
    element = visible(driver, field)
    # The browser blocks submission for required fields; its message is localized.
    assert driver.execute_script("return arguments[0].validity.valueMissing", element)
    assert element.get_property("validationMessage")
    assert driver.current_url.endswith("/create")
    if missing != "code":
        open_list(driver, url)
        search(driver, code)
        assert visible(driver, "[data-empty-title]").text == "Soal tidak ditemukan"


def test_us01_05_duplicate_code(question):
    driver, url, code, _ = question
    open_form(driver, url, code, "Pernyataan untuk kode duplikat.")
    click(driver, "[data-save]")
    assert visible(driver, "#code-error").text == "Kode soal sudah digunakan."
    assert visible(driver, "#statement").get_attribute("value") == "Pernyataan untuk kode duplikat."
    assert driver.current_url.endswith("/create")
    open_list(driver, url)
    search(driver, code)
    assert len(driver.find_elements(By.CSS_SELECTOR, "[data-rows] tr")) == 1


def test_us01_07_detail(question):
    driver, _, code, statement = question
    question_row(driver, code).find_element(By.CSS_SELECTOR, "[data-show]").click()
    visible(driver, "[data-detail]")
    assert visible(driver, "[data-code]").text == code
    assert visible(driver, "[data-statement]").text == statement
    assert visible(driver, "[data-category]").text.startswith("K01")
    assert visible(driver, "[data-status]").text == "Aktif"
    assert [e.text for e in driver.find_elements(By.CSS_SELECTOR, "[data-options] [data-value]")] == list("12345")
    assert [e.text for e in driver.find_elements(By.CSS_SELECTOR, "[data-options] [data-label]")] == LABELS
    assert visible(driver, "[data-created]").text and visible(driver, "[data-updated]").text


def test_us01_08_edit(question):
    driver, _, code, statement = question
    question_row(driver, code).find_element(By.CSS_SELECTOR, "[data-edit]").click()
    visible(driver, "[data-editor]")
    assert visible(driver, "#statement").get_attribute("value") == statement
    changed = statement + " Diperbarui."
    fill(driver, "#statement", changed)
    name = category(driver, "#assessment_category_id", "K02")
    fill(driver, "#option-2", "Agak Tidak Setuju")
    click(driver, "[data-save]")
    assert "berhasil diperbarui" in visible(driver, "[data-success]").text
    wait_list(driver)
    row = question_row(driver, code)
    assert row.find_element(By.CSS_SELECTOR, "[data-statement]").text == changed
    assert row.find_element(By.CSS_SELECTOR, "[data-category]").text == name
    row.find_element(By.CSS_SELECTOR, "[data-show]").click()
    visible(driver, "[data-detail]")
    assert driver.find_elements(By.CSS_SELECTOR, "[data-options] [data-label]")[1].text == "Agak Tidak Setuju"


def change_status(driver, code, expected):
    original_row = question_row(driver, code)
    original_row.find_element(By.CSS_SELECTOR, "[data-change-status]").click()
    visible(driver, "[data-status-dialog]")
    click(driver, "[data-confirm-status]")
    message = "dinonaktifkan" if expected == "Nonaktif" else "diaktifkan kembali"
    assert message in visible(driver, "[data-success]").text
    WebDriverWait(driver, 20).until(EC.staleness_of(original_row))
    wait_list(driver)
    assert question_row(driver, code).find_element(By.CSS_SELECTOR, "[data-status]").text == expected


def test_us01_09_deactivate(question):
    driver, _, code, _ = question
    change_status(driver, code, "Nonaktif")
    driver.refresh()
    wait_list(driver)
    row = question_row(driver, code)
    assert row.find_element(By.CSS_SELECTOR, "[data-status]").text == "Nonaktif"
    assert row.find_element(By.CSS_SELECTOR, "[data-option-count]").text == "5"


def test_us01_10_reactivate(question):
    driver, _, code, _ = question
    change_status(driver, code, "Nonaktif")
    change_status(driver, code, "Aktif")
    driver.refresh()
    wait_list(driver)
    assert question_row(driver, code).find_element(By.CSS_SELECTOR, "[data-status]").text == "Aktif"


def test_us01_11_search(question):
    driver, url, code, statement = question
    search(driver, code)
    assert question_row(driver, code).is_displayed()
    open_list(driver, url)
    search(driver, statement)
    assert question_row(driver, code).is_displayed()
    search(driver, new_code())
    assert visible(driver, "[data-empty-title]").text == "Soal tidak ditemukan"


def test_us01_12_filter(question):
    driver, url, code, _ = question
    change_status(driver, code, "Nonaktif")
    open_list(driver, url)
    search(driver, "", "K01", "inactive")
    assert question_row(driver, code).is_displayed()
    rows = driver.find_elements(By.CSS_SELECTOR, "[data-rows] tr")
    assert all(row.find_element(By.CSS_SELECTOR, "[data-status]").text == "Nonaktif" for row in rows)
    assert all(row.find_element(By.CSS_SELECTOR, "[data-category]").text == "Teknologi & Pengembangan Sistem" for row in rows)
    open_list(driver, url)
    search(driver, code, "K02", "inactive")
    assert visible(driver, "[data-empty-title]").text == "Soal tidak ditemukan"
    open_list(driver, url)
    search(driver, code, "K01", "active")
    assert visible(driver, "[data-empty-title]").text == "Soal tidak ditemukan"


