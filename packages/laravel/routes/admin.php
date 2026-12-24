<?php

use AlignEx\Laravel\Http\Controllers\AssessmentAdminController;
use Illuminate\Support\Facades\Route;

$adminConfig = config('alignex.admin', []);

if (($adminConfig['enabled'] ?? true) === true) {
    $prefix = trim((string) ($adminConfig['prefix'] ?? 'alignex'), '/');
    $middleware = $adminConfig['middleware'] ?? ['web', 'auth'];
    $middleware = is_array($middleware) ? $middleware : [$middleware];

    Route::middleware($middleware)
        ->prefix($prefix)
        ->name('alignex.admin.')
        ->group(function (): void {
            Route::get('/', [AssessmentAdminController::class, 'index'])->name('dashboard');
            Route::post('/subjects', [AssessmentAdminController::class, 'storeSubject'])->name('subjects.store');
            Route::put('/subjects/{subjectId}', [AssessmentAdminController::class, 'updateSubject'])->name('subjects.update');
            Route::post('/question-banks', [AssessmentAdminController::class, 'storeQuestionBank'])->name('banks.store');
            Route::put('/question-banks/{bankId}', [AssessmentAdminController::class, 'updateQuestionBank'])->name('banks.update');
            Route::post('/candidates', [AssessmentAdminController::class, 'storeCandidate'])->name('candidates.store');
            Route::put('/candidates/{candidateId}', [AssessmentAdminController::class, 'updateCandidate'])->name('candidates.update');
            Route::post('/questions', [AssessmentAdminController::class, 'storeQuestion'])->name('questions.store');
            Route::put('/questions/{questionId}', [AssessmentAdminController::class, 'updateQuestion'])->name('questions.update');
            Route::post('/exams', [AssessmentAdminController::class, 'storeExam'])->name('exams.store');
            Route::put('/exams/{examId}', [AssessmentAdminController::class, 'updateExam'])->name('exams.update');
            Route::post('/exams/{examId}/publish', [AssessmentAdminController::class, 'publish'])->name('exams.publish');
            Route::post('/publications/{publicationId}/retry', [AssessmentAdminController::class, 'retryPublication'])->name('publications.retry');
            Route::post('/publications/{publicationId}/refresh', [AssessmentAdminController::class, 'refreshPublication'])->name('publications.refresh');
            Route::post('/exams/{examId}/candidates/{candidateId}/launch', [AssessmentAdminController::class, 'launchCandidate'])->name('candidates.launch');
        });
}
