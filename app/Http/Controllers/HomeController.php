<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $byCategory = Category::where('is_active', true)
            ->with(['availableProducts' => fn ($q) => $q->chaperone('category')->with('optionGroups.options')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        // Dùng lại món, danh mục và nhóm lựa chọn đã tải, chỉ lấy số phần bán được từ bảng đơn.
        $products = $byCategory->flatMap->availableProducts->keyBy('id');
        $featured = new Collection;
        foreach (Product::bestSellerQuery()->pluck('sales.sold', 'products.id') as $id => $sold) {
            if ($product = $products->get($id)) {
                $product->sold = $sold;
                $featured->push($product);
            }
        }
        if ($featured->isEmpty()) {
            $featured = new Collection($products->where('is_featured', true)->sortBy('sort_order')->take(8)->values());
        }

        return view('home', compact('featured', 'byCategory'));
    }
}
