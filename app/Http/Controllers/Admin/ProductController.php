<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\OptionGroupWriter;
use App\Services\PendingProducts;
use App\Support\UniqueSlug;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProductController extends Controller
{
    public function __construct(private OptionGroupWriter $writer, private PendingProducts $pending) {}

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

        return view('admin.products.index', compact('products', 'categories') + [
            'pending' => $request->user()->isAdmin() ? $this->pending->panel() : null,
        ]);
    }

    public function availability(AvailabilityRequest $request, Product $product): JsonResponse
    {
        $product = DB::transaction(function () use ($request, $product) {
            // Đọc lại sau khi khóa: món vừa được bật ở nơi khác mà vẫn tưởng đang tắt thì câu ghi bị bỏ qua.
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $product->update(['is_available' => $request->boolean('available')]);
            $this->pending->forget($product->id);

            return $product;
        });

        return response()->json(['is_available' => $product->is_available]);
    }

    public function create(Request $request): View
    {
        // Đang có dữ liệu nhập dở thì dùng nó, không đọc lại món gốc: món đó có thể vừa bị xóa.
        if (! $request->query->has('giong') || $request->old('form_end') !== null) {
            return $this->form(new Product(['is_available' => true]));
        }

        $id = $request->query('giong');
        abort_unless(is_string($id) && ctype_digit($id), 404);
        $source = Product::with('optionGroups.options')->findOrFail($id);

        // Còn bán hay hết của món gốc không chép sang: món mới như form trống.
        return $this->form(new Product($source->only(['category_id', 'price', 'image_style', 'sort_order']) + ['is_available' => true]), $source);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = UniqueSlug::for(Product::class, $data['name']);
        $data['is_available'] = $request->boolean('is_available');

        $this->saveProduct(new Product, $data, $request);

        return redirect()->route('admin.products.index')->with('success', 'Đã thêm sản phẩm.');
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    /** @param  ?Product  $source  Món đang được lấy làm mẫu cho món mới. */
    private function form(Product $product, ?Product $source = null): View
    {
        // Chỉ dùng lại dữ liệu của chính form này, không lấy nhầm của form khác vừa báo lỗi ở tab bên cạnh.
        $old = request()->old('form_end') === null ? null : request()->old();
        $rows = fn (string $key) => array_filter(is_array($old[$key] ?? null) ? $old[$key] : [], 'is_array');
        $attached = ($source ?? $product)->optionGroups->keyBy('id');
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
            'ownGroups' => match (true) {
                (bool) $old => $drafts,
                (bool) $source => $source->ownGroups()->values()->mapWithKeys(fn (OptionGroup $group, int $i) => [
                    "sao$i" => OptionGroupWriter::copy($group)->setAttribute('sort_order', $group->pivot->sort_order),
                ])->all(),
                default => $product->ownGroups()->keyBy('id')->each(fn (OptionGroup $group) => $group
                    ->setAttribute('sort_order', $group->pivot->sort_order)
                    ->setRelation('options', $group->options->keyBy('id')))->all(),
            },
            'blankGroup' => OptionGroupWriter::draft(['is_required' => true, 'sort_order' => 10, 'options' => [['is_available' => true, 'sort_order' => 10]]]),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        if ($data['name'] !== $product->name) {
            $data['slug'] = UniqueSlug::for(Product::class, $data['name'], $product->id);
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
        $stored = null;
        // Hai người lưu cùng lúc có thể khóa chéo nhau, MySQL hủy một bên thì chạy lại từ đầu.
        $save = function () use ($id, $data, $request, &$stored) {
            $product = $id ? Product::lockForUpdate()->findOrFail($id) : new Product;
            if ($id) {
                OptionGroup::where('product_id', $product->id)->lockForUpdate()->pluck('id');
                $request->assertFresh($product->formVersion());
            }
            // Trước khi lưu ảnh và món: thiếu nhóm thì dừng mà không để lại gì.
            $shared = $this->lockSharedGroups($data['groups'] ?? []);
            $oldImage = $product->image;
            $wasOnSale = $product->is_available;
            unset($data['image']);
            if ($request->hasFile('image')) {
                $data['image'] = $stored = $request->file('image')->store('products', 'public');
            }
            $product->fill($data)->saveQuietly();
            try {
                $this->saveGroups($product, $shared, $data['own'] ?? []);
            } catch (UniqueConstraintViolationException) {
                $request->refuseStale();
            }
            if ($id && ($wasOnSale || $product->is_available)) { // chỉ sửa giá, ảnh thì món vẫn chờ bật
                $this->pending->forget($id);
            }

            return isset($data['image']) ? $oldImage : null;
        };
        try {
            $oldImage = DB::transaction($save, 3);
        } catch (Throwable $e) {
            // Dòng món không còn nhắc tới ảnh vừa ghi. Các lần chạy lại dùng cùng một tên tệp nên chỉ có một.
            if ($stored) {
                Storage::disk('public')->delete($stored);
            }
            throw $e;
        }
        if ($oldImage) {
            Storage::disk('public')->delete($oldImage);
        }
    }

    /**
     * Khóa các nhóm dùng chung đang chọn để không ai xóa giữa lúc gắn. Nhóm vừa bị xóa thì từ chối cả lần lưu:
     * bỏ qua nó thì món bán mà không hỏi khách, dù chủ quán đã chọn hỏi.
     *
     * @return array<int, array{sort_order: int}>
     */
    private function lockSharedGroups(array $rows): array
    {
        $rows = array_filter($rows, fn ($row) => $row['on'] ?? false);
        $groups = OptionGroup::shared()->sharedLock()->findMany(array_keys($rows))->keyBy('id');
        if (array_diff_key($rows, $groups->all())) {
            throw ValidationException::withMessages(['groups' => ProductRequest::GROUP_GONE]);
        }

        return $groups->map(fn (OptionGroup $group) => ['sort_order' => $rows[$group->id]['sort_order'] ?? $group->sort_order])->all();
    }

    /**
     * Nhóm dùng chung chỉ được gắn hoặc gỡ; nhóm riêng được lưu cả nội dung, nhóm riêng không gửi lên thì xóa.
     *
     * @param  array<int, array{sort_order: int}>  $attach  Từ lockSharedGroups().
     */
    private function saveGroups(Product $product, array $attach, array $own): void
    {
        $current = $product->ownGroups()->keyBy('id');
        foreach ($own as $row) {
            $group = empty($row['id']) ? new OptionGroup(['product_id' => $product->id]) : $current->pull($row['id']);
            $group = $this->writer->save($group, $row);
            $attach[$group->id] = ['sort_order' => $group->sort_order];
        }
        $current->each->delete();
        $product->optionGroups()->sync($attach);
    }
}
