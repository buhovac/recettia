<?php

use App\Http\Controllers\LegalController;
use Illuminate\Support\Facades\Route;

// Public on purpose: the legal page must be readable without an account.
Route::get('legal', LegalController::class)->name('legal');
