<?php

use App\Http\Controllers\Admin\AiProviderController;
use App\Http\Controllers\Admin\AiUsageController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:viewAiUsage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('ai-usage', AiUsageController::class)->name('ai-usage');
});

Route::middleware(['auth', 'can:manageAiProvider'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('ai-provider', [AiProviderController::class, 'edit'])->name('ai-provider');
    Route::put('ai-provider', [AiProviderController::class, 'update'])->name('ai-provider.update');
});

Route::middleware(['auth', 'can:manageUsers'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users');
    Route::patch('users/{user}/tier', [UserController::class, 'updateTier'])->whereNumber('user')->name('users.tier.update');
});
