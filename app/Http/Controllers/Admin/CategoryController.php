<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Support\UniqueSlug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        $categories = Category::withCount('products')->orderBy('sort_order')->get();

        return view('admin.categories.index', compact('categories'));
    }

    public function create(): View
    {
        return view('admin.categories.create', ['category' => new Category]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['sort_order'] ??= 0;
        $data['slug'] = UniqueSlug::for(Category::class, $data['name']);
        $data['is_active'] = $request->boolean('is_active');

        Category::create($data);

        return redirect()->route('admin.categories.index')->with('success', 'Đã thêm danh mục.');
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.edit', compact('category'));
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $data = $request->validated();
        $data['sort_order'] ??= 0;
        if ($data['name'] !== $category->name) {
            $data['slug'] = UniqueSlug::for(Category::class, $data['name'], $category->id);
        }
        $data['is_active'] = $request->boolean('is_active');

        $category->update($data);

        return redirect()->route('admin.categories.index')->with('success', 'Đã cập nhật danh mục.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        return DB::transaction(function () use ($category) {
            $category = Category::lockForUpdate()->findOrFail($category->id);
            if ($category->products()->exists()) {
                return back()->with('error', 'Danh mục còn sản phẩm. Hãy ẩn danh mục hoặc chuyển sản phẩm trước khi xóa.');
            }
            $category->delete();

            return redirect()->route('admin.categories.index')->with('success', 'Đã xóa danh mục.');
        });
    }
}
