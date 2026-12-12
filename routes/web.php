<?php

use App\Http\Controllers\EstimatePrintController;
use App\Http\Controllers\StatementPrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/estimates/{estimate}/print', EstimatePrintController::class)
    ->middleware('auth')
    ->name('estimates.print');

Route::middleware('auth')->controller(StatementPrintController::class)->group(function () {
    Route::get('/statements/projects/{project}', 'project')->name('statements.project');
    Route::get('/statements/clients/{client}', 'client')->name('statements.client');
});
