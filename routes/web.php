<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReceivablesController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('storefront.index');
Route::get('/shop', [StorefrontController::class, 'shop'])->name('storefront.shop');
Route::get('/categories', [StorefrontController::class, 'categories'])->name('storefront.categories');
Route::get('/categories/{category:slug}', [StorefrontController::class, 'category'])->name('storefront.category');
Route::get('/offers', [StorefrontController::class, 'offers'])->name('storefront.offers');
Route::get('/cart', [StorefrontController::class, 'cart'])->name('storefront.cart');
Route::post('/store-branch', [StorefrontController::class, 'setBranch'])->name('storefront.branch');
Route::get('/checkout', [StorefrontController::class, 'checkout'])->name('storefront.checkout');
Route::post('/store-customer', [StorefrontController::class, 'setStoreCustomer'])->name('storefront.customer');
Route::post('/checkout', [StorefrontController::class, 'placeOrder'])->name('storefront.place-order');
Route::get('/order-confirmation', [StorefrontController::class, 'confirmation'])->name('storefront.confirmation');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active-user'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/orders', [PosController::class, 'store'])->name('pos.store');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('/returns', [SalesReturnController::class, 'index'])->name('returns.index');
    Route::get('/returns/{order}/create', [SalesReturnController::class, 'create'])->name('returns.create');
    Route::post('/returns/{order}', [SalesReturnController::class, 'store'])->name('returns.store');
    Route::get('/receivables', [ReceivablesController::class, 'index'])->name('receivables.index');
    Route::post('/receivables/{order}/payments', [ReceivablesController::class, 'store'])->name('receivables.payments.store');
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');

    Route::middleware('can:manage-erp')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('/orders/{order}/approval', [OrderController::class, 'reviewApproval'])->name('orders.approval');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::put('/products/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])->name('products.variants.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/receipts', [InventoryController::class, 'receive'])->name('inventory.receipts.store');
        Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::post('/inventory/transfers', [InventoryController::class, 'transfer'])->name('inventory.transfers.store');
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/customers/{customer}/prices', [CustomerController::class, 'storePrice'])->name('customers.prices.store');
        Route::delete('/customers/{customer}/prices/{price}', [CustomerController::class, 'destroyPrice'])->name('customers.prices.destroy');
        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
        Route::put('/staff/{staff}/assignment', [StaffController::class, 'updateAssignment'])->name('staff.assignment.update');
        Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])->name('staff.destroy');
        Route::post('/reports/expenses', [ReportsController::class, 'storeExpense'])->name('reports.expenses.store');
        Route::put('/reports/expenses/{expense}', [ReportsController::class, 'updateExpense'])->name('reports.expenses.update');
        Route::delete('/reports/expenses/{expense}', [ReportsController::class, 'destroyExpense'])->name('reports.expenses.destroy');
    });
});
