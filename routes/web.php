<?php

use App\Http\Controllers\DirectoryController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DirectoryController::class, 'home'])->name('home');
Route::get('/states/{state}', [DirectoryController::class, 'state'])->name('states.show');
Route::get('/nurseries/{nursery}', [DirectoryController::class, 'nursery'])->name('nurseries.show');
