<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\BuilderController;
use App\Http\Controllers\CollaboratorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GradingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicSurveyController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\SurveyCierreController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\SurveyQuizSettingsController;
use App\Http\Controllers\SurveyScheduleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::view('/', 'welcome')->name('welcome');

// Google OAuth
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Encuestas publicas por token de comparticion
Route::get('/s/{token}', [PublicSurveyController::class, 'show'])
    ->middleware('throttle:survey-view')
    ->name('surveys.public.show');

Route::post('/s/{token}/submit', [PublicSurveyController::class, 'submit'])
    ->middleware('throttle:survey-submit')
    ->name('surveys.public.submit');

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Surveys
    Route::get('/surveys', [SurveyController::class, 'index'])->name('surveys.index');
    Route::get('/surveys/create', [SurveyController::class, 'create'])->name('surveys.create');
    Route::post('/surveys', [SurveyController::class, 'store'])->name('surveys.store');
    Route::post('/surveys/from-template', [SurveyController::class, 'createFromTemplate'])->name('surveys.createFromTemplate');
    Route::post('/surveys/{survey}/publish', [SurveyController::class, 'publish'])->name('surveys.publish');
    Route::put('/surveys/{survey}/ventana', [SurveyScheduleController::class, 'update'])->name('surveys.schedule');
    Route::put('/surveys/{survey}/examen', [SurveyQuizSettingsController::class, 'update'])->name('surveys.quizSettings');
    Route::put('/surveys/{survey}/cierre', [SurveyCierreController::class, 'update'])->name('surveys.cierre');
    Route::post('/surveys/{survey}/duplicate', [SurveyController::class, 'duplicate'])->name('surveys.duplicate');
    Route::delete('/surveys/{survey}', [SurveyController::class, 'destroy'])->name('surveys.destroy');

    // Builder (editor visual).
    // 'templates' va antes de '{survey}': si no, el binding intenta resolver
    // una encuesta con id "templates" y responde 404.
    Route::get('/builder/templates', [BuilderController::class, 'templates'])->name('builder.templates');
    Route::get('/builder/{survey}', [BuilderController::class, 'edit'])->name('builder.edit');
    Route::post('/builder/{survey}/autosave', [BuilderController::class, 'autosave'])->name('builder.autosave');
    // Los endpoints por bloque se quitaron: builder_state es la fuente de
    // verdad y las tablas normalizadas se regeneran al publicar.

    // Plantillas
    Route::view('/templates', 'templates.index')->name('templates.index');

    // Resultados
    Route::get('/results', [ResultsController::class, 'index'])->name('results.index');
    Route::get('/results/{survey}', [ResultsController::class, 'show'])->name('results.show');
    Route::get('/results/{survey}/export', [ResultsController::class, 'export'])->name('results.export');
    Route::get('/results/{survey}/archivo/{answer}', [ResultsController::class, 'downloadFile'])->name('results.file');

    // Correccion a mano: el texto libre no se puede comparar letra a letra.
    // La pantalla dedicada pagina las respuestas; resultados solo muestra las
    // primeras 200 de cada pregunta, asi que sin ella la 201 no se podia
    // corregir desde ningun lado.
    Route::get('/results/{survey}/corregir', [GradingController::class, 'corregir'])->name('results.corregir');
    Route::put('/results/{survey}/corregir', [GradingController::class, 'batch'])->name('results.corregir.guardar');
    Route::put('/results/{survey}/nota/{answer}', [GradingController::class, 'update'])->name('results.grade');

    // Colaboradores: solo lectura de resultados, administrados por el dueno
    Route::post('/results/{survey}/colaboradores', [CollaboratorController::class, 'store'])->name('collaborators.store');
    Route::delete('/results/{survey}/colaboradores/{user}', [CollaboratorController::class, 'destroy'])->name('collaborators.destroy');
});

/*
|--------------------------------------------------------------------------
| Auth Routes (Breeze)
|--------------------------------------------------------------------------
*/

require __DIR__.'/auth.php';
