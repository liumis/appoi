<?php

use App\Filament\Pages\Calendar;
use App\Http\Controllers\EspbiSignReturnController;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::middleware('auth')->get('/espbi/sign-return/{visit}', EspbiSignReturnController::class)->name('espbi.sign.return');

Route::middleware('auth')->post('/impersonation/stop', function () {
    Impersonation::stop();

    return redirect(Calendar::getUrl());
})->name('impersonation.stop');
