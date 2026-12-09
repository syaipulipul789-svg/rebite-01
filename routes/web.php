<?php

use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\Api\RentalSessionController;
use App\Http\Controllers\Api\UnitController as ApiUnitController;
use App\Http\Controllers\CustomerBookingController;
use App\Http\Controllers\CustomerDisplayController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\CustomerRentalRequestController;
use App\Http\Controllers\GoogleAuthenticationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\OwnerDashboardController;
use App\Http\Controllers\Owner\ProductMasterController;
use App\Http\Controllers\Owner\RatePackageController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Controllers\Owner\UnitMasterController;
use App\Http\Controllers\Owner\UserController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PosRentalRequestController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\TableOrderController;
use App\Http\Controllers\UnitGridController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
| Tampilan Pelanggan (Public View) tanpa login: landing page di `/` dan live
| monitor layar TV di `/display`. Untuk user yang sudah login, `index()` tetap
| mengalihkan ke halaman internal sesuai role (Owner -> dashboard, kasir ->
| grid unit / gatekeeper shift, pelanggan -> dashboard booking).
*/
Route::get('/', [CustomerDisplayController::class, 'index'])->name('customer.home');
Route::get('/display', [CustomerDisplayController::class, 'liveDisplay'])->name('customer.display');
Route::get('/display/data', [CustomerDisplayController::class, 'displayData'])->name('customer.display.data');

// Cek status booking dari perangkat mana pun (butuh kode + nomor WhatsApp).
Route::get('/cek-status', [CustomerDisplayController::class, 'checkStatus'])->name('booking.check');
Route::post('/cek-status', [CustomerDisplayController::class, 'searchStatus'])
    ->middleware('throttle:10,1')
    ->name('booking.check.search');

/*
|--------------------------------------------------------------------------
| Google Authentication (login, daftar, dan menghubungkan Google ke akun)
|--------------------------------------------------------------------------
| Login & pendaftaran baru bersifat publik. Menghubungkan Google ke akun yang
| sudah login butuh auth + password saat ini sebagai konfirmasi.
*/
Route::get('/auth/google/redirect', [GoogleAuthenticationController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->name('google.callback');
Route::get('/auth/google/register', [GoogleAuthenticationController::class, 'registerForm'])->name('google.register');
Route::post('/auth/google/register', [GoogleAuthenticationController::class, 'register'])->name('google.register.store');
Route::post('/auth/google/link', [GoogleAuthenticationController::class, 'link'])
    ->middleware('auth')
    ->name('google.link');

/*
|--------------------------------------------------------------------------
| Pengaturan akun — semua role yang sudah login
|--------------------------------------------------------------------------
| Pergantian password sendiri memakai route Fortify `user-password.update`.
*/
Route::get('/settings', [AccountSettingsController::class, 'index'])
    ->middleware('auth')
    ->name('account.settings');

/*
|--------------------------------------------------------------------------
| PELANGGAN — wajib login (akun CustomerArea, daftar lewat nomor WhatsApp)
|--------------------------------------------------------------------------
| Nama dan nomor WhatsApp diambil dari akun, jadi kasir selalu punya kontak
| yang bisa dihubungi. Booking yang dibuat langsung mengunci slot jamnya
| supaya pelanggan lain tidak bisa memesan jam yang sama.
*/
Route::middleware(['auth', 'role.customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/', [CustomerBookingController::class, 'index'])->name('dashboard');

    Route::post('/bookings', [CustomerBookingController::class, 'store'])
        ->middleware('throttle:12,1')
        ->name('bookings.store');

    Route::get('/bookings/status', [CustomerBookingController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('bookings.status');

    // Permintaan sewa unit sesuai jadwal yang diinginkan pelanggan. Formulir
    // dan riwayatnya berada di dashboard ("Pilih Unit & Jadwal"), jadi hanya
    // endpoint pengirimannya yang dipakai (dukung JSON dari modal Alpine).
    Route::post('/rentals', [CustomerRentalRequestController::class, 'store'])
        ->middleware('throttle:12,1')
        ->name('rentals.store');
});

/*
|--------------------------------------------------------------------------
| Pemesanan menu via barcode — PUBLIK (tanpa auth)
|--------------------------------------------------------------------------
| Pelanggan memindai barcode produk dengan kamera HP di halaman `/order`.
| Pesanan diidentifikasi lewat `orders.token` yang disimpan di session browser;
| endpoint di bawah menolak token yang bukan milik session tersebut.
*/
Route::prefix('order')->name('customer.order.')->group(function () {
    Route::get('/', [CustomerOrderController::class, 'index'])->name('index');
    Route::post('/', [CustomerOrderController::class, 'store'])->name('store');

    Route::get('/{token}', [CustomerOrderController::class, 'show'])->name('show');
    Route::post('/{token}/scan', [CustomerOrderController::class, 'scan'])->name('scan');
    Route::post('/{token}/place', [CustomerOrderController::class, 'place'])->name('place');
    Route::patch('/{token}/items/{item}', [CustomerOrderController::class, 'updateItem'])->name('items.update');
    Route::delete('/{token}/items/{item}', [CustomerOrderController::class, 'destroyItem'])->name('items.destroy');
});

/*
|--------------------------------------------------------------------------
| Pemesanan mandiri via QR meja — PUBLIK (tanpa auth)
|--------------------------------------------------------------------------
| Pelanggan memindai QR yang ditempel di meja (`/m/KODE-UNIT`) untuk membuka
| menu unit yang sedang bermain. Menu hanya aktif kalau unit punya sesi
| berjalan; pelacakan pesanan memakai token acak di URL.
*/
Route::prefix('m')->name('table.order.')->group(function () {
    Route::get('/{unit_code}', [TableOrderController::class, 'show'])->name('show');

    Route::post('/{unit_code}', [TableOrderController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('store');

    Route::get('/{unit_code}/{token}', [TableOrderController::class, 'tracking'])->name('tracking');

    Route::get('/{unit_code}/{token}/status', [TableOrderController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('status');
});

/*
|--------------------------------------------------------------------------
| Authenticated — KASIR (dan Owner untuk halaman grid)
| Middleware `shift.active` mengunci Grid Unit / POS / Rekonsiliasi sampai
| kasir menginput Modal Awal Kas.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::get('/pos/rental-requests/pending-count', [PosRentalRequestController::class, 'pendingCount'])
        ->name('pos.rental-requests.pending-count');

    // Gatekeeper shift
    Route::get('/shift/start', [ShiftController::class, 'start'])->name('shift.start');
    Route::post('/shift/start', [ShiftController::class, 'store'])->name('shift.start.store');

    // Halaman yang WAJIB punya shift aktif
    Route::middleware('shift.active')->group(function () {
        // Grid Monitoring Unit real-time
        Route::get('/dashboard/units', [UnitGridController::class, 'index'])->name('units.index');

        // Kasir / POS Billing
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::get('/pos/{session}/receipt', [PosController::class, 'receipt'])->name('pos.receipt');

        // Daftar Booking reservasi online
        Route::get('/pos/bookings', [PosController::class, 'bookings'])->name('pos.bookings');
        Route::get('/pos/bookings/pending-count', [PosController::class, 'pendingBookingsCount'])->name('pos.bookings.pending-count');
        Route::post('/pos/bookings/{booking}/confirm', [PosController::class, 'confirmBooking'])->name('pos.bookings.confirm');
        Route::post('/pos/bookings/{booking}/cancel', [PosController::class, 'cancelBooking'])->name('pos.bookings.cancel');
        Route::post('/pos/bookings/{booking}/complete', [PosController::class, 'completeBooking'])->name('pos.bookings.complete');

        // Permintaan sewa dari pelanggan (mirip booking: perlu konfirmasi kasir)
        Route::get('/pos/rental-requests', [PosRentalRequestController::class, 'index'])->name('pos.rental-requests.index');
        Route::post('/pos/rental-requests/{rentalRequest}/confirm', [PosRentalRequestController::class, 'confirm'])->name('pos.rental-requests.confirm');
        Route::post('/pos/rental-requests/{rentalRequest}/cancel', [PosRentalRequestController::class, 'cancel'])->name('pos.rental-requests.cancel');
        Route::post('/pos/rental-requests/{rentalRequest}/complete', [PosRentalRequestController::class, 'complete'])->name('pos.rental-requests.complete');

        // Pesanan menu hasil scan barcode pelanggan
        Route::get('/pos/orders', [PosController::class, 'orders'])->name('pos.orders');
        Route::post('/pos/orders/{order}/settle', [PosController::class, 'settleOrder'])->name('pos.orders.settle');
        Route::post('/pos/orders/{order}/serve', [PosController::class, 'serveOrder'])->name('pos.orders.serve');
        Route::post('/pos/orders/{order}/cancel', [PosController::class, 'cancelOrder'])->name('pos.orders.cancel');

        // Rekonsiliasi akhir shift
        Route::get('/shift/end', [ShiftController::class, 'end'])->name('shift.end');
        Route::post('/shift/end', [ShiftController::class, 'close'])->name('shift.end.store');
    });

    Route::get('/shift/{shift}/summary', [ShiftController::class, 'summary'])->name('shift.summary');

    // Fallback berdasar role
    Route::get('/dashboard', function () {
        $user = auth()->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        return redirect()->route($user->landingRoute());
    })->name('dashboard');
});

/*
|--------------------------------------------------------------------------
| JSON API — consumed by Alpine.js di halaman grid unit & POS
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'shift.active'])->prefix('api')->name('api.')->group(function () {
    Route::get('/units', [ApiUnitController::class, 'index'])->name('units.index');
    Route::get('/units/{unit}', [ApiUnitController::class, 'show'])->name('units.show');
    Route::get('/units/{unit}/meta', [ApiUnitController::class, 'meta'])->name('units.meta');

    Route::post('/sessions', [RentalSessionController::class, 'store'])->name('sessions.store');
    Route::get('/sessions/{rentalSession}', [RentalSessionController::class, 'show'])->name('sessions.show');
    Route::post('/sessions/{rentalSession}/extend', [RentalSessionController::class, 'extend'])->name('sessions.extend');
    Route::post('/sessions/{rentalSession}/items', [RentalSessionController::class, 'storeItem'])->name('sessions.items.store');
    Route::post('/sessions/{rentalSession}/complete', [RentalSessionController::class, 'complete'])->name('sessions.complete');
    Route::post('/sessions/{rentalSession}/cancel', [RentalSessionController::class, 'cancel'])->name('sessions.cancel');

    // Aksi dapur untuk pesanan QR meja dari drawer grid unit.
    Route::post('/orders/{order}/serve', [RentalSessionController::class, 'serveOrder'])->name('orders.serve');
    Route::post('/orders/{order}/cancel', [RentalSessionController::class, 'cancelOrder'])->name('orders.cancel');
});

/*
|--------------------------------------------------------------------------
| OWNER — dashboard analitik, laporan, audit log, CRUD master
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role.owner'])->prefix('owner')->name('owner.')->group(function () {
    Route::get('/dashboard', [OwnerDashboardController::class, 'index'])->name('dashboard');

    // Laporan keuangan
    Route::get('/reports', [ReportController::class, 'index'])->name('reports');
    Route::get('/audit-log', [ReportController::class, 'auditLog'])->name('audit-log');

    // Master Unit
    // `units/qr` WAJIB didaftarkan sebelum resource route, kalau tidak akan
    // tertangkap wildcard `units/{unit}` dan mencari unit berkode "qr".
    Route::get('units/qr', [UnitMasterController::class, 'qrSheet'])->name('units.qr');
    Route::resource('units', UnitMasterController::class)->except('show');
    Route::patch('units/{unit}/status', [UnitMasterController::class, 'toggleStatus'])->name('units.status');

    // Master Tarif Paket
    Route::resource('rate-packages', RatePackageController::class)->except('show');

    // Master Produk F&B
    // `products/labels` WAJIB didaftarkan sebelum resource route, kalau
    // tidak akan tertangkap wildcard `products/{product}` dan 404.
    Route::get('products/labels', [ProductMasterController::class, 'labels'])->name('products.labels');
    Route::resource('products', ProductMasterController::class)->except('show');
    Route::patch('products/{product}/stock', [ProductMasterController::class, 'adjustStock'])->name('products.stock');

    // Manajemen user kasir
    Route::resource('users', UserController::class)->except('show');
});
