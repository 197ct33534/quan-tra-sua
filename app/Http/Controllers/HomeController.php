<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $featured = Product::bestSellers();
        if ($featured->isEmpty()) {
            $featured = Product::available()->where('is_featured', true)->orderBy('sort_order')->limit(8)->get();
        }

        $featured->load('sizes', 'category');
        $byCategory = Category::where('is_active', true)
            ->with(['availableProducts' => fn ($q) => $q->with('sizes')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();
        // Gắn sẵn danh mục để trang chủ không truy vấn lại theo từng món.
        $byCategory->each(fn ($category) => $category->availableProducts->each->setRelation('category', $category));

        return view('home', compact('featured', 'byCategory'));
    }
}
