<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\OptionGroupRequest;
use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\Product;
use App\Services\LabelSample;
use App\Services\OptionGroupWriter;
use App\Services\OwnOptions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Nhóm lựa chọn dùng chung. Nhóm riêng của món sửa trong form món. */
class OptionGroupController extends Controller
{
    public function __construct(private OptionGroupWriter $writer) {}

    public function index(OwnOptions $own): View
    {
        return view('admin.option-groups.index', [
            'groups' => OptionGroup::shared()->with('options')->withCount('products')->orderBy('sort_order')->orderBy('id')->get(),
            'ownOptions' => $own->summary(),
            'presets' => array_map(fn ($preset) => $preset['name'], config('option_presets')),
        ]);
    }

    public function availability(AvailabilityRequest $request, Option $option): JsonResponse
    {
        $option = DB::transaction(function () use ($request, $option) {
            // Khóa nhóm để không chen vào giữa lúc chủ quán đang lưu form của nhóm đó.
            $group = OptionGroup::lockForUpdate()->findOrFail($option->option_group_id);
            abort_unless($group->product_id === null || $request->user()->isAdmin(), 403);
            $option = $group->options()->findOrFail($option->id);
            $option->update(['is_available' => $request->boolean('available')]);

            return $option;
        });

        return response()->json(['is_available' => $option->is_available]);
    }

    public function create(Request $request): View
    {
        // Đang có dữ liệu nhập dở thì dùng nó, không đọc lại nhóm gốc: nhóm đó có thể vừa bị xóa.
        if ($request->query->has('tu') && $request->old('form_end') === null) {
            return $this->form(new OptionGroup, $this->copyOf($request->query('tu')));
        }

        $key = $request->query('mau');
        $preset = is_string($key) ? config('option_presets')[$key] ?? null : null;

        return $this->form(new OptionGroup, OptionGroupWriter::draft($preset ? $this->presetInput($preset) : [
            'sort_order' => OptionGroup::shared()->max('sort_order') + 10,
            'options' => [['is_available' => true, 'sort_order' => 10]],
        ]));
    }

    public function edit(OptionGroup $optionGroup): View
    {
        $this->assertShared($optionGroup);

        return $this->form($optionGroup, $optionGroup);
    }

    public function store(OptionGroupRequest $request): RedirectResponse
    {
        $this->save(new OptionGroup, $request);

        return redirect()->route('admin.option-groups.index')->with('success', 'Đã thêm nhóm lựa chọn.');
    }

    public function update(OptionGroupRequest $request, OptionGroup $optionGroup): RedirectResponse
    {
        $this->save($optionGroup, $request);

        return redirect()->route('admin.option-groups.index')->with('success', 'Đã lưu nhóm lựa chọn.');
    }

    public function destroy(OptionGroup $optionGroup): RedirectResponse
    {
        $this->assertShared($optionGroup);
        $used = DB::transaction(function () use ($optionGroup) {
            $group = OptionGroup::lockForUpdate()->findOrFail($optionGroup->id);
            $used = $group->products()->count();
            if ($used === 0) {
                $group->delete();
            }

            return $used;
        });
        if ($used) {
            return redirect()->route('admin.option-groups.index')
                ->with('error', "Nhóm {$optionGroup->name} đang dùng cho $used món nên chưa xóa được. Bạn bấm Sửa, bỏ chọn các món đó rồi xóa lại nhé.");
        }

        return redirect()->route('admin.option-groups.index')->with('success', 'Đã xóa nhóm lựa chọn.');
    }

    /** Trang tem với một ly mẫu, dựng từ form đang sửa và chưa lưu. */
    public function labelPreview(Request $request, LabelSample $sample): Response
    {
        $this->keepFlash();
        ['item' => $item, 'note' => $note] = $sample->build($request->post());
        $order = new Order(['order_code' => 'TS260101ABCD', 'customer_name' => 'Tên khách']);
        $order->setRelation('items', collect([$item]));

        return response()->view('admin.orders.labels', compact('order'))
            ->withHeaders($note ? ['X-Label-Note' => rawurlencode($note)] : []);
    }

    private function save(OptionGroup $group, OptionGroupRequest $request): void
    {
        $id = $group->id;
        $data = $request->validated();
        $chosen = array_unique(array_map('intval', $data['products'] ?? []));
        // Hai người lưu cùng lúc có thể khóa chéo nhau, MySQL hủy một bên thì chạy lại từ đầu.
        DB::transaction(function () use ($id, $request, $data, $chosen) {
            // Khóa hết rồi mới đọc, để mọi câu đọc sau đó thấy dữ liệu mới nhất.
            $group = $id ? OptionGroup::lockForUpdate()->findOrFail($id) : new OptionGroup;
            $locked = Product::whereKey($chosen)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if (array_diff($chosen, $locked)) {
                throw ValidationException::withMessages(['products' => 'Có món vừa bị xóa. Bạn xem lại danh sách món nhé.']);
            }
            if ($id) {
                $request->assertFresh(OptionGroupWriter::version($group));
            }
            if ($error = $request->limitError()) {
                throw ValidationException::withMessages(['products' => $error]);
            }
            $this->writer->save($group, $data);

            // Món đã gắn giữ thứ tự riêng của nó, chỉ món mới gắn nhận thứ tự của nhóm.
            $attached = $group->products()->pluck('products.id')->all();
            $group->products()->detach(array_diff($attached, $chosen));
            try {
                $group->products()->attach(array_diff($chosen, $attached), ['sort_order' => $group->sort_order]);
            } catch (UniqueConstraintViolationException) {
                $request->refuseStale();
            }
        }, 3);
    }

    /** @param  OptionGroup  $values  Dữ liệu điền vào form khi chưa có gì nhập dở. */
    private function form(OptionGroup $group, OptionGroup $values): View
    {
        $request = request();
        // Chỉ dùng lại dữ liệu của chính form này, không lấy nhầm của form khác vừa báo lỗi ở tab bên cạnh.
        $old = $request->old('form_end') === null ? null : $request->old();
        $version = $old ? ($old['version'] ?? null) : ($group->exists ? OptionGroupWriter::version($group) : null);
        $attached = $group->exists ? $group->products()->pluck('products.id')->all() : [];
        $draft = $old ? OptionGroupWriter::draft($old) : null;
        $removed = $draft && $group->exists ? OptionGroupWriter::removed($group, $draft) : [];
        $values = $draft ?? $values->setRelation('options', $values->exists ? $values->options->keyBy('id') : $values->options);
        if (! $old && $request->boolean('them')) {
            $values->options->put('moi', new Option(['sort_order' => $values->options->max('sort_order') + 10]));
        }

        return view($group->exists ? 'admin.option-groups.edit' : 'admin.option-groups.create', [
            'group' => $group,
            'values' => $values,
            'version' => $version,
            'attached' => $attached,
            'removed' => $removed,
            'chosen' => $old ? (array) ($old['products'] ?? []) : $attached,
            'categories' => Category::with(['products' => fn ($query) => $query->orderBy('sort_order')->orderBy('name')->select('id', 'category_id', 'name')])
                ->has('products')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    private function copyOf(mixed $id): OptionGroup
    {
        abort_unless(is_string($id) && ctype_digit($id), 404);
        $group = OptionGroup::shared()->with('options')->findOrFail($id);
        $suffix = ' (bản sao)';
        $copy = OptionGroupWriter::copy($group);
        $copy->name = rtrim(mb_substr($group->name, 0, 60 - mb_strlen($suffix))).$suffix;

        return $copy;
    }

    private function presetInput(array $preset): array
    {
        $options = [];
        foreach ($preset['options'] as $i => $option) {
            $options[$i] = $option + ['is_available' => true, 'sort_order' => ($i + 1) * 10];
        }

        return ['options' => $options, 'default' => array_search(true, array_column($options, 'is_default'), true)] + $preset;
    }

    private function assertShared(OptionGroup $group): void
    {
        abort_if($group->product_id !== null, 404);
    }
}
