<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Topping;
use App\Services\CartService;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(string $slug): View
    {
        $product = Product::where('slug', $slug)
            ->available()
            ->with(['category', 'sizes'])
            ->firstOrFail();

        $toppings = $product->has_options
            ? Topping::active()->orderBy('name')->get()
            : collect();

        $related = Product::available()->with('sizes', 'category')
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->take(4)
            ->get();

        $rowId = request()->query('edit');
        $item = null;
        if ($rowId !== null) {
            abort_unless(is_string($rowId), 404);
            $item = app(CartService::class)->items()[$rowId] ?? null;
            abort_unless($item && $item['product_id'] === $product->id, 404);
        }

        return view('products.show', compact('product', 'toppings', 'related', 'rowId', 'item'));
    }
}
