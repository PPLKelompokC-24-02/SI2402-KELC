<?php

use App\Http\Controllers\Web\AcademicRecordController;
use App\Http\Controllers\Web\Admin\ActionPlanTemplateController as AdminActionPlanTemplateController;
use App\Http\Controllers\Web\Admin\AssessmentQuestionController;
use App\Http\Controllers\Web\Admin\AssessmentResultController as AdminAssessmentResultController;
use App\Http\Controllers\Web\Admin\CareerEventController as AdminCareerEventController;
use App\Http\Controllers\Web\Admin\CareerPathController;
use App\Http\Controllers\Web\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Web\Admin\ProfessionController;
use App\Http\Controllers\Web\Assessor\PublicationController as AssessorPublicationController;
use App\Http\Controllers\Web\Assessor\SubmissionController as AssessorSubmissionController;
use App\Http\Controllers\Web\AuthenticationController;
use App\Http\Controllers\Web\CareerActionPlanController;
use App\Http\Controllers\Web\CareerAssessmentController;
use App\Http\Controllers\Web\CareerEventController;
use App\Http\Controllers\Web\CareerExplorationController;
use App\Http\Controllers\Web\CareerProgressController;
use App\Http\Controllers\Web\CvBuilderController;
use App\Http\Controllers\Web\FavoriteProfessionController;
use App\Http\Controllers\Web\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthenticationController::class, 'loginPage'])->name('landing');
Route::get('/login', [AuthenticationController::class, 'loginPage'])->name('login');
Route::get('/register', [AuthenticationController::class, 'registerPage'])->name('register');

Route::middleware('guest:web')->group(function () {
    Route::post('/login', [AuthenticationController::class, 'login'])->middleware('throttle:login')->name('login.store');
    Route::post('/register', [AuthenticationController::class, 'register'])->middleware('throttle:register')->name('register.store');
});

Route::post('/logout', [AuthenticationController::class, 'logout'])->middleware('auth:web')->name('logout');

Route::get('/home', HomeController::class)->middleware(['auth:web', 'role:mahasiswa,admin,assessor'])->name('home');

Route::middleware(['auth:web', 'role:mahasiswa'])->group(function () {
    Route::prefix('assessment')->name('assessment.')->group(function () {
        Route::get('/', [CareerAssessmentController::class, 'index'])->name('index');
        Route::post('start', [CareerAssessmentController::class, 'start'])->name('start');
        Route::get('fill', [CareerAssessmentController::class, 'fill'])->name('fill');
        Route::get('drafts/{draft}', [CareerAssessmentController::class, 'showDraft'])->whereNumber('draft')->name('drafts.show');
        Route::put('drafts/{draft}/answers', [CareerAssessmentController::class, 'upsertAnswer'])->whereNumber('draft')->name('drafts.answers.upsert');
        Route::post('drafts/{draft}/save', [CareerAssessmentController::class, 'saveDraft'])->whereNumber('draft')->name('drafts.save');
        Route::post('submit', [CareerAssessmentController::class, 'submit'])->name('submit');
        Route::get('result', [CareerAssessmentController::class, 'result'])->name('result');
        Route::get('drafts/{draft}/result', [CareerAssessmentController::class, 'result'])->whereNumber('draft')->name('drafts.result');
    });

    Route::prefix('academic-profile')->name('academic.')->group(function () {
        Route::get('/', [AcademicRecordController::class, 'index'])->name('index');
        Route::post('/', [AcademicRecordController::class, 'store'])->name('store');
        Route::get('{academicRecord}/edit', [AcademicRecordController::class, 'edit'])->whereNumber('academicRecord')->name('edit');
        Route::put('{academicRecord}', [AcademicRecordController::class, 'update'])->whereNumber('academicRecord')->name('update');
        Route::delete('{academicRecord}', [AcademicRecordController::class, 'destroy'])->whereNumber('academicRecord')->name('destroy');
    });

    Route::name('careers.')->group(function () {
        Route::get('career-exploration', [CareerExplorationController::class, 'index'])->name('index');
        Route::get('professions', [CareerExplorationController::class, 'professions'])->name('professions.index');
        Route::get('professions/{profession}', [CareerExplorationController::class, 'show'])->whereNumber('profession')->name('show');
        Route::get('professions/{profession}/illustration', [CareerExplorationController::class, 'illustration'])->whereNumber('profession')->name('illustration');
        Route::get('professions/{profession}/tools/{key}/logo', [CareerExplorationController::class, 'toolLogo'])->whereNumber('profession')->whereUuid('key')->name('tool-logo');

        Route::post('professions/{profession}/favorite', [FavoriteProfessionController::class, 'store'])->whereNumber('profession')->name('favorite.store');
        Route::delete('professions/{profession}/favorite', [FavoriteProfessionController::class, 'destroy'])->whereNumber('profession')->name('favorite.destroy');
        Route::post('professions/{profession}/favorite/toggle', [FavoriteProfessionController::class, 'toggle'])->whereNumber('profession')->name('favorite.toggle');
        Route::delete('saved-professions/{savedProfession}', [FavoriteProfessionController::class, 'destroyPivot'])->whereNumber('savedProfession')->name('saved-professions.destroy');
    });

    Route::prefix('career-action-plan')->name('action-plan.')->group(function () {
        Route::get('/', [CareerActionPlanController::class, 'index'])->name('index');
        Route::post('/', [CareerActionPlanController::class, 'store'])->name('store');
        Route::post('from-template/{action_template}', [CareerActionPlanController::class, 'storeFromTemplate'])->name('from-template')->whereNumber('action_template');
        Route::get('{action_plan}/edit', [CareerActionPlanController::class, 'edit'])->name('edit')->whereNumber('action_plan');
        Route::put('{action_plan}', [CareerActionPlanController::class, 'update'])->name('update')->whereNumber('action_plan');
        Route::patch('{action_plan}/status', [CareerActionPlanController::class, 'updateStatus'])->name('status.update')->whereNumber('action_plan');
        Route::delete('{action_plan}', [CareerActionPlanController::class, 'destroy'])->name('destroy')->whereNumber('action_plan');
    });

    Route::prefix('cv-builder')->name('cv.')->group(function () {
        Route::get('/', [CvBuilderController::class, 'index'])->name('index');
        Route::get('edit', [CvBuilderController::class, 'edit'])->name('edit');
        Route::put('/', [CvBuilderController::class, 'update'])->name('update');
        Route::get('preview', [CvBuilderController::class, 'preview'])->name('preview');
        Route::get('download', [CvBuilderController::class, 'download'])->name('download');
    });

    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [CareerEventController::class, 'index'])->name('index');
        Route::get('{event}/poster', [CareerEventController::class, 'poster'])->whereNumber('event')->name('poster');
        Route::get('{event}', [CareerEventController::class, 'show'])->whereNumber('event')->name('show');
    });

    Route::prefix('progress-tracking')->name('progress.')->group(function () {
        Route::get('/', [CareerProgressController::class, 'index'])->name('index');
        Route::post('items/{item}/toggle', [CareerProgressController::class, 'toggle'])->whereNumber('item')->name('toggle');
    });
});

Route::prefix('admin')->name('admin.')->middleware(['auth:web', 'role:admin'])->group(function () {
    Route::prefix('assessment')->group(function () {
        Route::resource('questions', AssessmentQuestionController::class)->only(['index', 'create', 'show', 'edit'])->whereNumber('question');

        Route::prefix('results')->name('assessments.')->group(function () {
            Route::get('/', [AdminAssessmentResultController::class, 'index'])->name('index');
            Route::get('{result}', [AdminAssessmentResultController::class, 'show'])->whereNumber('result')->name('show');
        });
    });

    Route::get('professions/{profession}/illustration', [ProfessionController::class, 'illustration'])->whereNumber('profession')->name('professions.illustration');
    Route::get('professions/{profession}/tools/{key}/logo', [ProfessionController::class, 'toolLogo'])->whereNumber('profession')->whereUuid('key')->name('professions.tool-logo');
    Route::resource('professions', ProfessionController::class)->whereNumber('profession');
    Route::post('action-templates/{action_template}/toggle-status', [AdminActionPlanTemplateController::class, 'toggleStatus'])->name('action-templates.toggle-status')->whereNumber('action_template');
    Route::resource('action-templates', AdminActionPlanTemplateController::class)->parameters(['action-templates' => 'action_template'])->whereNumber('action_template');

    Route::get('events/{event}/poster', [AdminCareerEventController::class, 'poster'])->whereNumber('event')->name('events.poster');
    Route::resource('events', AdminCareerEventController::class)->whereNumber('event');

    Route::post('courses/{course}/toggle-status', [AdminCourseController::class, 'toggleStatus'])->name('courses.toggle-status')->whereNumber('course');
    Route::resource('courses', AdminCourseController::class)->whereNumber('course');

    Route::get('professions/{profession}/career-paths', [CareerPathController::class, 'stages'])->whereNumber('profession')->name('professions.career-paths.index');
    Route::post('professions/{profession}/career-paths', [CareerPathController::class, 'store'])->whereNumber('profession')->name('professions.career-paths.store');
    Route::put('professions/{profession}/career-paths/reorder', [CareerPathController::class, 'reorder'])->whereNumber('profession')->name('professions.career-paths.reorder');
    Route::get('professions/{profession}/career-paths/{stage}', [CareerPathController::class, 'show'])->whereNumber('profession')->whereNumber('stage')->name('professions.career-paths.show');
    Route::put('professions/{profession}/career-paths/{stage}', [CareerPathController::class, 'update'])->whereNumber('profession')->whereNumber('stage')->name('professions.career-paths.update');
    Route::delete('professions/{profession}/career-paths/{stage}', [CareerPathController::class, 'destroy'])->whereNumber('profession')->whereNumber('stage')->name('professions.career-paths.destroy');
});

Route::prefix('assessor')->name('assessor.')->middleware(['auth:web', 'role:assessor'])->group(function () {
    Route::get('submissions', [AssessorSubmissionController::class, 'index'])->name('submissions.index');
    Route::get('reviews', [AssessorSubmissionController::class, 'reviews'])->name('reviews.index');
    Route::get('evaluations', [AssessorSubmissionController::class, 'evaluations'])->name('evaluations.index');
    Route::get('submissions/{draft}', [AssessorSubmissionController::class, 'show'])->whereNumber('draft')->name('submissions.show');
    Route::put('submissions/{draft}/evaluation', [AssessorSubmissionController::class, 'saveEvaluation'])->whereNumber('draft')->name('submissions.evaluation.update');
    Route::post('submissions/{draft}/request-revision', [AssessorSubmissionController::class, 'requestRevision'])->whereNumber('draft')->name('submissions.revision.store');
    Route::get('publications', [AssessorPublicationController::class, 'index'])->name('publications.index');
    Route::get('publications/{draft}', [AssessorPublicationController::class, 'show'])->whereNumber('draft')->name('publications.show');
    Route::post('publications/{draft}/publish', [AssessorPublicationController::class, 'publish'])->whereNumber('draft')->name('publications.publish');
});
