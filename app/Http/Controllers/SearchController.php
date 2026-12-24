<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\ShopSettings;
use Illuminate\Http\Response;

class SearchController extends Controller
{
    public function robots(ShopSettings $settings): Response
    {
        // Cho phép trình thu thập đọc noindex, kể cả khi đang chạy dữ liệu mẫu.
        $text = "User-agent: *\nAllow: /\n";
        if ($settings->indexable()) {
            $text .= 'Sitemap: '.route('seo.sitemap')."\n";
        }

        return response($text)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        $urls = [route('home'), route('menu')];
        foreach (Category::where('is_active', true)->whereHas('availableProducts')->pluck('slug') as $slug) {
            $urls[] = route('menu', ['category' => $slug]);
        }
        foreach (Product::available()->pluck('slug') as $slug) {
            $urls[] = route('products.show', $slug);
        }

        return response()->view('sitemap', compact('urls'))->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
