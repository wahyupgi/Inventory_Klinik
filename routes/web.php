<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Clinic\PatientVisitController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Export\ReportExportController;
use App\Http\Controllers\FirstAid\FirstAidKitController;
use App\Http\Controllers\Inventory\BatchController;
use App\Http\Controllers\Inventory\ExpiryController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Master\CategoryController;
use App\Http\Controllers\Master\ClinicSupplyController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UnitController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Search\GlobalSearchController;
use App\Http\Controllers\Settings\SystemSettingController;
use App\Http\Controllers\Transactions\GoodsIssueController;
use App\Http\Controllers\Transactions\GoodsReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active', 'idle.timeout'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('/session/keep-alive', [AuthenticatedSessionController::class, 'keepAlive'])->name('session.keep-alive');

    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/search/global', GlobalSearchController::class)
        ->middleware('throttle:60,1')
        ->name('search.global');
    Route::get('/exports/{type}', ReportExportController::class)
        ->middleware('throttle:30,1')
        ->name('exports.download');

    Route::prefix('master')->name('master.')->group(function (): void {
        Route::get('/items', [ItemController::class, 'index'])->name('items.index');
        Route::post('/items', [ItemController::class, 'store'])->name('items.store');
        Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::patch('/items/{item}/toggle-status', [ItemController::class, 'toggleStatus'])->name('items.toggle-status');
        Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::delete('/items/{item}/force', [ItemController::class, 'forceDestroy'])->name('items.force-destroy');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::patch('/categories/{category}/toggle-status', [CategoryController::class, 'toggleStatus'])->name('categories.toggle-status');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store');
        Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
        Route::patch('/units/{unit}/toggle-status', [UnitController::class, 'toggleStatus'])->name('units.toggle-status');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::patch('/suppliers/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('suppliers.toggle-status');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
        Route::post('/warehouses/locations', [WarehouseController::class, 'storeLocation'])->name('warehouses.locations.store');
        Route::put('/warehouses/locations/{location}', [WarehouseController::class, 'updateLocation'])->name('warehouses.locations.update');
        Route::patch('/warehouses/locations/{location}/toggle-status', [WarehouseController::class, 'toggleLocationStatus'])->name('warehouses.locations.toggle-status');
        Route::delete('/warehouses/locations/{location}', [WarehouseController::class, 'destroyLocation'])->name('warehouses.locations.destroy');

        Route::prefix('barang-klinik')->name('clinic-supplies.')->group(function (): void {
            Route::get('/', [ClinicSupplyController::class, 'index'])->name('index');
            Route::post('/masuk', [ClinicSupplyController::class, 'storeReceipt'])->name('receipts.store');
            Route::put('/masuk/{goodsReceipt}', [ClinicSupplyController::class, 'updateReceipt'])->name('receipts.update');
            Route::delete('/masuk/{goodsReceipt}', [ClinicSupplyController::class, 'destroyReceipt'])->name('receipts.destroy');
            Route::post('/keluar', [ClinicSupplyController::class, 'storeIssue'])->name('issues.store');
            Route::put('/keluar/{goodsIssue}', [ClinicSupplyController::class, 'updateIssue'])->name('issues.update');
            Route::delete('/keluar/{goodsIssue}', [ClinicSupplyController::class, 'destroyIssue'])->name('issues.destroy');
        });
    });

    Route::prefix('transactions')->name('transactions.')->group(function (): void {
        Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
        Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');
        Route::put('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'update'])->name('goods-receipts.update');
        Route::post('/goods-receipts/{goodsReceipt}/post', [GoodsReceiptController::class, 'post'])->name('goods-receipts.post');
        Route::post('/goods-receipts/{goodsReceipt}/reverse', [GoodsReceiptController::class, 'reverse'])->name('goods-receipts.reverse');
        Route::delete('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'destroy'])->name('goods-receipts.destroy');
        Route::get('/goods-receipts/{goodsReceipt}/attachment', [GoodsReceiptController::class, 'downloadAttachment'])->name('goods-receipts.attachment');

        Route::get('/goods-issues', [GoodsIssueController::class, 'index'])->name('goods-issues.index');
        Route::post('/goods-issues', [GoodsIssueController::class, 'store'])->name('goods-issues.store');
        Route::put('/goods-issues/{goodsIssue}', [GoodsIssueController::class, 'update'])->name('goods-issues.update');
        Route::post('/goods-issues/{goodsIssue}/post', [GoodsIssueController::class, 'post'])->name('goods-issues.post');
        Route::post('/goods-issues/{goodsIssue}/reverse', [GoodsIssueController::class, 'reverse'])->name('goods-issues.reverse');
        Route::delete('/goods-issues/{goodsIssue}', [GoodsIssueController::class, 'destroy'])->name('goods-issues.destroy');
    });

    Route::prefix('inventory')->name('inventory.')->group(function (): void {
        Route::get('/stocks', [StockController::class, 'index'])->name('stocks.index');
        Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
        Route::post('/batches/{batch}/quarantine', [BatchController::class, 'quarantine'])->name('batches.quarantine');
        Route::post('/batches/{batch}/release', [BatchController::class, 'release'])->name('batches.release');
        Route::get('/expiry', [ExpiryController::class, 'index'])->name('expiry.index');
        Route::get('/movements', [StockMovementController::class, 'index'])->name('movements.index');
    });

    Route::prefix('kunjungan-pasien')->name('patient-visits.')->group(function (): void {
        Route::get('/', [PatientVisitController::class, 'index'])->name('index');
        Route::post('/', [PatientVisitController::class, 'store'])->name('store');
        Route::put('/{patientVisit}', [PatientVisitController::class, 'update'])->name('update');
        Route::patch('/{patientVisit}/check-out', [PatientVisitController::class, 'checkOut'])->name('check-out');
        Route::delete('/{patientVisit}', [PatientVisitController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('kotak-p3k')->name('first-aid-kits.')->group(function (): void {
        Route::get('/', [FirstAidKitController::class, 'index'])->name('index');
        Route::post('/', [FirstAidKitController::class, 'store'])->name('store');
        Route::put('/{firstAidKit}', [FirstAidKitController::class, 'update'])->name('update');
        Route::patch('/{firstAidKit}/toggle-status', [FirstAidKitController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{firstAidKit}', [FirstAidKitController::class, 'destroy'])->name('destroy');
        Route::delete('/{firstAidKit}/force', [FirstAidKitController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{firstAidKit}/inspect', [FirstAidKitController::class, 'inspect'])->name('inspect');
        Route::post('/{firstAidKit}/refill', [FirstAidKitController::class, 'refill'])->name('refill');
    });

    Route::get('/settings', [SystemSettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SystemSettingController::class, 'update'])->name('settings.update');
    Route::get('/settings/maintenance/preview', [SystemSettingController::class, 'previewPurge'])->name('settings.maintenance.preview');
    Route::post('/settings/maintenance/cleanup-system', [SystemSettingController::class, 'cleanupSystem'])->name('settings.maintenance.cleanup-system');
    Route::post('/settings/maintenance/purge-history', [SystemSettingController::class, 'purgeHistory'])
        ->middleware('throttle:6,1')
        ->name('settings.maintenance.purge-history');
    Route::post('/settings/departments', [SystemSettingController::class, 'storeDepartment'])->name('settings.departments.store');
    Route::put('/settings/departments/{department}', [SystemSettingController::class, 'updateDepartment'])->name('settings.departments.update');
    Route::delete('/settings/departments/{department}', [SystemSettingController::class, 'destroyDepartment'])->name('settings.departments.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password');
    Route::patch('/profile/preferences', [ProfileController::class, 'updatePreferences'])->name('profile.preferences');
});
