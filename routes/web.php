<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Super Admin Controllers
use App\Http\Controllers\SuperAdmin\SuperAdminAuthController;
use App\Http\Controllers\SuperAdmin\SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\SuperAdminStoreController;
use App\Http\Controllers\SuperAdmin\SuperAdminUserController;

// Store Backend Controllers
use App\Http\Controllers\StoreBackend\StoreBackendAuthController;
use App\Http\Controllers\StoreBackend\StoreBackendDashboardController;
use App\Http\Controllers\StoreBackend\StoreBackendMenuController;
use App\Http\Controllers\StoreBackend\StoreBackendCategoryController;
use App\Http\Controllers\StoreBackend\StoreBackendCampaignController;
use App\Http\Controllers\StoreBackend\StoreBackendOrderController;
use App\Http\Controllers\StoreBackend\StoreBackendKdsController;
use App\Http\Controllers\StoreBackend\StoreBackendNotificationController;
use App\Http\Controllers\StoreBackend\StoreBackendReportController;
use App\Http\Controllers\StoreBackend\StoreBackendSettingsController;
use App\Http\Controllers\StoreBackend\StoreBackendLoyaltyCustomerController;
use App\Http\Controllers\StoreBackend\StoreBackendLoyaltyPromoController;
use App\Http\Controllers\StoreBackend\StoreBackendCashierAccountController;
use App\Http\Controllers\StoreBackend\StoreBackendCashierPosController;

// Public Front Controller
use App\Http\Controllers\StoreFrontController;

// Legacy Admin Controllers (for /backend compatibility)
use App\Http\Controllers\Admin\AuthController as LegacyAuthController;
use App\Http\Controllers\Admin\DashboardController as LegacyDashboardController;
use App\Http\Controllers\Admin\StoreController as LegacyStoreController;
use App\Http\Controllers\Admin\CategoryController as LegacyCategoryController;
use App\Http\Controllers\Admin\MenuController as LegacyMenuController;
use App\Http\Controllers\Admin\CampaignController as LegacyCampaignController;
use App\Http\Controllers\Admin\OrderController as LegacyOrderController;
use App\Http\Controllers\Admin\KdsController as LegacyKdsController;
use App\Http\Controllers\Admin\ReportController as LegacyReportController;
use App\Http\Controllers\Admin\ApiDocsController as LegacyApiDocsController;

/*
|--------------------------------------------------------------------------
| 1. SUPER ADMIN PORTAL (/superadmin)
| Kredensial: Username: naufal_su | Password: naufal_super2020
|--------------------------------------------------------------------------
*/
Route::prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/login', [SuperAdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [SuperAdminAuthController::class, 'login'])->name('login.submit');
    Route::post('/logout', [SuperAdminAuthController::class, 'logout'])->name('logout');

    Route::middleware(['superadmin'])->group(function () {
        Route::get('/', [SuperAdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard.index');

        // Manage Stores (CRUD & URLs)
        Route::resource('stores', SuperAdminStoreController::class);

        // Manage Users per Toko
        Route::resource('users', SuperAdminUserController::class);

        // Fast switch to store backend
        Route::get('/switch-store/{store}', [SuperAdminDashboardController::class, 'switchToStore'])->name('switchStore');
    });
});

/*
|--------------------------------------------------------------------------
| 2. STORE BACKEND PER TOKO (/{store_slug}/backend)
| Mengelola data toko masing-masing (Menu, Kategori, PO, Order, KDS, Laporan, Setting)
|--------------------------------------------------------------------------
*/
Route::prefix('{store_slug}/backend')->name('store.backend.')->group(function () {
    Route::get('/login', [StoreBackendAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [StoreBackendAuthController::class, 'login'])->name('login.submit');
    Route::post('/logout', [StoreBackendAuthController::class, 'logout'])->name('logout');

    Route::middleware(['store.scope'])->group(function () {
        Route::get('/', [StoreBackendDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard', [StoreBackendDashboardController::class, 'index'])->name('dashboard.index');

        // Menus CRUD
        Route::resource('menus', StoreBackendMenuController::class);

        // Categories CRUD
        Route::resource('categories', StoreBackendCategoryController::class);

        // Campaigns Open PO CRUD
        Route::get('/campaigns/{campaign}/print', [StoreBackendCampaignController::class, 'printBill'])->name('campaigns.print');
        Route::resource('campaigns', StoreBackendCampaignController::class);

        // Orders Management
        Route::get('/orders', [StoreBackendOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [StoreBackendOrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/print', [StoreBackendOrderController::class, 'printBill'])->name('orders.print');
        Route::patch('/orders/{order}/status', [StoreBackendOrderController::class, 'updateStatus'])->name('orders.updateStatus');
        Route::post('/orders/{order}/cancel', [StoreBackendOrderController::class, 'cancelOrder'])->name('orders.cancel');
        Route::post('/orders/{order}/sync-mayar', [StoreBackendOrderController::class, 'syncMayarPayment'])->name('orders.syncMayar');
        Route::post('/orders/{order}/sync-midtrans', [StoreBackendOrderController::class, 'syncMidtransPayment'])->name('orders.syncMidtrans');
        Route::post('/orders/{order}/verify-payment', [StoreBackendOrderController::class, 'verifyPayment'])->name('orders.verifyPayment');
        Route::post('/orders/{order}/book-shipping', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'bookShipment'])->name('orders.bookShipping');
        Route::post('/orders/{order}/refresh-shipping', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'refreshShipment'])->name('orders.refreshShipping');
        Route::post('/orders/{order}/cancel-shipping', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'cancelShipment'])->name('orders.cancelShipping');
        Route::post('/orders/{order}/request-shipping-change', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'requestShippingChange'])->name('orders.requestShippingChange');

        // Kitchen Display System (KDS)
        Route::get('/kds', [StoreBackendKdsController::class, 'index'])->name('kds');

        // Notifikasi Realtime (OneSignal) - riwayat pesanan masuk & pembayaran
        Route::get('/notification', [StoreBackendNotificationController::class, 'index'])->name('notification');
        Route::get('/notification/feed', [StoreBackendNotificationController::class, 'feed'])->name('notification.feed');
        Route::post('/notification/read-all', [StoreBackendNotificationController::class, 'markAllRead'])->name('notification.readAll');
        Route::post('/notification/{notification}/read', [StoreBackendNotificationController::class, 'markRead'])->whereNumber('notification')->name('notification.read');

        // Reports
        Route::get('/reports', [StoreBackendReportController::class, 'index'])->name('reports');

        // Loyalty Customers Management
        Route::get('/loyalty-customers', [StoreBackendLoyaltyCustomerController::class, 'index'])->name('loyaltyCustomers.index');
        Route::get('/loyalty-customers/{customer}', [StoreBackendLoyaltyCustomerController::class, 'show'])->name('loyaltyCustomers.show');
        Route::post('/loyalty-customers/{customer}/adjust-points', [StoreBackendLoyaltyCustomerController::class, 'adjustPoints'])->name('loyaltyCustomers.adjustPoints');

        // Loyalty Promos Management
        Route::resource('loyalty-promos', StoreBackendLoyaltyPromoController::class)->names('loyaltyPromos');

        // Manajemen Akun Kasir per Toko (khusus Admin Toko / Super Admin)
        Route::get('/cashiers', [StoreBackendCashierAccountController::class, 'index'])->name('cashiers.index');
        Route::post('/cashiers', [StoreBackendCashierAccountController::class, 'store'])->name('cashiers.store');
        Route::put('/cashiers/{cashier}', [StoreBackendCashierAccountController::class, 'update'])->name('cashiers.update');
        Route::patch('/cashiers/{cashier}/toggle', [StoreBackendCashierAccountController::class, 'toggle'])->name('cashiers.toggle');
        Route::delete('/cashiers/{cashier}', [StoreBackendCashierAccountController::class, 'destroy'])->name('cashiers.destroy');

        // Store Profile, QRIS & Payment Gateway Settings
        Route::get('/settings', [StoreBackendSettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [StoreBackendSettingsController::class, 'update'])->name('settings.update');
        Route::get('/settings/branch-qr', [StoreBackendSettingsController::class, 'branchQr'])->name('settings.branchQr');
        Route::get('/settings/branch-qr/print', [StoreBackendSettingsController::class, 'branchQrPrint'])->name('settings.branchQrPrint');
        Route::post('/settings/test-mayar', [StoreBackendSettingsController::class, 'testMayar'])->name('settings.testMayar');
        Route::post('/settings/test-midtrans', [StoreBackendSettingsController::class, 'testMidtrans'])->name('settings.testMidtrans');
        Route::post('/settings/test-midtrans-transaction', [StoreBackendSettingsController::class, 'testMidtransTransaction'])->name('settings.testMidtransTransaction');
        Route::post('/settings/test-midtrans-status', [StoreBackendSettingsController::class, 'testMidtransStatus'])->name('settings.testMidtransStatus');
        Route::post('/settings/simulate-shipping', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'simulate'])->name('settings.simulateShipping');
        Route::get('/settings/kiriminaja-info', [\App\Http\Controllers\StoreBackend\StoreBackendShippingController::class, 'accountInfo'])->name('settings.kiriminajaInfo');
    });

    // Mode Kasir (POS & KDS ringkas) — dapat diakses oleh Akun Kasir cabang & Admin Toko cabang
    Route::middleware(['store.cashier'])->prefix('cashier')->name('cashier.')->group(function () {
        Route::get('/', [StoreBackendCashierPosController::class, 'index'])->name('pos');
        Route::get('/menus', [StoreBackendCashierPosController::class, 'menus'])->name('menus');
        Route::post('/orders', [StoreBackendCashierPosController::class, 'createOrder'])->name('orders.store');
        Route::get('/orders/recent', [StoreBackendCashierPosController::class, 'recentOrders'])->name('orders.recent');
        Route::post('/orders/{order}/mark-paid', [StoreBackendCashierPosController::class, 'markPaid'])->name('orders.markPaid');
        Route::post('/orders/{order}/sync-midtrans', [StoreBackendCashierPosController::class, 'syncMidtrans'])->name('orders.syncMidtrans');
        Route::get('/kds', [StoreBackendCashierPosController::class, 'kdsQueue'])->name('kds');
        Route::patch('/kds/{order}/status', [StoreBackendCashierPosController::class, 'updateKdsStatus'])->name('kds.status');
    });
});

/*
|--------------------------------------------------------------------------
| 3. LEGACY / GLOBAL BACKEND ROUTES (/backend)
|--------------------------------------------------------------------------
*/
Route::prefix('backend')->name('admin.')->group(function () {
    Route::get('/login', [LegacyAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LegacyAuthController::class, 'login'])->name('login.submit');
    Route::post('/logout', [LegacyAuthController::class, 'logout'])->name('logout');

    Route::middleware('auth')->group(function () {
        Route::get('/', function () {
            if (auth()->check() && auth()->user()->isSuperAdmin()) {
                return redirect()->route('superadmin.dashboard');
            }
            if (auth()->check() && auth()->user()->isCashier() && auth()->user()->store) {
                return redirect()->route('store.backend.cashier.pos', auth()->user()->store->slug);
            }
            if (auth()->check() && auth()->user()->store) {
                return redirect()->route('store.backend.dashboard', auth()->user()->store->slug);
            }
            return redirect()->route('admin.dashboard');
        });

        Route::get('/dashboard', [LegacyDashboardController::class, 'index'])->name('dashboard');
        Route::resource('stores', LegacyStoreController::class);
        Route::resource('categories', LegacyCategoryController::class);
        Route::resource('menus', LegacyMenuController::class);
        Route::get('/campaigns/{campaign}/print', [LegacyCampaignController::class, 'printBill'])->name('campaigns.print');
        Route::resource('campaigns', LegacyCampaignController::class);
        Route::get('/orders', [LegacyOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [LegacyOrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/print', [LegacyOrderController::class, 'printBill'])->name('orders.print');
        Route::patch('/orders/{order}/status', [LegacyOrderController::class, 'updateStatus'])->name('orders.updateStatus');
        Route::get('/kds', [LegacyKdsController::class, 'index'])->name('kds');
        Route::get('/reports', [LegacyReportController::class, 'index'])->name('reports');
        Route::get('/api-docs', [LegacyApiDocsController::class, 'index'])->name('apiDocs');
    });
});

Route::get('/admin', function () {
    return redirect('/superadmin');
});

Route::get('/admin/{any}', function ($any) {
    return redirect('/backend/' . $any);
})->where('any', '.*');

Route::get('/kds', function () {
    return redirect()->route('admin.kds');
})->name('kds.fullscreen');

// Pintu masuk /notification -> halaman notifikasi toko milik admin yang sedang login
Route::get('/notification', function () {
    $user = \Illuminate\Support\Facades\Auth::guard('web')->user();

    if ($user && $user->isStoreAdmin() && $user->store) {
        return redirect()->route('store.backend.notification', $user->store->slug);
    }

    if ($user && $user->isSuperAdmin()) {
        return redirect()->route('superadmin.dashboard')
            ->with('warning', 'Pilih toko terlebih dahulu untuk melihat notifikasi pesanan.');
    }

    return redirect('/backend/login')->with('warning', 'Silakan login sebagai admin toko untuk melihat notifikasi.');
})->name('notification.entry');

/*
|--------------------------------------------------------------------------
| 4. PUBLIC FRONTEND ROUTES (INERTIA VUE 3)
|--------------------------------------------------------------------------
*/

// Root URL (/) - Directory / Looping Per Toko
Route::get('/', [StoreFrontController::class, 'directory'])->name('home');

Route::get('/stores', function () {
    return redirect()->route('home');
})->name('stores');

Route::get('/campaign/{token}', function ($token) {
    return Inertia::render('Campaign', [
        'token' => $token,
    ]);
})->name('campaign');

Route::get('/po/{token}', function ($token) {
    return redirect()->route('campaign', ['token' => $token]);
});

Route::get('/trace/{orderNumber?}', function ($orderNumber = null) {
    return Inertia::render('Trace', [
        'orderNumber' => $orderNumber ?? '',
    ]);
})->name('trace');

// Public POS Print Order Bill
Route::get('/orders/{order_number}/print', [StoreFrontController::class, 'printOrderBill'])->name('orders.publicPrint');

// Customer Account Activation Link
Route::get('/customer/activate/{token}', [\App\Http\Controllers\CustomerAuthController::class, 'activate'])->name('customer.activate');

// Google OAuth 2.0 Login / Register Pelanggan Setia
Route::get('/auth/google', [\App\Http\Controllers\GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [\App\Http\Controllers\GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Customer Loyalty Profile Page (Frontend)
Route::get('/customer/profile', [\App\Http\Controllers\CustomerAuthController::class, 'profileView'])->name('customer.profile');
Route::get('/loyalty/claim/{token}', [\App\Http\Controllers\CustomerAuthController::class, 'claimPointQr'])->name('loyalty.claimQr');
Route::get('/loyalty', function () {
    return redirect()->route('customer.profile');
});
Route::get('/loyalty/profile', function () {
    return redirect()->route('customer.profile');
});

// Payment Gateway Callback / Popup Auto-Close
Route::get('/payment/mayar/return', [\App\Http\Controllers\PaymentReturnController::class, 'handle'])->name('payment.mayar.return');
Route::get('/payment/midtrans/return', [\App\Http\Controllers\PaymentReturnController::class, 'handle'])->name('payment.midtrans.return');

// Midtrans Webhook & Notification Aliases (accepts GET/POST on web paths)
Route::match(['get', 'post'], '/payment/midtrans/notification/{store_slug?}', [\App\Http\Controllers\Api\MidtransWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/payment/midtrans/webhook/{store_slug?}', [\App\Http\Controllers\Api\MidtransWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/midtrans/notification/{store_slug?}', [\App\Http\Controllers\Api\MidtransWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/api/payment/midtrans/notification/{store_slug?}', [\App\Http\Controllers\Api\MidtransWebhookController::class, 'handle']);

// Mayar Webhook & Callback Aliases (accepts GET/POST on web paths)
Route::match(['get', 'post'], '/payment/mayar/webhook/{store_slug?}', [\App\Http\Controllers\Api\MayarWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/payment/mayar/callback/{store_slug?}', [\App\Http\Controllers\Api\MayarWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/api/payment/mayar/webhook/{store_slug?}', [\App\Http\Controllers\Api\MayarWebhookController::class, 'handle']);

// 5. Store Frontend Landing Page (base_url/{nama_toko})
// Menampilkan seluruh data yang terikat ke toko tersebut
Route::get('/{store_slug}', [StoreFrontController::class, 'show'])
    ->name('store.front')
    ->where('store_slug', '^(?!superadmin|backend|admin|api|campaign|po|trace|stores|storage|build|favicon|customer|payment|loyalty|orders|notification|auth).*$');
