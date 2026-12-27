<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DishController;
use App\Http\Controllers\DishMarginController;
use App\Http\Controllers\DishSheetController;
use App\Http\Controllers\DishValidationController;
use App\Http\Controllers\DraftDishController;
use App\Http\Controllers\IngredientPriceController;
use App\Http\Controllers\InvoiceAnalysisController;
use App\Http\Controllers\MenuSectionController;
use App\Http\Controllers\MenuSectionDishController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PublicMenuController;
use App\Http\Controllers\RecipeAnalysisController;
use App\Http\Controllers\RecipeItemPriceController;
use App\Http\Controllers\WeeklyMenuController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('home');
// The tiers, with an indicative price: nothing is sold (issue #21).
Route::get('tarifs', PricingController::class)->name('pricing');

// The public menu behind the QR code. Without the web middleware group there is
// no session, so no cookie, and no CSRF token: the page only reads (issue #17).
Route::get('m/{qrToken}', PublicMenuController::class)
    ->withoutMiddleware('web')
    ->name('menus.public');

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
    Route::post('recipes/{dish}/validation', [DishValidationController::class, 'store'])->name('recipes.validation.store');

    Route::get('menus', [WeeklyMenuController::class, 'index'])->name('menus.index');
    Route::post('menus', [WeeklyMenuController::class, 'store'])->name('menus.store');
    // Scoped bindings: a section must belong to the menu, a dish to the section.
    Route::scopeBindings()->group(function () {
        Route::get('menus/{menu}', [WeeklyMenuController::class, 'edit'])->name('menus.edit');
        Route::put('menus/{menu}', [WeeklyMenuController::class, 'update'])->name('menus.update');
        Route::delete('menus/{menu}', [WeeklyMenuController::class, 'destroy'])->name('menus.destroy');
        Route::get('menus/{menu}/qr-code', [WeeklyMenuController::class, 'qrCode'])->name('menus.qr-code');
        Route::post('menus/{menu}/sections', [MenuSectionController::class, 'store'])->name('menus.sections.store');
        Route::delete('menus/{menu}/sections/{section}', [MenuSectionController::class, 'destroy'])->name('menus.sections.destroy');
        Route::post('menus/{menu}/sections/{section}/dishes', [MenuSectionDishController::class, 'store'])->name('menus.sections.dishes.store');
        Route::delete('menus/{menu}/sections/{section}/dishes/{dish}', [MenuSectionDishController::class, 'destroy'])->name('menus.sections.dishes.destroy');
    });

    // Opens a save dish and stores the chef's corrections (no model call).
    Route::get('recipes/{dish}/edit', [DishController::class, 'edit'])->whereNumber('dish')->name('recipes.edit');
    Route::put('recipes/{dish}', [DishController::class, 'update'])->whereNumber('dish')->name('recipes.update');
    // The sheet of a dish: cost per portion, allergens, printable. whereNumber keeps recipes/analyze apart.
    Route::get('recipes/{dish}', [DishSheetController::class, 'show'])->whereNumber('dish')->name('recipes.show');
    // Saves (or removes) the target margin typed on the sheet; the dish status is not touched.
    Route::put('recipes/{dish}/margin', [DishMarginController::class, 'update'])->whereNumber('dish')->name('recipes.margin.update');
    // Links a line to a price of the chef's list by hand, or unlinks it. Scoped: the line must belong to the dish.
    Route::scopeBindings()->put('recipes/{dish}/lines/{recipeItem}/price', [RecipeItemPriceController::class, 'update'])
        ->whereNumber(['dish', 'recipeItem'])
        ->name('recipes.lines.price.update');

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
