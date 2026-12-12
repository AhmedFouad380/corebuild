<?php

use App\Http\Controllers\ClientLoginController;
use App\Http\Controllers\EstimatePrintController;
use App\Http\Controllers\PayrollPrintController;
use App\Http\Controllers\StatementPrintController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::post('/client-login', ClientLoginController::class)->middleware('guest')->name('client.login');

Route::get('/payrolls/{payroll}/print', PayrollPrintController::class)
    ->middleware('auth')
    ->name('payrolls.print');

Route::get('/estimates/{estimate}/print', EstimatePrintController::class)
    ->middleware('auth')
    ->name('estimates.print');

Route::middleware('auth')->controller(StatementPrintController::class)->group(function () {
    Route::get('/statements/projects/{project}', 'project')->name('statements.project');
    Route::get('/statements/clients/{client}', 'client')->name('statements.client');
});
