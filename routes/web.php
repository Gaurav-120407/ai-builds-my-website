<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');

Route::prefix('projects/{project}')->name('projects.')->group(function () {
    Route::get('/clarify', [ProjectController::class, 'clarify'])->name('clarify');
    Route::post('/select-candidate', [ProjectController::class, 'selectCandidate'])->name('select_candidate');
    Route::post('/supplement', [ProjectController::class, 'supplementBlocked'])->name('supplement');
    Route::post('/clarify', [ProjectController::class, 'confirmClarify'])->name('clarify.confirm');

    Route::get('/editor', [ProjectController::class, 'editor'])->name('editor');
    Route::put('/sections/{section}', [ProjectController::class, 'updateSection'])->name('sections.update');
    Route::post('/sections/{section}/regenerate', [ProjectController::class, 'regenerateSection'])->name('sections.regenerate');
    Route::post('/sections/{section}/move', [ProjectController::class, 'moveSection'])->name('sections.move');
    Route::post('/photos', [ProjectController::class, 'uploadPhotos'])->name('photos.upload');
    Route::delete('/photos/{asset}', [ProjectController::class, 'deletePhoto'])->name('photos.delete');
    Route::put('/theme', [ProjectController::class, 'updateTheme'])->name('theme.update');
    Route::put('/slug', [ProjectController::class, 'updateSlug'])->name('slug.update');

    Route::post('/publish', [ProjectController::class, 'publish'])->name('publish');
    Route::post('/unpublish', [ProjectController::class, 'unpublish'])->name('unpublish');
    Route::get('/preview', [PublicSiteController::class, 'preview'])->name('preview');
    Route::delete('/', [ProjectController::class, 'destroy'])->name('destroy');
});

Route::get('/assets/{asset}', [AssetController::class, 'show'])->name('assets.show');
Route::get('/site/{slug}', [PublicSiteController::class, 'show'])->name('sites.show');
