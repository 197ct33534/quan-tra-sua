<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(Request $request): View
    {
        // Tab chỉ theo món đang bán, không theo từ khóa hay khoảng giá.
        $categories = Category::where('is_active', true)
            ->whereHas('availableProducts')
            ->orderBy('sort_order')
            ->get();

        $query = Product::where('is_available', true)->with('optionGroups.options');

        $activeCategory = null;
        if ($request->filled('category')) {
            $activeCategory = $categories->firstWhere('slug', $request->category);
        }
        $query->whereIn('category_id', $activeCategory ? [$activeCategory->id] : $categories->modelKeys());

        if ($request->filled('q')) {
            $query->search($request->string('q')->toString());
        }

        // Khoảng giá tính theo nghìn đồng.
        if ($request->filled('min_price')) {
            $query->where('price', '>=', $request->integer('min_price') * 1000);
        }
        if ($request->filled('max_price')) {
            $query->where('price', '<=', $request->integer('max_price') * 1000);
        }

        $sort = $request->string('sort')->toString();
        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'newest' => $query->latest(),
            default => $sort = 'default',
        };

        $byCategory = $query->orderBy('sort_order')->orderBy('id')->get()->groupBy('category_id');
        $groups = collect();
        foreach ($categories as $category) {
            if ($items = $byCategory->get($category->id)) {
                $groups->put($category->id, $items->each->setRelation('category', $category));
            }
        }
        if ($request->has('category') && (! $activeCategory || $groups->isEmpty())) {
            $request->attributes->set('empty_category', true);
        }
        $bestIds = $groups->isEmpty() ? [] : Product::bestSellerQuery()->pluck('products.id')->all();

        return view('menu', compact('categories', 'groups', 'activeCategory', 'bestIds', 'sort'));
    }
}
