<?php

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\TrackWrites::class);
        $middleware->web(append: [\App\Http\Middleware\SearchVisibility::class]);
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'staff' => \App\Http\Middleware\StaffMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Chờ khóa phiên quá lâu. Phiên chưa mở nên không dùng được back()->with().
        $exceptions->render(function (LockTimeoutException $e, Request $request) {
            $message = 'Quán đang xử lý thao tác trước của bạn. Bạn thử lại sau vài giây nhé.';

            $referer = (string) $request->headers->get('referer');
            $back = str_starts_with($referer, url('/').'/') ? $referer : route('cart.index');

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : response()->view('errors.minimal', [
                    'title' => 'Bạn chờ chút nhé',
                    'message' => $message,
                    'href' => $request->isMethod('GET') ? $request->fullUrl() : $back,
                    'link' => 'Thử lại',
                ], 409);
        });
    })->create();
