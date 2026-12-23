<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DishController;
use App\Http\Controllers\DraftDishController;
use App\Http\Controllers\IngredientPriceController;
use App\Http\Controllers\InvoiceAnalysisController;
use App\Http\Controllers\RecipeAnalysisController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('recipes/analyze', [RecipeAnalysisController::class, 'create'])->name('recipes.analyze');
    // Each call costs money: at most 10 analyses per minute per user, on top of the monthly quota.
    Route::post('recipes/analyze', [RecipeAnalysisController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('recipes.analyze.store');

    Route::get('recipes', [DishController::class, 'index'])->name('recipes.index');
    // Saves the last successful analysis, read from the session (BR12).
    Route::post('recipes/drafts', [DraftDishController::class, 'store'])->name('recipes.drafts.store');

    // Opens a save dish and stores the chef's correctyions (no model call).
    Route::get('recipes/{dish}/edit', [DishController::class, 'edit'])->whereNumber('dish')->name('recipes.edit');
    Route::put('recipes/{dish}', [DishController::class, 'update'])->whereNumber('dish')->name('recipes.update');

    // The chef's saved price list (read only here); prices are added from the invoice page below.
    Route::get('prices', [IngredientPriceController::class, 'index'])->name('prices.index');

    Route::get('invoices/analyze', [InvoiceAnalysisController::class, 'create'])->name('invoices.analyze');
    // Same limit as the recipes: each analysis is a paid model call.
    Route::post('invoices/analyze', [InvoiceAnalysisController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('invoices.analyze.store');
    // Saves the lines the chef ticked and corrected into the price list.
    Route::post('invoices/prices', [InvoiceAnalysisController::class, 'storePrices'])->name('invoices.prices.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/legal.php';
