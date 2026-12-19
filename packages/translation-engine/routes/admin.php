<?php

use Illuminate\Support\Facades\Route;
use Itqan\TranslationEngine\Http\Controllers\LanguageController;
use Itqan\TranslationEngine\Http\Controllers\TranslationController;
use Itqan\TranslationEngine\Http\Controllers\TranslationGlossaryController;
use Itqan\TranslationEngine\Http\Controllers\TranslatorApiController;

/*
| The engine's admin screens. Loaded by the service provider under the prefix
| and middleware in config('translation.admin'); every name starts with
| "translation-engine.".
*/

Route::get('/', [TranslationController::class, 'index'])->name('index');
Route::put('/languages/{language}', [TranslationController::class, 'updateLanguage'])->name('languages.update');
Route::get('/all', [TranslationController::class, 'list'])->name('list');
Route::get('/progress', [TranslationController::class, 'progress'])->middleware('throttle:90,1')->name('progress');
Route::get('/review', [TranslationController::class, 'review'])->name('review');
Route::get('/memory', [TranslationController::class, 'memory'])->name('memory');
Route::patch('/memory/{memory}', [TranslationController::class, 'toggleMemory'])->name('memory.toggle');
Route::get('/glossary', [TranslationGlossaryController::class, 'index'])->name('glossary');
Route::post('/glossary', [TranslationGlossaryController::class, 'store'])->name('glossary.store');
Route::delete('/glossary/{term}', [TranslationGlossaryController::class, 'destroy'])->name('glossary.destroy');
Route::post('/glossary/{term}/again', [TranslationGlossaryController::class, 'retranslate'])->middleware('throttle:10,1')->name('glossary.retranslate');
Route::get('/fields/{source}', [TranslationController::class, 'show'])->name('show');
Route::put('/fields/{source}/{locale}', [TranslationController::class, 'update'])->name('update');
Route::post('/fields/{source}/{locale}/fresh', [TranslationController::class, 'regenerate'])->name('regenerate');
Route::post('/suggestions/{suggestion}', [TranslationController::class, 'decide'])->name('decide');
Route::post('/revisions/{revision}/restore', [TranslationController::class, 'restore'])->name('restore');
Route::post('/work/{translationRequest}/retry', [TranslationController::class, 'retry'])->name('retry');
Route::post('/work/retry-failed', [TranslatorApiController::class, 'retryFailed'])->name('retry-failed');
Route::get('/translator', [TranslatorApiController::class, 'show'])->name('translator');
Route::put('/translator', [TranslatorApiController::class, 'update'])->name('translator.update');
Route::put('/translator/connection', [TranslatorApiController::class, 'connection'])->middleware('throttle:20,1')->name('translator.connection');
Route::post('/translator/switch', [TranslatorApiController::class, 'toggle'])->name('translator.toggle');
Route::post('/translator/resume', [TranslatorApiController::class, 'resume'])->name('translator.resume');
Route::post('/translator/test', [TranslatorApiController::class, 'test'])->middleware('throttle:6,1')->name('translator.test');

// Languages: add from the catalogue or by hand, change, and the cost estimate before translating.
Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
Route::post('/languages', [LanguageController::class, 'store'])->name('languages.store');
Route::get('/languages/{language}/settings', [LanguageController::class, 'edit'])->name('languages.edit');
Route::put('/languages/{language}/settings', [LanguageController::class, 'update'])->name('languages.settings');
Route::post('/languages/{language}/translate-all', [LanguageController::class, 'translateAll'])->middleware('throttle:6,1')->name('languages.translate-all');
