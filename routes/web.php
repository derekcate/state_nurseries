<?php

use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DirectoryController::class, 'home'])->name('home');
Route::get('/states/{state}', [DirectoryController::class, 'state'])->name('states.show');
Route::get('/nurseries/{nursery}', [DirectoryController::class, 'nursery'])->name('nurseries.show');
Route::get('/search', [PlantController::class, 'search'])->name('search');
Route::get('/plants', [PlantController::class, 'index'])->name('plants.index');
Route::get('/plants/{species}', [PlantController::class, 'show'])->name('plants.show');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::view('/privacy', 'privacy')->name('privacy');

// Data review pages. Visitors don't log in, so these exist only on the
// laptop, where the data files are edited; production returns 404.
if (app()->environment('local', 'testing')) {
    Route::get('/review/unmatched', [ReviewController::class, 'unmatched'])->name('review.unmatched');
}
