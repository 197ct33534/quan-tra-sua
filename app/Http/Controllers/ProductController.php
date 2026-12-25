<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CartService;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(string $slug): View
    {
        $product = Product::where('slug', $slug)
            ->available()
            ->with(['category', 'optionGroups.options'])
            ->firstOrFail();

        $related = $product->category->products()->where('is_available', true)->with('optionGroups.options')->chaperone('category')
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

        return view('products.show', compact('product', 'related', 'rowId', 'item'));
    }
}
