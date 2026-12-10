<?php

use App\Http\Controllers\AuthJWT\GoogleAuthController;
use App\Http\Controllers\AuthJWT\JWTAuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CategoryRuleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetailsController;
use App\Http\Controllers\FinancialPlanController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IncomeSourceController;
use App\Http\Controllers\ParetoClassificationController;
use App\Http\Controllers\RecapController;
use App\Http\Controllers\Reconciliation\ReconciliationCandidateController;
use App\Http\Controllers\TagsController;
use App\Http\Controllers\TransactionsController;
use App\Http\Controllers\TransactionSplitsController;
use App\Http\Controllers\TransactionYapeController;
use App\Http\Middleware\JwtMiddleware;
use Illuminate\Support\Facades\Route;

Route::post('telegram/webhook', [\App\Http\Controllers\Capture\TelegramWebhookController::class, 'receive'])
    ->middleware(\App\Http\Middleware\VerifyTelegramSecretToken::class);

// Estas dos son las unicas rutas sin autenticar que crean o entregan credenciales,
// y el grupo `api` de Laravel 11 no trae throttle salvo que `bootstrap/app.php`
// llame a `throttleApi()`, cosa que no hace. Sin esto no hay ningun limite.
//
// El limite por IP es la mitad que le falta al contador por cuenta de LoginRequest:
// ese contador incluye el email en su clave, asi que probar una sola contrasena
// contra cien direcciones distintas nunca lo activa. Las dos capas atacan cosas
// diferentes y ninguna reemplaza a la otra.
Route::post('register', [JWTAuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('login', [JWTAuthController::class, 'login'])->middleware('throttle:10,1');

// Google Sign-In. Solo lleva el limite por IP y no el contador por cuenta de
// LoginRequest, porque aca no hay nada que adivinar: una credencial invalida la
// rechaza una firma, no un intento. Un contador por cuenta solo castigaria a
// alguien cuyo navegador reintento.
Route::post('auth/google', GoogleAuthController::class)->middleware('throttle:10,1');

Route::middleware([JwtMiddleware::class])->group(function () {
    Route::post('logout', [JWTAuthController::class, 'logout']);
    Route::post('channel-link-token', [\App\Http\Controllers\Capture\ChannelLinkController::class, 'issue'])
        ->middleware('throttle:6,1');
    Route::get('channel-identities', [\App\Http\Controllers\Capture\ChannelIdentityController::class, 'index']);
    Route::post('kpi-data', [DashboardController::class, 'kpiData']);
    Route::post('top-data', [DashboardController::class, 'topFiveData']);
    Route::post('weekly-data', [DashboardController::class, 'getWeeklyData']);
    Route::post('monthly-data', [DashboardController::class, 'getMonthlyData']);
    Route::post('import-yape', [TransactionYapeController::class, 'import']);
    Route::post('transaction-by-category', [DashboardController::class, 'getTransactionByCategory']);
    Route::post('pace-data', [DashboardController::class, 'paceData']);

    Route::resource('pareto-classification', ParetoClassificationController::class);
    Route::resource('categories', CategoryController::class);
    Route::patch('categories/{category}/pareto', [CategoryController::class, 'patchPareto']);
    Route::resource('transactions', TransactionsController::class);
    Route::put('transactions/{transaction}/splits', [TransactionSplitsController::class, 'update']);
    Route::delete('transactions/{transaction}/splits', [TransactionSplitsController::class, 'destroy']);
    Route::resource('imports', ImportController::class);
    Route::resource('details', DetailsController::class);
    Route::resource('tags', TagsController::class);

    // Duplicados entre fuentes. Los pares separados por segundos los unifica el
    // sistema; los dudosos se preguntan. `auto-merged` es lo que hace legitima esa
    // decision automatica: lo unificado queda a la vista y `undo` lo revierte.
    Route::get('reconciliation-candidates', [ReconciliationCandidateController::class, 'index']);
    Route::get('reconciliation-candidates/auto-merged', [ReconciliationCandidateController::class, 'autoMerged']);
    Route::post('reconciliation-candidates/{candidate}/confirm', [ReconciliationCandidateController::class, 'confirm']);
    Route::post('reconciliation-candidates/{candidate}/reject', [ReconciliationCandidateController::class, 'reject']);
    Route::post('reconciliation-candidates/{candidate}/undo', [ReconciliationCandidateController::class, 'undo']);

    // Recap anual ("Wrapped"): los años con datos y el retrato de uno.
    Route::get('recap', [RecapController::class, 'index']);
    Route::get('recap/{year}', [RecapController::class, 'show'])->whereNumber('year');

    // Las reglas financieras del usuario (enough, ahorro, generosidad, colchón).
    Route::get('financial-plan', [FinancialPlanController::class, 'show']);
    Route::put('financial-plan', [FinancialPlanController::class, 'update']);

    Route::get('all-categories', [CategoryController::class, 'all']);
    Route::get('all-pareto-classification', [ParetoClassificationController::class, 'all']);
    Route::get('pareto-classification/{pareto_classification}/categories', [ParetoClassificationController::class, 'categories']);

    Route::post('update-detail-for-name', [DetailsController::class, 'updateNameCommon']);
    Route::get('get-summary-by-category', [TransactionsController::class, 'getSummaryByCategory']);

    Route::get('get-bank', [ImportController::class, 'getBank']);
    Route::get('get-service', [ImportController::class, 'getService']);
    Route::get('/imports/{id}/download', [ImportController::class, 'download']);

    Route::get('payday-plan', [\App\Http\Controllers\PaydayPlan\PaydayPlanController::class, 'show']);
    Route::put('payday-plan', [\App\Http\Controllers\PaydayPlan\PaydayPlanController::class, 'update']);

    Route::get('income-sources', [IncomeSourceController::class, 'index']);
    Route::post('income-sources', [IncomeSourceController::class, 'store']);
    Route::put('income-sources/{incomeSource}', [IncomeSourceController::class, 'update']);
    Route::post('income-sources/{incomeSource}/versions', [IncomeSourceController::class, 'storeVersion']);
    Route::post('income-sources/{incomeSource}/close', [IncomeSourceController::class, 'close']);
    Route::delete('income-sources/{incomeSource}', [IncomeSourceController::class, 'destroy']);

    Route::get('shopping/products', [\App\Http\Controllers\Shopping\ProductCatalogueController::class, 'index']);
    Route::post('shopping/products', [\App\Http\Controllers\Shopping\ProductCatalogueController::class, 'store']);

    Route::get('shopping/pantry-items', [\App\Http\Controllers\Shopping\PantryItemController::class, 'index']);
    Route::post('shopping/pantry-items', [\App\Http\Controllers\Shopping\PantryItemController::class, 'store']);
    Route::put('shopping/pantry-items/{pantryItem}', [\App\Http\Controllers\Shopping\PantryItemController::class, 'update']);
    Route::delete('shopping/pantry-items/{pantryItem}', [\App\Http\Controllers\Shopping\PantryItemController::class, 'destroy']);

    Route::get('shopping/consumption-habits', [\App\Http\Controllers\Shopping\ConsumptionHabitController::class, 'index']);
    Route::post('shopping/consumption-habits', [\App\Http\Controllers\Shopping\ConsumptionHabitController::class, 'store']);
    Route::put('shopping/consumption-habits/{consumptionHabit}', [\App\Http\Controllers\Shopping\ConsumptionHabitController::class, 'update']);
    Route::delete('shopping/consumption-habits/{consumptionHabit}', [\App\Http\Controllers\Shopping\ConsumptionHabitController::class, 'destroy']);

    Route::get('shopping/grocery-budget-link', [\App\Http\Controllers\Shopping\GroceryBudgetLinkController::class, 'show']);
    Route::put('shopping/grocery-budget-link', [\App\Http\Controllers\Shopping\GroceryBudgetLinkController::class, 'update']);

    Route::get('shopping/food-budget', [\App\Http\Controllers\Shopping\FoodBudgetController::class, 'show']);
    Route::put('shopping/food-budget', [\App\Http\Controllers\Shopping\FoodBudgetController::class, 'update']);

    Route::get('shopping/menu', [\App\Http\Controllers\Shopping\MealPlanController::class, 'show']);
    Route::delete('shopping/menu', [\App\Http\Controllers\Shopping\MealPlanController::class, 'clearWeek']);
    Route::delete('shopping/menu/day', [\App\Http\Controllers\Shopping\MealPlanController::class, 'clearDay']);
    Route::post('shopping/menu/swap-days', [\App\Http\Controllers\Shopping\MealPlanController::class, 'swapDays']);
    Route::post('shopping/menu/swap-entries', [\App\Http\Controllers\Shopping\MealPlanController::class, 'swapEntries']);
    Route::post('shopping/menu/suggest', [\App\Http\Controllers\Shopping\MealPlanController::class, 'suggest']);
    Route::post('shopping/menu/suggest/preview', [\App\Http\Controllers\Shopping\MealPlanController::class, 'previewSuggestion']);
    Route::post('shopping/menu/suggest/alternative', [\App\Http\Controllers\Shopping\MealPlanController::class, 'alternativeSuggestion']);
    Route::post('shopping/menu/suggest/chat', [\App\Http\Controllers\Shopping\MealPlanController::class, 'previewChat']);
    Route::post('shopping/menu/suggest/apply', [\App\Http\Controllers\Shopping\MealPlanController::class, 'applySuggestion']);
    Route::put('shopping/menu/settings', [\App\Http\Controllers\Shopping\MealPlanController::class, 'updateSettings']);
    Route::get('shopping/menu/leftover-sources', [\App\Http\Controllers\Shopping\MealPlanController::class, 'leftoverSources']);
    Route::put('shopping/menu/entries', [\App\Http\Controllers\Shopping\MealPlanController::class, 'saveEntry']);
    Route::patch('shopping/menu/entries/{entry}/status', [\App\Http\Controllers\Shopping\MealPlanController::class, 'updateStatus']);
    Route::post('shopping/menu/entries/{entry}/reprogram', [\App\Http\Controllers\Shopping\MealPlanController::class, 'reprogramEntry']);
    Route::delete('shopping/menu/entries/{entry}', [\App\Http\Controllers\Shopping\MealPlanController::class, 'destroyEntry']);
    Route::get('shopping/menu/shopping-list', [\App\Http\Controllers\Shopping\MealPlanController::class, 'shoppingList']);
    Route::get('shopping/menu/spending', [\App\Http\Controllers\Shopping\MealPlanController::class, 'spending']);

    Route::get('shopping/menu/chat', [\App\Http\Controllers\Shopping\MenuChatController::class, 'index']);
    Route::post('shopping/menu/chat', [\App\Http\Controllers\Shopping\MenuChatController::class, 'store']);
    Route::post('shopping/menu/chat/apply', [\App\Http\Controllers\Shopping\MenuChatController::class, 'apply']);

    Route::get('shopping/recipes', [\App\Http\Controllers\Shopping\RecipeController::class, 'index']);
    Route::post('shopping/recipes/draft', [\App\Http\Controllers\Shopping\RecipeController::class, 'draft']);
    Route::post('shopping/recipes', [\App\Http\Controllers\Shopping\RecipeController::class, 'store']);
    Route::put('shopping/recipes/{recipe}', [\App\Http\Controllers\Shopping\RecipeController::class, 'update']);
    Route::patch('shopping/recipes/{recipe}/enabled', [\App\Http\Controllers\Shopping\RecipeController::class, 'setEnabled']);
    Route::delete('shopping/recipes/{recipe}', [\App\Http\Controllers\Shopping\RecipeController::class, 'destroy']);

    Route::get('shopping/weekly-plan', [\App\Http\Controllers\Shopping\WeeklyPlanController::class, 'show']);

    Route::get('shopping/shopping-list', [\App\Http\Controllers\Shopping\ShoppingListController::class, 'show']);
    Route::patch('shopping/shopping-list/checks', [\App\Http\Controllers\Shopping\ShoppingListController::class, 'setCheck']);

    Route::prefix('categories')->group(function () {
        Route::get('/{category}/rules', [CategoryRuleController::class, 'getRules']);

        Route::get('/{category}/suggestions', [CategoryRuleController::class, 'getSuggestions']);

        Route::post('/{category}/sync', [CategoryRuleController::class, 'syncRule']);
    });
});
