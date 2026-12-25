<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\OptionGroupWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private OptionGroupWriter $writer) {}

    public function index(Request $request): View
    {
        $products = Product::with(['category', 'optionGroups.options'])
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
        return $this->form(new Product(['is_available' => true]));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['is_available'] = $request->boolean('is_available');

        $this->saveProduct(new Product, $data, $request);

        return redirect()->route('admin.products.index')->with('success', 'Đã thêm sản phẩm.');
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    private function form(Product $product): View
    {
        // Chỉ dùng lại dữ liệu của chính form này, không lấy nhầm của form khác vừa báo lỗi ở tab bên cạnh.
        $old = request()->old('form_end') === null ? null : request()->old();
        $rows = fn (string $key) => array_filter(is_array($old[$key] ?? null) ? $old[$key] : [], 'is_array');
        $attached = $product->optionGroups->keyBy('id');
        $drafts = array_map(OptionGroupWriter::draft(...), $rows('own'));
        $removed = $old ? $product->ownGroups()->flatMap(function (OptionGroup $group) use ($drafts) {
            $draft = collect($drafts)->firstWhere('id', $group->id);

            return $draft ? OptionGroupWriter::removed($group, $draft) : [$group->name];
        })->values()->all() : [];

        return view($product->exists ? 'admin.products.edit' : 'admin.products.create', [
            'product' => $product,
            'version' => $old ? ($old['version'] ?? null) : ($product->exists ? $product->formVersion() : null),
            'removed' => $removed,
            'categories' => Category::orderBy('sort_order')->get(),
            'sharedGroups' => OptionGroup::shared()->with('options')->orderBy('sort_order')->orderBy('id')->get(),
            'chosenGroups' => $old
                ? array_map(fn ($row) => ['on' => (bool) ($row['on'] ?? false), 'sort_order' => is_scalar($row['sort_order'] ?? null) ? $row['sort_order'] : null], $rows('groups'))
                : $attached->map(fn (OptionGroup $group) => ['on' => true, 'sort_order' => $group->pivot->sort_order])->all(),
            'ownGroups' => $old
                ? $drafts
                : $product->ownGroups()->keyBy('id')->each(fn (OptionGroup $group) => $group
                    ->setAttribute('sort_order', $group->pivot->sort_order)
                    ->setRelation('options', $group->options->keyBy('id')))->all(),
            'blankGroup' => OptionGroupWriter::draft(['is_required' => true, 'sort_order' => 10, 'options' => [['is_available' => true, 'sort_order' => 10]]]),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        if ($data['name'] !== $product->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $product->id);
        }
        $data['is_available'] = $request->boolean('is_available');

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
        $data['sort_order'] ??= 0;
        $data['is_featured'] = $request->boolean('is_featured');
        $id = $product->id;
        // Hai người lưu cùng lúc có thể khóa chéo nhau, MySQL hủy một bên thì chạy lại từ đầu.
        $oldImage = DB::transaction(function () use ($id, $data, $request) {
            $product = $id ? Product::lockForUpdate()->findOrFail($id) : new Product;
            if ($id) {
                OptionGroup::where('product_id', $product->id)->lockForUpdate()->pluck('id');
                $request->assertFresh($product->formVersion());
            }
            $oldImage = $product->image;
            unset($data['image']);
            if ($request->hasFile('image')) {
                $data['image'] = $request->file('image')->store('products', 'public');
            }
            $product->fill($data)->saveQuietly();
            try {
                $this->saveGroups($product, $data['groups'] ?? [], $data['own'] ?? []);
            } catch (UniqueConstraintViolationException) {
                $request->refuseStale();
            }

            return isset($data['image']) ? $oldImage : null;
        }, 3);
        if ($oldImage) {
            Storage::disk('public')->delete($oldImage);
        }
    }

    /** Nhóm dùng chung chỉ được gắn hoặc gỡ; nhóm riêng được lưu cả nội dung, nhóm riêng không gửi lên thì xóa. */
    private function saveGroups(Product $product, array $shared, array $own): void
    {
        $shared = array_filter($shared, fn ($row) => $row['on'] ?? false);
        // Khóa chia sẻ để nhóm không bị xóa giữa lúc gắn.
        $attach = OptionGroup::shared()->sharedLock()->findMany(array_keys($shared))->keyBy('id')
            ->map(fn (OptionGroup $group) => ['sort_order' => $shared[$group->id]['sort_order'] ?? $group->sort_order])->all();
        $current = $product->ownGroups()->keyBy('id');
        foreach ($own as $row) {
            $group = empty($row['id']) ? new OptionGroup(['product_id' => $product->id]) : $current->pull($row['id']);
            $group = $this->writer->save($group, $row);
            $attach[$group->id] = ['sort_order' => $group->sort_order];
        }
        $current->each->delete();
        $product->optionGroups()->sync($attach);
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
