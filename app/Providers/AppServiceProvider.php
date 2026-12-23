<?php

namespace App\Providers;

use App\Services\CartService;
use App\Services\ShopSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CartService::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('pagination');
        foreach (['login' => 5, 'tracking' => 10] as $name => $limit) {
            RateLimiter::for($name, fn ($request) => Limit::perMinute($limit)->by($name.$request->ip())
                ->response(function ($request, $headers) {
                    $message = 'Bạn đã thử quá nhiều lần. Vui lòng thử lại sau một phút.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429, $headers)
                        : back()->withHeaders($headers)->with('error', $message)
                            ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']));
                }));
        }

        // Định dạng tiền VND: @vnd($amount) => 25.000đ
        Blade::directive('vnd', function ($expr) {
            return "<?php echo number_format((int) ($expr), 0, ',', '.') . 'đ'; ?>";
        });

        // Chia sẻ số lượng item trong giỏ hàng cho mọi view
        View::composer('*', function ($view) {
            $view->with('settings', app(ShopSettings::class));
            $view->with('cartCount', app(CartService::class)->count());
        });
    }
}
