<?php

use App\Http\Controllers\EspbiSignReturnController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::middleware('auth')->get('/espbi/sign-return/{visit}', EspbiSignReturnController::class)->name('espbi.sign.return');
