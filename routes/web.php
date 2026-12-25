<?php

use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MenuTemplateApplyController;
use App\Http\Controllers\Admin\MenuTemplateController;
use App\Http\Controllers\Admin\OptionGroupController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OwnOptionController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\TrackOrderController;
use Illuminate\Support\Facades\Route;

// ---------------- Public / Storefront ----------------
Route::get('/robots.txt', [SearchController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SearchController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/menu', [MenuController::class, 'index'])->name('menu');
Route::get('/giao-dien', [ThemeController::class, 'index'])->name('themes.index');
Route::get('/giao-dien/hien-tai', [ThemeController::class, 'current'])->withoutMiddleware('web')->name('themes.current');
Route::get('/giao-dien/{theme}', [ThemeController::class, 'preview'])->name('themes.preview');
Route::get('/san-pham/{slug}', [ProductController::class, 'show'])->name('products.show');

// Giỏ hàng
Route::get('/gio-hang', [CartController::class, 'index'])->name('cart.index');
Route::post('/gio-hang/them', [CartController::class, 'add'])->name('cart.add');
Route::post('/gio-hang/cap-nhat', [CartController::class, 'update'])->name('cart.update');
Route::post('/gio-hang/ghi-chu', [CartController::class, 'updateNote'])->name('cart.note');
Route::post('/gio-hang/xoa', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/gio-hang/ma-giam-gia', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('/gio-hang/ma-giam-gia', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');

Route::get('/thanh-toan', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/thanh-toan', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/dat-hang/thanh-cong', [CheckoutController::class, 'success'])->name('checkout.success');

Route::get('/track-order', [TrackOrderController::class, 'create'])->name('track.form');
Route::post('/track-order', [TrackOrderController::class, 'store'])->middleware('throttle:tracking')->name('track.store');
Route::get('/track-order/ket-qua', [TrackOrderController::class, 'result'])->name('track.result');
Route::post('/track-order/huy', [TrackOrderController::class, 'cancel'])->middleware('throttle:tracking')->name('track.cancel');

// ---------------- Auth ----------------
Route::middleware('guest')->group(function () {
    Route::get('/dang-ky', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/dang-ky', [AuthController::class, 'register']);
    Route::get('/dang-nhap', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/dang-nhap', [AuthController::class, 'login'])->middleware('throttle:login');
});
Route::post('/dang-xuat', [AuthController::class, 'logout'])->name('logout');

// ---------------- Cần đăng nhập (khách hàng) ----------------
Route::middleware('auth')->group(function () {
    Route::view('/tai-khoan', 'profile')->name('profile.edit');
    Route::put('/tai-khoan', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/tai-khoan/mat-khau', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/don-hang/{code}/dat-lai', [OrderController::class, 'reorder'])->name('orders.reorder');
    Route::get('/don-hang', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/don-hang/{code}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/don-hang/{code}/huy', [OrderController::class, 'cancel'])->name('orders.cancel');
});

// ---------------- Vận hành quán (admin + staff) ----------------
Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/orders/check-new', [AdminOrderController::class, 'checkNew'])->name('orders.check');
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}/labels', [AdminOrderController::class, 'labels'])->name('orders.labels');
    Route::put('/orders/{order}/payment', [AdminOrderController::class, 'payment'])->name('orders.payment');
    Route::get('/orders/{order}/print', [AdminOrderController::class, 'print'])->name('orders.print');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order}', [AdminOrderController::class, 'update'])->name('orders.update');

    Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
    Route::post('/products/{product}/availability', [AdminProductController::class, 'availability'])->name('products.availability');
    Route::get('/option-groups', [OptionGroupController::class, 'index'])->name('option-groups.index');
    Route::post('/options/{option}/availability', [OptionGroupController::class, 'availability'])->name('options.availability');
    Route::get('/own-options', [OwnOptionController::class, 'show'])->name('own-options.show');
    Route::put('/own-options', [OwnOptionController::class, 'update'])->name('own-options.update');
    Route::get('/toppings', fn () => redirect()->route('admin.option-groups.index', status: 301));

    Route::middleware('admin')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::put('settings/theme', [SettingController::class, 'update'])->name('settings.theme');
        Route::resource('coupons', CouponController::class)->except('show');
        Route::post('coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('coupons.toggle');
        Route::resource('categories', AdminCategoryController::class)->except('show');
        Route::resource('products', AdminProductController::class)->except(['index', 'show']);
        Route::resource('option-groups', OptionGroupController::class)->except(['index', 'show']);
        Route::post('label-preview', [OptionGroupController::class, 'labelPreview'])->name('label-preview');
        Route::get('menu-templates', [MenuTemplateController::class, 'index'])->name('menu-templates.index');
        Route::get('menu-templates/{key}', [MenuTemplateController::class, 'show'])->name('menu-templates.show');
        Route::match(['get', 'post'], 'menu-templates/{key}/preview', [MenuTemplateController::class, 'preview'])->name('menu-templates.preview');
        Route::post('menu-templates/{key}', [MenuTemplateApplyController::class, 'store'])->name('menu-templates.store');
        Route::post('menu-templates-open', [MenuTemplateApplyController::class, 'open'])->name('menu-templates.open');
    });
});
