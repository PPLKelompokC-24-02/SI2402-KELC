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
RESULT = "/assessment/result"
EVALUATION = "Mahasiswa menunjukkan minat kuat dalam analisis data."
FEEDBACK = "Latih keterampilan SQL dan visualisasi data."
RECOMMENDATION = "Eksplorasi profesi Data Analyst melalui proyek portofolio."
STUDENT_EMAIL = "mahasiswa@careercompass.test"
OTHER_EMAIL = "mahasiswa.us09@careercompass.test"
OTHER_EVALUATION = "Mahasiswa menunjukkan minat kuat dalam pengembangan perangkat lunak."
OTHER_FEEDBACK = "Latih pengujian perangkat lunak dan pemrograman."
OTHER_RECOMMENDATION = "Eksplorasi profesi Software Engineer melalui proyek aplikasi."


@pytest.fixture
def application(tmp_path):
    """Each scenario gets a fresh seeded SQLite database and its own Laravel server."""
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
        cwd=ROOT, env=env, check=True,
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
            [php, "-S", f"127.0.0.1:{port}",
             str(ROOT / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php")],
            cwd=ROOT / "public", env=env, stdout=log, stderr=subprocess.STDOUT,
        )
        try:
            WebDriverWait(server, 30, poll_frequency=0.25).until(
                server_ready, f"Laravel belum siap. Lihat {tmp_path / 'server.log'}"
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
def browser(application):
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
        driver.quit()


def prepare_assessment(application, completed, published=True, secondary=False):
    """Arrange test data through Eloquent and the existing submission/publication services."""
    _, _, env, directory = application
    script = directory / "prepare-assessment.php"
    script.write_text(
        r"""<?php
use App\Models\AssessmentQuestion;
use App\Models\Profession;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use App\Services\PublishAssessmentResult;
use App\Services\SubmitAssessmentSubmission;
use Illuminate\Contracts\Console\Kernel;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$student = User::where('email', 'mahasiswa@careercompass.test')->firstOrFail();
$secondary = $argv[6] === 'secondary';
if ($secondary) {
    $other = new User([
        'name' => 'Mahasiswa US09 Kedua',
        'email' => $argv[7],
        'password' => config('career_compass.demo_password'),
    ]);
    $other->role()->associate($student->role);
    $other->save();
    $student = $other;
}
$draft = $student->assessmentDrafts()->create();
$questions = AssessmentQuestion::with('options')->where('is_active', true)->orderBy('id')->get();
if ($questions->count() < 2) {
    throw new RuntimeException('Bank soal assessment belum lengkap.');
}

$completed = $argv[1] === 'completed';
foreach ($completed ? $questions : $questions->take(1) as $question) {
    $draft->answers()->create([
        'assessment_question_id' => $question->id,
        'assessment_option_id' => ($secondary ? $question->options->last() : $question->options->firstOrFail())->id,
    ]);
}

if ($completed) {
    StudentAcademicRecord::create([
        'user_id' => $student->id,
        'semester' => 3,
        'academic_term' => '2025/2026 Ganjil',
        'course_code' => $secondary ? 'SI302' : 'SI301',
        'course_name' => $secondary ? 'Rekayasa Perangkat Lunak' : 'Analisis Sistem Informasi',
        'sks' => 3,
        'grade' => 'A',
    ]);

    $submission = $app->make(SubmitAssessmentSubmission::class)->submit($student);
    $assessor = $submission->assessor;
    $profession = Profession::where('name', $secondary ? 'Software Engineer' : 'Data Analyst')->firstOrFail();
    $submission->evaluations()->create([
        'submission_version' => $submission->version,
        'assessor_id' => $assessor->id,
        'score' => $secondary ? 92 : 85.5,
        'evaluation_notes' => $argv[2],
        'feedback' => $argv[3],
        'career_recommendation' => $argv[4],
        'recommended_career_category_id' => $profession->career_category_id,
        'recommended_profession_id' => $profession->id,
        'evaluated_at' => now(),
    ]);
    if ($argv[5] === 'published') {
        $app->make(PublishAssessmentResult::class)->publish($submission, $assessor);
    }
}
echo $draft->id;
""",
        encoding="utf-8",
    )
    evaluation, feedback, recommendation = (
        (OTHER_EVALUATION, OTHER_FEEDBACK, OTHER_RECOMMENDATION)
        if secondary else (EVALUATION, FEEDBACK, RECOMMENDATION)
    )
    result = subprocess.run(
        [os.getenv("PHP_BINARY", "php"), str(script),
         "completed" if completed else "incomplete", evaluation, feedback, recommendation,
         "published" if published else "unpublished",
         "secondary" if secondary else "primary", OTHER_EMAIL],
        cwd=ROOT, env=env, capture_output=True, text=True,
    )
    assert result.returncode == 0, result.stdout + result.stderr
    return int(result.stdout.strip())


@pytest.fixture
def published_assessment(application):
    prepare_assessment(application, completed=True)


@pytest.fixture
def incomplete_assessment(application):
    prepare_assessment(application, completed=False, published=False)


@pytest.fixture
def unpublished_assessment(application):
    return prepare_assessment(application, completed=True, published=False)


@pytest.fixture
def two_published_assessments(application):
    first = prepare_assessment(application, completed=True)
    second = prepare_assessment(application, completed=True, secondary=True)
    assert first != second
    return first, second


def visible(driver, selector):
    return WebDriverWait(driver, 20).until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, selector))
    )


def open_result(driver, application, email=STUDENT_EMAIL):
    url, password, _, _ = application
    driver.get(url + "/login")
    visible(driver, "#email").send_keys(email)
    visible(driver, "#password").send_keys(password)
    WebDriverWait(driver, 20).until(
        EC.element_to_be_clickable((By.CSS_SELECTOR, "[data-auth-form] [type=submit]"))
    ).click()
    WebDriverWait(driver, 20).until(EC.url_to_be(url + "/home"))
    WebDriverWait(driver, 20).until(
        EC.element_to_be_clickable((By.CSS_SELECTOR, '#app-sidebar a[href$="/assessment/result"]'))
    ).click()
    WebDriverWait(driver, 20).until(EC.url_to_be(url + RESULT))
    assert visible(driver, ".sa-result-page h1").text == "Hasil Career Assessment & Academic Analysis"


def test_us09_01_view_completed_assessment(application, published_assessment, browser):
    """Valid equivalence partition: all answers submitted and result published."""
    open_result(browser, application)
    assert visible(browser, ".sa-status-pill").text == "Telah Dipublikasikan"
    assert visible(browser, ".sa-header-meta .sa-meta-pill").text.startswith("Tanggal pengajuan")

    evaluation = visible(browser, '[aria-labelledby="result-evaluation-heading"]')
    assert evaluation.find_element(By.CSS_SELECTOR, ".pub-score-pill").text == "85.5"
    assert evaluation.find_element(By.CSS_SELECTOR, ".pub-eval-content").text == EVALUATION
    assert visible(browser, '[aria-labelledby="result-feedback-heading"] .pub-eval-content').text == FEEDBACK

    recommendation = visible(browser, '[aria-labelledby="result-recommendation-heading"]')
    assert "Data & Analytics" in recommendation.text
    assert "Data Analyst" in recommendation.text
    assert recommendation.find_element(By.CSS_SELECTOR, ".pub-eval-content").text == RECOMMENDATION

    academic = visible(browser, '[aria-labelledby="result-academic-heading"]')
    assert "Semester 3" in academic.text
    assert "SI301" in academic.text
    assert "Analisis Sistem Informasi" in academic.text
    assert "3 SKS" in academic.text and "Nilai A" in academic.text

    publication = visible(browser, '[aria-labelledby="result-publication-heading"]')
    details = {
        row.find_element(By.TAG_NAME, "dt").text: row.find_element(By.TAG_NAME, "dd").text
        for row in publication.find_elements(By.CSS_SELECTOR, ".sa-result-details > div")
    }
    assert details["Versi Pengajuan"] == "1"
    assert details["Tanggal Publikasi"].endswith("WIB")
    assert details["Assessor Pemublikasi"] == "Assessor Career Compass"
    assert details["Jawaban Ditinjau"] == "50 Pertanyaan"


def test_us09_02_view_incomplete_assessment(application, incomplete_assessment, browser):
    """Invalid equivalence partition: partial draft with answers still missing."""
    open_result(browser, application)
    assert visible(browser, ".sa-status-pill").text == "Belum Mengajukan"
    assert visible(browser, "#result-empty-heading").text == "Belum ada pengajuan"
    empty = visible(browser, '[aria-labelledby="result-empty-heading"]')
    assert "Anda belum mengajukan Career Assessment." in empty.text
    assert "Lengkapi assessment dan data akademik" in empty.text
    assert empty.find_element(By.LINK_TEXT, "Buka Assessment").get_attribute("href").endswith("/assessment")
    for heading in ("evaluation", "feedback", "recommendation", "academic", "publication"):
        assert not browser.find_elements(By.ID, f"result-{heading}-heading"), f"Bagian {heading} seharusnya tidak tampil"


def test_us09_03_view_unpublished_assessment(application, unpublished_assessment, browser):
    """Completed submission with an evaluation still awaiting publication."""
    open_result(browser, application)
    assert visible(browser, ".sa-status-pill").text == "Sedang Ditinjau"
    assert visible(browser, ".sa-header-meta .sa-meta-pill").text.startswith("Tanggal pengajuan")
    assert visible(browser, "#result-review-heading").text == "Peninjauan Pengajuan"
    review = visible(browser, '[aria-labelledby="result-review-heading"]')
    assert "Hasil akan tersedia setelah dipublikasikan." in review.text
    refresh = review.find_element(By.CSS_SELECTOR, "[data-result-refresh] button")
    assert refresh.is_displayed() and refresh.text == "Perbarui Status"
    for heading in ("evaluation", "feedback", "recommendation", "academic", "publication"):
        assert not browser.find_elements(By.ID, f"result-{heading}-heading"), f"Bagian {heading} seharusnya tidak tampil"
    page = visible(browser, ".sa-result-page").text
    for private_content in (EVALUATION, FEEDBACK, RECOMMENDATION):
        assert private_content not in page

    url = application[0]
    browser.get(f"{url}/assessment/drafts/{unpublished_assessment}/result")
    assert "403" in visible(browser, "body").text
    assert not browser.find_elements(By.ID, "result-evaluation-heading")


def test_us09_04_student_assessment_result_isolation(application, two_published_assessments, browser):
    """Both students can see their own publication but cannot view each other's."""
    first_id, second_id = two_published_assessments
    url = application[0]
    cases = (
        (STUDENT_EMAIL, "85.5", EVALUATION, FEEDBACK, RECOMMENDATION,
         "Data Analyst", "Analisis Sistem Informasi", second_id,
         (OTHER_EVALUATION, OTHER_FEEDBACK, OTHER_RECOMMENDATION, "Software Engineer", "Rekayasa Perangkat Lunak")),
        (OTHER_EMAIL, "92", OTHER_EVALUATION, OTHER_FEEDBACK, OTHER_RECOMMENDATION,
         "Software Engineer", "Rekayasa Perangkat Lunak", first_id,
         (EVALUATION, FEEDBACK, RECOMMENDATION, "Data Analyst", "Analisis Sistem Informasi")),
    )

    for email, score, notes, feedback, recommendation, profession, course, other_id, other_content in cases:
        browser.delete_all_cookies()
        open_result(browser, application, email)
        assert visible(browser, ".sa-status-pill").text == "Telah Dipublikasikan", email
        assert visible(browser, ".pub-score-pill").text == score, email
        assert visible(browser, '[aria-labelledby="result-evaluation-heading"] .pub-eval-content').text == notes, email
        assert visible(browser, '[aria-labelledby="result-feedback-heading"] .pub-eval-content').text == feedback, email
        recommendation_card = visible(browser, '[aria-labelledby="result-recommendation-heading"]')
        assert profession in recommendation_card.text, email
        assert recommendation_card.find_element(By.CSS_SELECTOR, ".pub-eval-content").text == recommendation, email
        assert course in visible(browser, '[aria-labelledby="result-academic-heading"]').text, email
        page = visible(browser, ".sa-result-page").text
        for private_content in other_content:
            assert private_content not in page, f"{email} melihat data mahasiswa lain"

        browser.get(f"{url}/assessment/drafts/{other_id}/result")
        assert "403" in visible(browser, "body").text, email
        assert not browser.find_elements(By.ID, "result-evaluation-heading"), email
