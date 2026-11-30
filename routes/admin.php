<?php

use App\Http\Controllers\Admin\AiUsageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:viewAiUsage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('ai-usage', AiUsageController::class)->name('ai-usage');
});
