<?php

use App\Http\Controllers\Api\BOMController;
use App\Http\Controllers\Api\BomStockController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\ProcessController;
use Illuminate\Support\Facades\Route;

/*
| Registered in bootstrap/app.php with the "web" and "auth" middleware: the API
| shares the session login of the Blade screens, including CSRF protection.
*/

Route::prefix('boms')->name('boms.')->group(function () {
    Route::get('/', [BOMController::class, 'index'])->middleware('can:boms.view')->name('index');
    Route::post('/', [BOMController::class, 'store'])->middleware('can:boms.create')->name('store');

    Route::whereNumber('bom')->group(function () {
        Route::get('/{bom}', [BOMController::class, 'show'])->middleware('can:boms.view')->name('show');
        Route::put('/{bom}', [BOMController::class, 'update'])->middleware('can:boms.update_draft')->name('update');
        Route::post('/{bom}/activate', [BOMController::class, 'activate'])->middleware('can:boms.activate')->name('activate');
        Route::post('/{bom}/versions', [BOMController::class, 'newVersion'])->middleware('can:boms.create')->name('versions.store');
        Route::get('/{bom}/tree', [BOMController::class, 'tree'])->middleware('can:boms.view_tree')->name('tree');
        Route::post('/{bom}/calculate', [BOMController::class, 'calculate'])->middleware('can:boms.calculate')->name('calculate');
    });
});

Route::post('/items', [ItemController::class, 'store'])->middleware('can:items.manage')->name('items.store');
Route::post('/bom-stock-check', BomStockController::class)->middleware('can:stock.view')->name('bom-stock-check');

Route::get('/processes', [ProcessController::class, 'index'])->middleware('can:processes.view')->name('processes.index');
Route::post('/processes', [ProcessController::class, 'store'])->middleware('can:processes.manage')->name('processes.store');
