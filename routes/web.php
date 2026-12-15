<?php

use App\Http\Controllers\CustomerApp\CustomerAuthController;
use App\Http\Controllers\CustomerApp\CustomerPortalController;
use App\Http\Controllers\CustomerApp\CustomerPwaController;
use App\Http\Controllers\DeliveryApp\DeliveryAppController;
use App\Http\Controllers\DeliveryApp\DeliveryAuthController;
use App\Http\Controllers\DeliveryApp\DeliveryPwaController;
use App\Http\Controllers\DocumentPdfController;
use App\Http\Controllers\EdiInvoiceController;
use App\Http\Controllers\EcommerceLicenseFileController;
use App\Http\Controllers\DocumentTabController;
use App\Http\Controllers\MsaSalesFileController;
use App\Http\Controllers\ItemMediaController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\Sale\SaleAuthController;
use App\Http\Controllers\Sale\SaleChatController;
use App\Http\Controllers\Sale\SaleParkedSaleController;
use App\Http\Controllers\PriceAlertClaimController;
use App\Http\Controllers\Sale\SalePortalController;
use App\Http\Controllers\TeamChatAttachmentController;
use App\Http\Controllers\TeamChatNavController;
use App\Http\Controllers\PosUserSoundController;
use App\Http\Controllers\WebOrderNotifyController;
use App\Http\Controllers\Sale\SalePwaController;
use App\Http\Controllers\SpreadsheetDownloadController;
use App\Http\Controllers\SalesOrderWindowController;
use App\Http\Controllers\Store\StoreAccountController;
use App\Http\Controllers\Store\StoreAuthController;
use App\Http\Controllers\Store\StoreCartController;
use App\Http\Controllers\Store\StoreCheckoutController;
use App\Http\Controllers\Store\StoreHomeController;
use App\Http\Controllers\Store\StoreListController;
use App\Http\Controllers\Store\StorePageController;
use App\Http\Controllers\Store\StoreQuickOrderController;
use App\Http\Controllers\Store\StoreShopController;
use App\Http\Controllers\DesktopPrintController;
use App\Http\Controllers\DesktopSyncController;
use App\Http\Controllers\SyncDeviceController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', [StoreHomeController::class, 'root'])
    ->middleware(\App\Http\Middleware\SyncStoreGroupSession::class)
    ->name('ecommerce.home');

// Online store (Company → Ecommerce Settings). 404 while the store is turned off.
Route::prefix('shop')->middleware(['store.enabled', \App\Http\Middleware\SyncStoreGroupSession::class])->name('ecommerce.')->group(function () {
    // Public: login only (no self sign-up). Info pages + contact stay open for prospects.
    Route::get('login', [StoreAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [StoreAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
    Route::post('logout', [StoreAuthController::class, 'logout'])->name('logout');
    // Registration is closed: old links land on the login page.
    Route::get('register', fn () => redirect()->route('ecommerce.login'))->name('register');
    Route::post('register', fn () => redirect()->route('ecommerce.login'))->name('register.post');
    Route::get('page/{slug}', [StorePageController::class, 'show'])->name('page');
    Route::get('contact', [StorePageController::class, 'contact'])->name('contact');
    Route::post('contact', [StorePageController::class, 'sendContact'])->middleware('throttle:5,1')->name('contact.send');

    Route::middleware('auth:customer')->group(function () {
        Route::get('/', [StoreShopController::class, 'index'])->name('shop');
        Route::get('search/suggest', [StoreShopController::class, 'suggest'])->middleware('throttle:60,1')->name('search.suggest');
        Route::get('brands', [StoreShopController::class, 'brands'])->name('brands');
        Route::get('promotions', [StoreShopController::class, 'promotions'])->name('promotions');
        Route::get('promotions/{id}', [StoreShopController::class, 'promotion'])->whereNumber('id')->name('promotion');
        Route::get('c/{slug}', [StoreShopController::class, 'category'])->name('category');
        Route::get('p/{slug}', [StoreShopController::class, 'product'])->name('product');

        Route::get('cart', [StoreCartController::class, 'index'])->name('cart');
        Route::post('cart/add', [StoreCartController::class, 'add'])->name('cart.add');
        Route::post('cart/update', [StoreCartController::class, 'update'])->name('cart.update');
        Route::post('cart/remove', [StoreCartController::class, 'remove'])->name('cart.remove');

        Route::get('checkout', [StoreCheckoutController::class, 'index'])->name('checkout');
        Route::post('checkout', [StoreCheckoutController::class, 'place'])->name('checkout.place');
        Route::get('order/thanks/{token}', [StoreCheckoutController::class, 'thanks'])->name('thanks');
        Route::get('track', [StoreCheckoutController::class, 'track'])->name('track');

        Route::get('quick-order', [StoreQuickOrderController::class, 'index'])->name('quick_order');
        Route::post('quick-order', [StoreQuickOrderController::class, 'submit'])->name('quick_order.submit');
        Route::get('account', [StoreAccountController::class, 'index'])->name('account');
        Route::get('account/orders', [StoreAccountController::class, 'orders'])->name('account.orders');
        Route::get('account/orders/{salesOrder}', [StoreAccountController::class, 'showOrder'])->name('account.orders.show');
        Route::get('account/orders/{salesOrder}/edit', [StoreAccountController::class, 'editOrder'])->name('account.orders.edit');
        Route::post('account/orders/{salesOrder}', [StoreAccountController::class, 'updateOrder'])->name('account.orders.update');
        Route::get('account/orders/{salesOrder}/print', [StoreAccountController::class, 'printOrder'])->name('account.orders.print');
        Route::get('account/orders/{salesOrder}/download', [StoreAccountController::class, 'downloadOrder'])->name('account.orders.download');
        Route::get('account/orders/{salesOrder}/invoice', [StoreAccountController::class, 'printInvoice'])->name('account.orders.invoice');
        Route::get('account/orders/{salesOrder}/invoice/download', [StoreAccountController::class, 'downloadInvoice'])->name('account.orders.invoice.download');
        Route::post('account/orders/{salesOrder}/reorder', [StoreAccountController::class, 'reorder'])->name('account.orders.reorder');
        Route::post('account/orders/{salesOrder}/save-list', [StoreListController::class, 'fromOrder'])->name('lists.from_order');
        Route::get('lists', [StoreListController::class, 'index'])->name('lists');
        Route::post('lists/from-cart', [StoreListController::class, 'fromCart'])->name('lists.from_cart');
        Route::get('lists/{savedList}', [StoreListController::class, 'show'])->whereNumber('savedList')->name('lists.show');
        Route::post('lists/{savedList}', [StoreListController::class, 'update'])->whereNumber('savedList')->name('lists.update');
        Route::post('lists/{savedList}/cart', [StoreListController::class, 'toCart'])->whereNumber('savedList')->name('lists.cart');
        Route::post('lists/{savedList}/delete', [StoreListController::class, 'destroy'])->whereNumber('savedList')->name('lists.delete');
        Route::match(['get', 'post'], 'account/licenses', [StoreAccountController::class, 'licenses'])->name('account.licenses');
        Route::get('account/licenses/{license}/file', [StoreAccountController::class, 'licenseFile'])->name('account.licenses.file');
        Route::match(['get', 'post'], 'account/profile', [StoreAccountController::class, 'profile'])->name('account.profile');
        Route::match(['get', 'post'], 'account/password', [StoreAccountController::class, 'password'])->name('account.password');
        Route::match(['get', 'post'], 'account/addresses', [StoreAccountController::class, 'addresses'])->name('account.addresses');
        Route::get('wishlist', [StoreAccountController::class, 'wishlist'])->name('wishlist');
        Route::post('wishlist', [StoreAccountController::class, 'toggleWishlist'])->name('wishlist.toggle');
        // Customer group login: order for another store of the group.
        Route::post('switch-store', [StoreAuthController::class, 'switchStore'])->name('switch_store');
    });
});

Route::post('logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Offline desktop app (SYNC_MODE=client) — docs/offline-desktop/README.md
|--------------------------------------------------------------------------
*/
if (config('sync.mode') === 'client') {
    Route::get('/desktop/setup', [DesktopSyncController::class, 'setup'])->name('desktop.setup');
    Route::post('/desktop/setup', [DesktopSyncController::class, 'storeSetup'])->name('desktop.setup.store');
    Route::get('/desktop/setup/progress', [DesktopSyncController::class, 'progress'])->name('desktop.setup.progress');
    Route::post('/desktop/setup/retry', [DesktopSyncController::class, 'retryDownload'])->name('desktop.setup.retry');
}

// Public item media (no auth) — <img> tags must load without a session cookie.
Route::get('media/{path}', [PublicMediaController::class, 'show'])
    ->where('path', '.*')
    ->name('media.show');

Route::middleware(['auth', 'feature'])->group(function () {
    Route::view('home', 'home')->name('home');
    Route::redirect('dashboard', '/home')->name('dashboard');

    Route::get('pos/tabs/open', [DocumentTabController::class, 'open'])->name('pos.tabs.open');
    Route::post('pos/tabs/remember', [DocumentTabController::class, 'remember'])->name('pos.tabs.remember');
    Route::post('pos/tabs/ensure', [DocumentTabController::class, 'ensure'])->name('pos.tabs.ensure');
    Route::post('pos/tabs/close-all', [DocumentTabController::class, 'closeAll'])->name('pos.tabs.close-all');
    Route::post('pos/tabs/{tab}/close', [DocumentTabController::class, 'close'])
        ->where('tab', '[0-9a-fA-F\-]{36}')
        ->name('pos.tabs.close');

    Route::get('exports/xlsx/{token}', [SpreadsheetDownloadController::class, 'show'])
        ->where('token', '[0-9a-fA-F\-]{36}')
        ->name('exports.xlsx');
    Route::get('team-chat/unread', [TeamChatNavController::class, 'unread'])->name('team-chat.unread');
    Route::get('team-chat/attachments/{attachment}', [TeamChatAttachmentController::class, 'show'])
        ->whereNumber('attachment')
        ->name('team-chat.attachment');
    Route::get('notify/web-orders', [WebOrderNotifyController::class, 'latest'])->name('notify.web-orders');
    Route::get('notify/my-sound', [PosUserSoundController::class, 'mine'])->name('notify.my-sound');
    Volt::route('team-chat', 'pages.team-chat.index')->name('team-chat.index');

    Volt::route('profile', 'pages.profile')->name('profile');

    // Lookups
    Volt::route('lookups', 'pages.lookups.index')->name('lookups.index');

    // Admin (company POS)
    Volt::route('admin/company-settings', 'pages.tobacco.company-settings')->name('admin.company-settings');
    Volt::route('admin/overselling-settings', 'pages.admin.overselling-settings')->name('admin.overselling-settings');
    Volt::route('admin/rtv-overselling-settings', 'pages.admin.rtv-overselling-settings')->name('admin.rtv-overselling-settings');
    Volt::route('admin/ecommerce-settings', 'pages.admin.ecommerce-settings')->name('admin.ecommerce-settings');
    Volt::route('admin/wholesale-applications', 'pages.admin.ecommerce-applications')->name('admin.ecommerce-applications');
    Route::get('admin/wholesale-applications/licenses/{license}', [EcommerceLicenseFileController::class, 'show'])->name('admin.ecommerce.license-file');
    Volt::route('admin/contact-messages', 'pages.admin.ecommerce-messages')->name('admin.ecommerce-messages');
    Volt::route('admin/store-promotions', 'pages.admin.ecommerce-promotions')->name('admin.ecommerce-promotions');
    Volt::route('admin/japsai', 'pages.admin.japsai')->name('admin.japsai');
    Route::redirect('tobacco/filing-settings', '/admin/company-settings');
    Volt::route('admin/users', 'pages.admin.users')->name('admin.users.index');
    Volt::route('admin/email-setup', 'pages.admin.email-setup')->name('admin.email-setup');
    Volt::route('admin/email-logs', 'pages.admin.email-logs')->name('admin.email-logs');
    Volt::route('admin/terminal', 'pages.admin.terminal')->name('admin.terminal');

    // Offline desktop devices (SYNC_MODE=server)
    if (config('sync.mode') === 'server') {
        Route::get('admin/desktop-devices', [SyncDeviceController::class, 'index'])->name('admin.desktop-devices');
        Route::post('admin/desktop-devices', [SyncDeviceController::class, 'store'])->name('admin.desktop-devices.store');
        Route::post('admin/desktop-devices/{node_no}/token', [SyncDeviceController::class, 'newToken'])
            ->whereNumber('node_no')
            ->name('admin.desktop-devices.token');
        Route::post('admin/desktop-devices/{node_no}/toggle', [SyncDeviceController::class, 'toggle'])
            ->whereNumber('node_no')
            ->name('admin.desktop-devices.toggle');
        Route::post('admin/desktop-devices/{node_no}', [SyncDeviceController::class, 'update'])
            ->whereNumber('node_no')
            ->name('admin.desktop-devices.update');
    }

    // Desktop sync status + receipt printer (SYNC_MODE=client)
    if (config('sync.mode') === 'client') {
        Route::get('/desktop/sync', [DesktopSyncController::class, 'status'])->name('desktop.status');
        Route::post('/desktop/sync', [DesktopSyncController::class, 'syncNow'])->name('desktop.sync_now');
        Route::post('/desktop/sync/conflicts', [DesktopSyncController::class, 'resolveConflicts'])->name('desktop.resolve_conflicts');
        Route::post('/desktop/sync/redownload', [DesktopSyncController::class, 'redownload'])->name('desktop.redownload');
        Route::get('/desktop/printer', [DesktopPrintController::class, 'index'])->name('desktop.printer');
        Route::post('/desktop/printer', [DesktopPrintController::class, 'store'])->name('desktop.printer.save');
        Route::post('/desktop/print', [DesktopPrintController::class, 'print'])->name('desktop.print');
    }

    // Purchasing / Suppliers
    Volt::route('purchasing/suppliers', 'pages.purchasing.suppliers.index')->name('purchasing.suppliers.index');
    Volt::route('purchasing/suppliers/create', 'pages.purchasing.suppliers.form')->name('purchasing.suppliers.create');
    Volt::route('purchasing/suppliers/{supplier}/edit', 'pages.purchasing.suppliers.form')->name('purchasing.suppliers.edit');

    Volt::route('purchasing/orders', 'pages.purchasing.orders.index')->name('purchasing.orders.index');
    Volt::route('purchasing/orders/create', 'pages.purchasing.orders.form')->name('purchasing.orders.create');
    Route::get('purchasing/orders/{purchaseOrder}/print', [DocumentPdfController::class, 'purchaseOrder'])
        ->name('purchasing.orders.print');
    Volt::route('purchasing/orders/{purchaseOrder}/edit', 'pages.purchasing.orders.form')->name('purchasing.orders.edit');
    Volt::route('purchasing/orders/{purchaseOrder}', 'pages.purchasing.orders.form')->name('purchasing.orders.show');
    Volt::route('purchasing/receivings', 'pages.purchasing.receivings.index')->name('purchasing.receivings.index');
    Route::get('purchasing/receivings/{receiving}/print', [DocumentPdfController::class, 'receiving'])
        ->name('purchasing.receivings.print');
    Volt::route('purchasing/receivings/{receiving}/edit', 'pages.purchasing.receivings.form')->name('purchasing.receivings.edit');
    Volt::route('purchasing/receivings/{receiving}', 'pages.purchasing.receivings.form')->name('purchasing.receivings.show');
    Volt::route('purchasing/rtv', 'pages.purchasing.rtv.index')->name('purchasing.rtv.index');
    Route::get('purchasing/rtv/{rtv}/print', [DocumentPdfController::class, 'rtv'])
        ->name('purchasing.rtv.print');

    // Inventory / Items
    Volt::route('inventory/items', 'pages.inventory.items.index')->name('inventory.items.index');
    Volt::route('inventory/items/create', 'pages.inventory.items.form')->name('inventory.items.create');
    Route::get('inventory/items/print', [DocumentPdfController::class, 'itemsList'])
        ->name('inventory.items.print');
    Route::post('inventory/items/media', [ItemMediaController::class, 'store'])->name('inventory.items.media');
    Volt::route('inventory/items/{item}/edit', 'pages.inventory.items.form')->name('inventory.items.edit');
    Volt::route('inventory/items/{item}', 'pages.inventory.items.form')->name('inventory.items.show');
    Volt::route('inventory/stock-counts', 'pages.inventory.stock-counts.index')->name('inventory.stock-counts.index');
    Volt::route('inventory/stock-counts/create', 'pages.inventory.stock-counts.form')->name('inventory.stock-counts.create');
    Volt::route('inventory/stock-counts/{stockCount}/edit', 'pages.inventory.stock-counts.form')->name('inventory.stock-counts.edit');
    Volt::route('inventory/bulk-pricing', 'pages.inventory.bulk-pricing')->name('inventory.bulk-pricing');

    // Sales
    Volt::route('sales/customers', 'pages.sales.customers.index')->name('sales.customers.index');
    Volt::route('sales/customers/create', 'pages.sales.customers.form')->name('sales.customers.create');
    // Customer groups (one login for an owner's stores). Must stay above sales/customers/{customer}.
    Volt::route('sales/customers/groups', 'pages.sales.customers.groups')->name('sales.customers.groups');
    Route::get('sales/customers/print', [DocumentPdfController::class, 'customersList'])
        ->name('sales.customers.print');
    Volt::route('sales/customers/{customer}/edit', 'pages.sales.customers.form')->name('sales.customers.edit');
    Volt::route('sales/customers/{customer}', 'pages.sales.customers.form')->name('sales.customers.show');
    Volt::route('sales/orders', 'pages.sales.orders.index')->name('sales.orders.index');
    Route::post('sales/orders/create/windows', [SalesOrderWindowController::class, 'open'])
        ->name('sales.orders.windows.open');
    Route::post('sales/orders/create/windows/{window}/close', [SalesOrderWindowController::class, 'close'])
        ->where('window', '[0-9a-fA-F\-]{36}')
        ->name('sales.orders.windows.close');
    Route::get('sales/orders/leave', [SalesOrderWindowController::class, 'leave'])
        ->name('sales.orders.leave');
    Volt::route('sales/orders/create', 'pages.sales.orders.form')->name('sales.orders.create');
    Route::get('sales/orders/{salesOrder}/print', [DocumentPdfController::class, 'salesOrder'])
        ->name('sales.orders.print');
    Route::get('sales/orders/{salesOrder}/invoice', [DocumentPdfController::class, 'salesOrderInvoice'])
        ->name('sales.orders.invoice');
    Route::get('sales/orders/{salesOrder}/pick-list', [DocumentPdfController::class, 'salesOrderPickList'])
        ->name('sales.orders.pick-list');
    Volt::route('sales/orders/{salesOrder}/edit', 'pages.sales.orders.form')->name('sales.orders.edit');
    Volt::route('sales/orders/{salesOrder}', 'pages.sales.orders.form')->name('sales.orders.show');
    Volt::route('sales/invoices', 'pages.sales.invoices.index')->name('sales.invoices.index');
    Route::get('sales/invoices/{invoice}/pdf', [DocumentPdfController::class, 'invoice'])
        ->name('sales.invoices.pdf');
    Route::get('sales/invoices/{invoice}/edi-invoice', [EdiInvoiceController::class, 'download'])
        ->name('sales.invoices.edi');
    Route::get('sales/invoices/{invoice}/pick-list', [DocumentPdfController::class, 'invoicePickList'])
        ->name('sales.invoices.pick-list');
    Route::post('sales/invoices/{invoice}/email', [DocumentPdfController::class, 'emailInvoice'])
        ->name('sales.invoices.email');
    Route::get('sales/invoices/{invoice}/payments/{payment}/receipt', PaymentReceiptController::class)
        ->name('sales.invoices.receipt');
    Volt::route('sales/payments', 'pages.sales.payments.index')->name('sales.payments.index');
    Volt::route('sales/transactions', 'pages.sales.payments.transactions')->name('sales.transactions.index');
    Volt::route('sales/credit-memos', 'pages.sales.credit-memos.index')->name('sales.credit-memos.index');
    Route::get('sales/credit-memos/{memo}/pdf', [DocumentPdfController::class, 'creditMemo'])
        ->name('sales.credit-memos.pdf');
    Route::post('sales/credit-memos/{memo}/email', [DocumentPdfController::class, 'emailCreditMemo'])
        ->name('sales.credit-memos.email');

    // Stamp inventory (Inventory menu) + MSA report (Reports menu)
    Volt::route('inventory/stamp-inventory', 'pages.tobacco.stamp-inventory')->name('inventory.stamp-inventory');
    Route::redirect('tobacco/stamp-inventory', '/inventory/stamp-inventory');
    Route::redirect('tobacco/filing', '/reports/msa');

    // Inquiries & Reports
    Volt::route('inquiries/stock-status', 'pages.inquiries.stock-status')->name('inquiries.stock-status');
    Volt::route('inquiries/item-velocity', 'pages.inquiries.item-velocity')->name('inquiries.item-velocity');

    // Reports catalog (Chief-style Report Criteria + print layout)
    Volt::route('reports/sales-by-customer', 'pages.reports.sales-by-customer')->name('reports.sales-by-customer');
    Volt::route('reports/sales-by-item', 'pages.reports.sales-by-item')->name('reports.sales-by-item');
    Volt::route('reports/sales-by-categories', 'pages.reports.sales-by-categories')->name('reports.sales-by-categories');
    Volt::route('reports/sales-by-totals', 'pages.reports.sales-by-totals')->name('reports.sales-by-totals');
    Volt::route('reports/sales-by-stick-count', 'pages.reports.sales-by-stick-count')->name('reports.sales-by-stick-count');
    Volt::route('reports/sales-by-manufacturer', 'pages.reports.sales-by-manufacturer')->name('reports.sales-by-manufacturer');
    Volt::route('reports/item-velocity', 'pages.reports.item-velocity')->name('reports.item-velocity');
    Volt::route('reports/purchases-by-stick-count', 'pages.reports.purchases-by-stick-count')->name('reports.purchases-by-stick-count');
    Volt::route('reports/purchases-by-item', 'pages.reports.purchases-by-item')->name('reports.purchases-by-item');
    Route::redirect('reports/sales', '/reports/sales-by-customer')->name('reports.sales');

    Volt::route('reports/price-list', 'pages.reports.price-list')->name('reports.price-list');
    Volt::route('reports/msa', 'pages.tobacco.filing')->name('reports.msa');
    Route::get('reports/msa/file', MsaSalesFileController::class)->name('reports.msa.file');
    Route::get('reports/price-list/print', [DocumentPdfController::class, 'priceList'])
        ->name('reports.price-list.print');

    // Employee time clock + attendance report (ported from JAPS POS)
    Volt::route('attendance/clock', 'pages.attendance.clock')->name('attendance.clock');
    Volt::route('attendance/report', 'pages.attendance.report')->name('attendance.report');

    // Delivery management (add-on; does not replace /sale/delivery)
    Volt::route('deliveries', 'pages.delivery.driver')->name('deliveries.driver');
    Volt::route('deliveries/assign', 'pages.delivery.assign')->name('deliveries.assign');
    Volt::route('deliveries/routes', 'pages.delivery.routes')->name('deliveries.routes');
    Volt::route('deliveries/routes/{deliveryRoute}', 'pages.delivery.route-show')->name('deliveries.routes.show');
    Volt::route('deliveries/history', 'pages.delivery.history')->name('deliveries.history');
    Volt::route('deliveries/men', 'pages.delivery.men')->name('deliveries.men');
    Route::redirect('deliveries/locations', '/admin/company-settings')->name('deliveries.locations');
    Volt::route('deliveries/areas', 'pages.delivery.areas')->name('deliveries.areas');
});

require __DIR__.'/auth.php';

Route::prefix('customer')->name('customer.')->group(function () {
    Route::get('/pwa/manifest.webmanifest', [CustomerPwaController::class, 'manifest'])->name('pwa.manifest');
    Route::get('/pwa/sw.js', [CustomerPwaController::class, 'serviceWorker'])->name('pwa.sw');
    Route::get('/pwa/offline', [CustomerPwaController::class, 'offline'])->name('pwa.offline');

    Route::get('/login', [CustomerAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [CustomerAuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [CustomerAuthController::class, 'logout'])->name('logout')->middleware('auth:customer');

    Route::middleware(['auth:customer', 'customer.app'])->group(function () {
        Route::get('/', [CustomerPortalController::class, 'home'])->name('home');
        Route::get('/account', [CustomerPortalController::class, 'account'])->name('account');
        Route::get('/profile', [CustomerPortalController::class, 'profile'])->name('profile');
        Route::post('/profile/password', [CustomerPortalController::class, 'updatePassword'])->name('profile.password');
        Route::post('/profile/location', [CustomerPortalController::class, 'updateLocation'])->name('profile.location');
        Route::get('/documents', [CustomerPortalController::class, 'documents'])->name('documents');
        Route::get('/documents/{invoice}/invoice', [CustomerPortalController::class, 'showInvoice'])->name('documents.invoice');
        Route::get('/price-check', [CustomerPortalController::class, 'priceCheck'])->name('price');
        Route::get('/orders', [CustomerPortalController::class, 'orders'])->name('orders');
        Route::get('/orders/create', [CustomerPortalController::class, 'create'])->name('orders.create');
        Route::post('/orders', [CustomerPortalController::class, 'store'])->name('orders.store');
        Route::get('/orders/{salesOrder}/invoice', [CustomerPortalController::class, 'downloadInvoice'])->name('orders.invoice');
        Route::get('/orders/{salesOrder}', [CustomerPortalController::class, 'show'])->name('orders.show');
        Route::get('/api/customers', [CustomerPortalController::class, 'searchCustomers'])->name('api.customers');
        Route::get('/api/customers/{customer}/shipping', [CustomerPortalController::class, 'customerShipping'])->name('api.customer_shipping');
        Route::get('/api/products', [CustomerPortalController::class, 'searchProducts'])->name('api.products');
        Route::get('/api/categories', [CustomerPortalController::class, 'categoriesTree'])->name('api.categories');
        Route::get('/api/parked-sales', [CustomerPortalController::class, 'parkedSales'])->name('api.parked_sales');
        Route::post('/api/price-alert-claim', [PriceAlertClaimController::class, 'claim'])->name('api.price_alert_claim');
    });
});

Route::prefix('sale')->name('sale.')->group(function () {
    Route::get('/pwa/manifest.webmanifest', [SalePwaController::class, 'manifest'])->name('pwa.manifest');
    Route::get('/pwa/sw.js', [SalePwaController::class, 'serviceWorker'])->name('pwa.sw');
    Route::get('/pwa/offline', [SalePwaController::class, 'offline'])->name('pwa.offline');

    Route::get('/login', [SaleAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [SaleAuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [SaleAuthController::class, 'logout'])->name('logout')->middleware('auth:sale');

    Route::middleware(['auth:sale', 'sale.app'])->group(function () {
        Route::get('/', [SalePortalController::class, 'home'])->name('home');
        Route::get('/orders', [SalePortalController::class, 'orders'])->name('orders');
        Route::get('/orders/create', [SalePortalController::class, 'create'])->name('orders.create');
        Route::post('/orders', [SalePortalController::class, 'store'])->name('orders.store');
        Route::get('/orders/{salesOrder}/edit', [SalePortalController::class, 'edit'])->name('orders.edit');
        Route::put('/orders/{salesOrder}', [SalePortalController::class, 'update'])->name('orders.update');
        Route::get('/orders/{salesOrder}/invoice', [SalePortalController::class, 'downloadInvoice'])->name('orders.invoice');
        Route::delete('/orders/{salesOrder}', [SalePortalController::class, 'destroy'])->name('orders.destroy');
        Route::get('/orders/{salesOrder}', [SalePortalController::class, 'show'])->name('orders.show');
        Route::get('/account', [SalePortalController::class, 'account'])->name('account');
        Route::post('/account/location', [SalePortalController::class, 'updateLocation'])->name('account.location');
        Route::post('/account/password', [SalePortalController::class, 'updatePassword'])->name('account.password');
        Route::get('/chat/unread', [SaleChatController::class, 'unread'])->name('chat.unread');
        Route::get('/chat/attachments/{attachment}', [TeamChatAttachmentController::class, 'show'])
            ->whereNumber('attachment')
            ->name('chat.attachment');
        Route::post('/chat/dm', [SaleChatController::class, 'dm'])->name('chat.dm');
        Route::post('/chat/{channel}/messages', [SaleChatController::class, 'send'])->name('chat.send')->whereNumber('channel');
        Route::get('/chat/{channel}/poll', [SaleChatController::class, 'poll'])->name('chat.poll')->whereNumber('channel');
        Route::get('/chat/{channel}/older', [SaleChatController::class, 'older'])->name('chat.older')->whereNumber('channel');
        Route::get('/chat/{channel?}', [SaleChatController::class, 'index'])->name('chat')->whereNumber('channel');
        Route::get('/delivery', [SalePortalController::class, 'delivery'])->name('delivery');
        Route::get('/products', [SalePortalController::class, 'products'])->name('products');
        Route::get('/customers', [SalePortalController::class, 'customers'])->name('customers');
        Route::get('/customers/create', [SalePortalController::class, 'createCustomer'])->name('customers.create');
        Route::post('/customers', [SalePortalController::class, 'storeCustomer'])->name('customers.store');
        Route::get('/api/customers', [SalePortalController::class, 'searchCustomers'])->name('api.customers');
        Route::get('/api/customers/{customer}/shipping', [SalePortalController::class, 'customerShipping'])->name('api.customer_shipping');
        Route::get('/api/products', [SalePortalController::class, 'searchProducts'])->name('api.products');
        Route::get('/api/parked-sales', [SaleParkedSaleController::class, 'index'])->name('api.parked_sales');
        Route::post('/api/parked-sales', [SaleParkedSaleController::class, 'store'])->name('api.parked_sales.store');
        Route::get('/api/parked-sales/{parkedSale}', [SaleParkedSaleController::class, 'show'])->name('api.parked_sales.show');
        Route::delete('/api/parked-sales/{parkedSale}', [SaleParkedSaleController::class, 'destroy'])->name('api.parked_sales.destroy');
        Route::get('/api/categories', [SalePortalController::class, 'categoriesTree'])->name('api.categories');
        Route::get('/api/last-purchases', [SalePortalController::class, 'lastPurchases'])->name('api.last_purchases');
        Route::get('/api/product-history', [SalePortalController::class, 'productOrderHistory'])->name('api.product_history');
        Route::get('/api/items', [SalePortalController::class, 'searchItems'])->name('api.items');
        Route::post('/api/price-alert-claim', [PriceAlertClaimController::class, 'claim'])->name('api.price_alert_claim');
    });
});

Route::prefix('delivery')->name('delivery.app.')->group(function () {
    Route::get('/pwa/manifest.webmanifest', [DeliveryPwaController::class, 'manifest'])->name('pwa.manifest');
    Route::get('/pwa/sw.js', [DeliveryPwaController::class, 'serviceWorker'])->name('pwa.sw');
    Route::get('/pwa/offline', [DeliveryPwaController::class, 'offline'])->name('pwa.offline');

    Route::get('/login', [DeliveryAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [DeliveryAuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [DeliveryAuthController::class, 'logout'])->name('logout')->middleware('auth:delivery');

    Route::middleware(['auth:delivery', 'delivery.app'])->group(function () {
        Route::get('/', [DeliveryAppController::class, 'home'])->name('home');
        Route::get('/route', [DeliveryAppController::class, 'route'])->name('route');
        Route::get('/assigned', [DeliveryAppController::class, 'assigned'])->name('assigned');
        Route::get('/all', [DeliveryAppController::class, 'all'])->name('all');
        Route::get('/delivered', [DeliveryAppController::class, 'history'])->name('history');
        Route::post('/start', [DeliveryAppController::class, 'start'])->name('start');
        Route::post('/stops/{stop}/arrived', [DeliveryAppController::class, 'arrived'])->name('arrived')->whereNumber('stop');
        Route::post('/stops/{stop}/delivered', [DeliveryAppController::class, 'delivered'])->name('delivered')->whereNumber('stop');
        Route::post('/stops/{stop}/failed', [DeliveryAppController::class, 'failed'])->name('failed')->whereNumber('stop');
        Route::post('/stops/{stop}/notes', [DeliveryAppController::class, 'notes'])->name('notes')->whereNumber('stop');
    });
});

// Ecommerce admin panel (/ecom/admin) — separate from the POS admin.
require __DIR__.'/ecom-admin.php';
