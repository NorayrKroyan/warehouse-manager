<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'company.active'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', DashboardController::class);

    Route::middleware('role:super_admin')->prefix('admin')->group(function () {
        Route::get('/companies', [CompanyController::class, 'index']);
        Route::post('/companies', [CompanyController::class, 'store']);
        Route::get('/companies/{company}', [CompanyController::class, 'show']);
        Route::post('/companies/{company}/approve', [CompanyController::class, 'approve']);
        Route::patch('/companies/{company}/status', [CompanyController::class, 'updateStatus']);
        Route::post('/mail/test', [CompanyController::class, 'testMail']);
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy']);
    });

    Route::middleware('role:super_admin,company_admin,warehouse_manager')->group(function () {
        Route::apiResource('products', ProductController::class);
        Route::apiResource('customers', CustomerController::class);
        Route::get('/locations', [LocationController::class, 'index']);
        Route::post('/locations', [LocationController::class, 'store']);
        Route::patch('/locations/{location}', [LocationController::class, 'update']);
        Route::delete('/locations/{location}', [LocationController::class, 'destroy']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Normal daily operations: main warehouse only.
        Route::post('/inventory/adjust', [InventoryController::class, 'adjust']);
        Route::post('/inventory/transfer', [InventoryController::class, 'transfer']);
        Route::get('/reports/sales', [ReportController::class, 'sales']);
    });

    // Hidden exceptional controls are intentionally limited to administrators.
    Route::middleware('role:super_admin,company_admin')->group(function () {
        Route::post('/inventory/advanced-adjust', [InventoryController::class, 'advancedAdjust']);
        Route::post('/inventory/advanced-transfer', [InventoryController::class, 'advancedTransfer']);
    });

    Route::get('/inventory/balances', [InventoryController::class, 'balances']);
    Route::get('/inventory/movements', [InventoryController::class, 'movements']);

    Route::get('/deliveries', [DeliveryController::class, 'index']);
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show']);
    Route::post('/deliveries/{delivery}/documents', [DeliveryController::class, 'uploadDocument']);
    Route::get('/deliveries/{delivery}/documents/{document}/preview', [DeliveryController::class, 'previewDocument']);
    Route::get('/deliveries/{delivery}/documents/{document}/download', [DeliveryController::class, 'downloadDocument']);
    Route::delete('/deliveries/{delivery}/documents/{document}', [DeliveryController::class, 'deleteDocument']);

    Route::middleware('role:super_admin,company_admin,warehouse_manager')->group(function () {
        Route::post('/deliveries', [DeliveryController::class, 'store']);
        Route::patch('/deliveries/{delivery}', [DeliveryController::class, 'update']);
        Route::post('/deliveries/{delivery}/load', [DeliveryController::class, 'load']);
        Route::post('/deliveries/{delivery}/cancel', [DeliveryController::class, 'cancel']);
        Route::delete('/deliveries/{delivery}', [DeliveryController::class, 'destroy']);
    });

    Route::middleware('role:super_admin,company_admin,warehouse_manager,driver')->group(function () {
        Route::post('/deliveries/{delivery}/start', [DeliveryController::class, 'start']);
        Route::post('/deliveries/{delivery}/deliver', [DeliveryController::class, 'deliver']);
    });
});
