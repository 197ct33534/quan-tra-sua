<?php

namespace App\Http\Middleware;

use App\Services\ShopSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SearchVisibility
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $public = $request->routeIs('home', 'menu', 'products.show', 'seo.*')
            && !$request->hasAny(['edit', 'q', 'sort', 'min_price', 'max_price'])
            && !$request->session()->has('theme')
            && !$request->attributes->get('empty_category');

        if (!$public || !app(ShopSettings::class)->indexable()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
