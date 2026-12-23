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
        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $query = Product::available()->with('sizes', 'category');

        $activeCategory = null;
        if ($request->filled('category')) {
            $activeCategory = $categories->firstWhere('slug', $request->category);
            if ($activeCategory) {
                $query->where('category_id', $activeCategory->id);
            }
        }

        if ($request->filled('q')) {
            $query->search($request->string('q')->toString());
        }

        $order = $categories->modelKeys();
        $groups = $query->orderBy('sort_order')->orderBy('id')->get()->groupBy('category_id')
            ->sortBy(fn ($items, $id) => array_search($id, $order, true));

        $bestIds = Product::bestSellers()->modelKeys();

        return view('menu', compact('categories', 'groups', 'activeCategory', 'bestIds'));
    }
}
