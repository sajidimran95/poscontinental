<?php

/*
| Ecommerce admin panel (/ecom/admin). Separate from the POS: own login and own session
| cookie (EcomAdminSession replaces the shared "web" group here), own controllers/views.
| POS admin accounts sign in; no separate role.
*/

use App\Http\Controllers\EcomAdmin\EcomAdminAuthController;
use App\Http\Controllers\EcomAdmin\EcomAdminCartController;
use App\Http\Controllers\EcomAdmin\EcomAdminCustomerController;
use App\Http\Controllers\EcomAdmin\EcomAdminDashboardController;
use App\Http\Controllers\EcomAdmin\EcomAdminOrderController;
use App\Http\Controllers\EcomAdmin\EcomAdminMessageController;
use App\Http\Controllers\EcomAdmin\EcomAdminProductController;
use App\Http\Controllers\EcomAdmin\EcomAdminProductFormController;
use App\Http\Controllers\EcomAdmin\EcomAdminPromotionController;
use App\Http\Controllers\EcomAdmin\EcomAdminReportController;
use App\Http\Controllers\EcomAdmin\EcomAdminSettingsController;
use App\Http\Middleware\EcomAdminSession;
use App\Http\Middleware\EnsureEcomAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('ecom/admin')->name('ecom.admin.')->withoutMiddleware('web')->middleware(EcomAdminSession::class)->group(function () {
    Route::get('login', [EcomAdminAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [EcomAdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
    Route::post('logout', [EcomAdminAuthController::class, 'logout'])->name('logout');

    Route::middleware(EnsureEcomAdmin::class)->group(function () {
        Route::get('/', [EcomAdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('orders', [EcomAdminOrderController::class, 'index'])->name('orders');
        Route::get('orders/export', [EcomAdminOrderController::class, 'export'])->name('orders.export');
        Route::get('orders/{order}', [EcomAdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('orders/{order}/status', [EcomAdminOrderController::class, 'updateStatus'])->whereNumber('order')->name('orders.status');
        Route::post('orders/{order}/note', [EcomAdminOrderController::class, 'updateNote'])->whereNumber('order')->name('orders.note');

        Route::get('carts', [EcomAdminCartController::class, 'index'])->name('carts');
        Route::get('carts/{cart}', [EcomAdminCartController::class, 'show'])->whereNumber('cart')->name('carts.show');

        Route::get('customers', [EcomAdminCustomerController::class, 'index'])->name('customers');
        Route::get('customers/{customer}', [EcomAdminCustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::post('customers/{customer}/status', [EcomAdminCustomerController::class, 'setStatus'])->whereNumber('customer')->name('customers.status');
        Route::get('customers/{customer}/licenses/{license}', [EcomAdminCustomerController::class, 'licenseFile'])->whereNumber(['customer', 'license'])->name('customers.license');

        Route::get('products', [EcomAdminProductController::class, 'index'])->name('products');
        Route::get('products/create', [EcomAdminProductFormController::class, 'create'])->name('products.create');
        Route::post('products/create', [EcomAdminProductFormController::class, 'store'])->name('products.store');
        Route::get('products/search', [EcomAdminProductFormController::class, 'search'])->name('products.search');
        Route::post('products/bulk', [EcomAdminProductController::class, 'bulk'])->name('products.bulk');
        Route::get('products/{item}/edit', [EcomAdminProductFormController::class, 'edit'])->whereNumber('item')->name('products.edit');
        Route::post('products/{item}/edit', [EcomAdminProductFormController::class, 'update'])->whereNumber('item')->name('products.save');
        Route::post('products/{item}/adjust', [EcomAdminProductFormController::class, 'adjust'])->whereNumber('item')->name('products.adjust');
        Route::post('products/{item}', [EcomAdminProductController::class, 'update'])->whereNumber('item')->name('products.update');

        Route::get('promotions', [EcomAdminPromotionController::class, 'index'])->name('promotions');
        Route::get('promotions/create', [EcomAdminPromotionController::class, 'create'])->name('promotions.create');
        Route::post('promotions/create', [EcomAdminPromotionController::class, 'store'])->name('promotions.store');
        Route::get('promotions/{promotion}/edit', [EcomAdminPromotionController::class, 'edit'])->whereNumber('promotion')->name('promotions.edit');
        Route::post('promotions/{promotion}/edit', [EcomAdminPromotionController::class, 'update'])->whereNumber('promotion')->name('promotions.update');
        Route::post('promotions/{promotion}/toggle', [EcomAdminPromotionController::class, 'toggle'])->whereNumber('promotion')->name('promotions.toggle');
        Route::post('promotions/{promotion}/delete', [EcomAdminPromotionController::class, 'destroy'])->whereNumber('promotion')->name('promotions.delete');

        Route::get('messages', [EcomAdminMessageController::class, 'index'])->name('messages');
        Route::post('messages/read-all', [EcomAdminMessageController::class, 'readAll'])->name('messages.readall');
        Route::post('messages/{message}/read', [EcomAdminMessageController::class, 'read'])->whereNumber('message')->name('messages.read');
        Route::post('messages/{message}/delete', [EcomAdminMessageController::class, 'destroy'])->whereNumber('message')->name('messages.delete');

        Route::get('settings', [EcomAdminSettingsController::class, 'edit'])->name('settings');
        Route::post('settings', [EcomAdminSettingsController::class, 'update'])->name('settings.save');

        Route::get('reports', [EcomAdminReportController::class, 'index'])->name('reports');
        Route::get('reports/export', [EcomAdminReportController::class, 'export'])->name('reports.export');
    });
});
