<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::with(['category', 'sizes'])
            ->when($request->filled('q'), fn ($q) => $q->search($request->string('q')->toString()))
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->integer('category')))
            ->when(in_array($request->query('available'), ['0', '1'], true),
                fn ($q) => $q->where('is_available', $request->boolean('available')))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::orderBy('sort_order')->get(['id', 'name']);

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function availability(AvailabilityRequest $request, Product $product): JsonResponse
    {
        $product->update(['is_available' => $request->boolean('available')]);

        return response()->json(['is_available' => $product->is_available]);
    }

    public function create(): View
    {
        return view('admin.products.create', [
            'product' => new Product(['is_available' => true]),
            'categories' => Category::orderBy('sort_order')->get(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['is_available'] = $request->boolean('is_available');
        $data['has_options'] = $request->boolean('has_options');

        $this->saveProduct(new Product, $data, $request);

        return redirect()->route('admin.products.index')->with('success', 'Đã thêm sản phẩm.');
    }

    public function edit(Product $product): View
    {
        return view('admin.products.edit', [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->get(),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        if ($data['name'] !== $product->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $product->id);
        }
        $data['is_available'] = $request->boolean('is_available');
        $data['has_options'] = $request->boolean('has_options');

        $this->saveProduct($product, $data, $request);

        return redirect()->route('admin.products.index')->with('success', 'Đã cập nhật sản phẩm.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', 'Đã xóa sản phẩm.');
    }

    private function saveProduct(Product $product, array $data, ProductRequest $request): void
    {
        $oldImage = $product->image;
        $sizes = $data['has_options'] ? $data['sizes'] : [];
        unset($data['sizes'],$data['image']);
        $data['sort_order'] ??= 0;
        $data['is_featured'] = $request->boolean('is_featured');
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        }
        DB::transaction(function () use ($product, $data, $sizes) {
            $product->fill($data)->saveQuietly();
            $product->sizes()->delete();
            $product->sizes()->createMany($sizes);
        });
        if ($oldImage && isset($data['image'])) {
            Storage::disk('public')->delete($oldImage);
        }
    }

    protected function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (Product::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
