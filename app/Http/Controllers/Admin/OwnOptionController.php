<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OwnOptionRequest;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\OwnOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Bật tắt một lựa chọn riêng ở nhiều món. Luôn qua danh sách món, vì cùng tên chưa chắc cùng nguyên liệu: ly L và pizza L. */
class OwnOptionController extends Controller
{
    public function __construct(private OwnOptions $options) {}

    public function show(Request $request): View
    {
        [$group, $option] = [$request->query('nhom'), $request->query('lua_chon')];
        abort_unless(is_string($group) && is_string($option), 404);
        $all = $this->options->find($group, $option);
        abort_if($all->isEmpty(), 404);
        $category = $request->integer('danh_muc') ?: null;
        $options = $category ? $all->where('category_id', $category)->values() : $all;
        $byCategory = fn (Collection $rows) => $rows->sortBy([['category_order', 'asc'], ['category_id', 'asc'], ['product_order', 'asc'], ['id', 'asc']])->groupBy('category_id');

        return view('admin.own-options.show', [
            'group' => $group,
            'option' => $option,
            'category' => $category,
            'categories' => $byCategory($all),
            'chosen' => $byCategory($options),
            'version' => OwnOptions::version($options),
        ]);
    }

    public function update(OwnOptionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $on = $request->boolean('available');
        $ids = array_unique(array_map('intval', $data['ids']));
        // Đọc trước khi mở transaction: câu đọc thường đầu tiên ở trong đó chốt ảnh chụp dữ liệu của MySQL, và danh sách
        // đọc lại sau khi khóa sẽ thiếu những gì người khác vừa lưu. Lựa chọn không bao giờ đổi nhóm nên đọc sớm vẫn đúng.
        $groups = Option::whereKey($ids)->pluck('option_group_id');

        [$changed, $picked, $blocked] = DB::transaction(function () use ($request, $data, $on, $ids, $groups) {
            // Form món cũng khóa nhóm riêng trước khi ghi lựa chọn, nên hai bên chờ nhau chứ không khóa chéo.
            OptionGroup::whereKey($groups)->orderBy('id')->lockForUpdate()->pluck('id');
            $options = $this->options->find($data['group'], $data['option'], $request->category());
            $request->assertFresh(OwnOptions::version($options));
            $picked = $options->whereIn('id', $ids);
            if ($picked->count() !== count($ids)) {
                $request->refuseStale();
            }

            $changed = $picked->where('is_available', ! $on);
            $before = $on ? [] : $this->orderable($changed);
            Option::whereKey($changed->pluck('id'))->update(['is_available' => $on]);
            $blocked = $on ? [] : array_diff($before, $this->orderable($changed));

            return [$changed, $picked, $changed->whereIn('product_id', $blocked)];
        }, 3);

        // Theo món chứ không theo lựa chọn, vì một món có thể có hai nhóm riêng trùng tên.
        [$changed, $picked, $blocked] = array_map(fn (Collection $rows) => $rows->pluck('product_name', 'product_id'), [$changed, $picked, $blocked]);
        $same = $picked->diffKeys($changed)->count();
        $already = $on ? 'đang còn từ trước.' : 'đã hết từ trước.';
        $message = $changed->isEmpty()
            ? "Không có gì thay đổi: cả $same món $already"
            : ($on ? 'Đã bật' : 'Đã tắt')." {$data['option']} ở {$changed->count()} món: {$this->names($changed)}.".($same ? " $same món $already" : '');
        $response = redirect($request->formPage())->with('success', $message);

        return $blocked->isEmpty() ? $response
            : $response->with('warning', "{$blocked->count()} món hiện không thể đặt vì nhóm {$data['group']} đã hết mọi lựa chọn: {$this->names($blocked)}.");
    }

    /** @return list<int> Id những món của các lựa chọn này mà khách đang đặt được. */
    private function orderable(Collection $options): array
    {
        return Product::available()->whereKey($options->pluck('product_id'))->with('optionGroups.options')->get()
            ->reject(fn (Product $product) => $product->blockedGroup())->modelKeys();
    }

    private function names(Collection $names): string
    {
        return $names->take(8)->join(', ').($names->count() > 8 ? ' và '.($names->count() - 8).' món nữa' : '');
    }
}
