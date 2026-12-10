<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/estimates/{estimate}/print', \App\Http\Controllers\EstimatePrintController::class)
    ->middleware('auth')
    ->name('estimates.print');
