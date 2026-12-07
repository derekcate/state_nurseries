<?php

use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\PlantController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DirectoryController::class, 'home'])->name('home');
Route::get('/states/{state}', [DirectoryController::class, 'state'])->name('states.show');
Route::get('/nurseries/{nursery}', [DirectoryController::class, 'nursery'])->name('nurseries.show');
Route::get('/search', [PlantController::class, 'search'])->name('search');
Route::get('/plants/{species}', [PlantController::class, 'show'])->name('plants.show');
