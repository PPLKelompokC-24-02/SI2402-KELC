<?php

use App\Http\Controllers\ActionPlanTemplateController;
use App\Http\Controllers\Admin\ActionPlanTemplateController as AdminActionPlanTemplateController;
use App\Http\Controllers\Admin\AssessmentQuestionController;
use App\Http\Controllers\Admin\AssessmentResultController;
use App\Http\Controllers\Admin\MasterDataController;
use App\Http\Controllers\Admin\ProfessionController as AdminProfessionController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfessionController;
use App\Http\Controllers\Web\CareerAssessmentController;
use App\Http\Controllers\Web\FavoriteProfessionController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('role:mahasiswa')->group(function () {
        Route::get('student/assessment/result', [CareerAssessmentController::class, 'result'])->name('api.student.assessment.result');
        Route::get('professions', [ProfessionController::class, 'index']);
        Route::get('professions/{profession}', [ProfessionController::class, 'show'])->whereNumber('profession');
        Route::get('action-templates', [ActionPlanTemplateController::class, 'index']);
        Route::get('action-templates/{action_template}', [ActionPlanTemplateController::class, 'show'])->whereNumber('action_template');
        Route::post('professions/{profession}/favorite', [FavoriteProfessionController::class, 'store'])->whereNumber('profession');
        Route::delete('professions/{profession}/favorite', [FavoriteProfessionController::class, 'destroy'])->whereNumber('profession');
        Route::post('professions/{profession}/favorite/toggle', [FavoriteProfessionController::class, 'toggle'])->whereNumber('profession');
        Route::delete('saved-professions/{savedProfession}', [FavoriteProfessionController::class, 'destroyPivot'])->whereNumber('savedProfession');
    });

    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::prefix('assessment')->name('api.admin.assessment.')->middleware(EnsureFrontendRequestsAreStateful::class)->group(function () {
            Route::apiResource('questions', AssessmentQuestionController::class)->whereNumber('question');
            Route::get('categories', [AssessmentQuestionController::class, 'categories'])->name('categories');
            Route::get('results', [AssessmentResultController::class, 'index'])->name('results.index');
            Route::get('results/{result}', [AssessmentResultController::class, 'show'])->whereNumber('result')->name('results.show');
        });

        Route::apiResource('professions', AdminProfessionController::class)->whereNumber('profession');
        Route::apiResource('action-templates', AdminActionPlanTemplateController::class)->parameters(['action-templates' => 'action_template'])->whereNumber('action_template');
        Route::get('career-categories', [MasterDataController::class, 'categories']);
        Route::get('competencies', [MasterDataController::class, 'competencies']);
        Route::get('roles', [MasterDataController::class, 'roles']);
        Route::get('users', [UserRoleController::class, 'index']);
        Route::put('users/{user}/role', [UserRoleController::class, 'update'])->whereNumber('user');
    });

    // A protected identity endpoint reserves the assessor area; no assessment features.
    Route::get('assessor/me', [AuthController::class, 'me'])->middleware('role:assessor');
});
