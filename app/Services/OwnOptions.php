<?php

namespace App\Services;

use App\Models\Option;
use App\Support\Digest;
use Illuminate\Support\Collection;

/** Lựa chọn trong nhóm riêng của từng món, gộp theo đúng tên nhóm và tên lựa chọn. */
class OwnOptions
{
    /**
     * Đếm theo món: một món có hai nhóm riêng trùng tên vẫn là một món, còn khi một trong hai còn.
     *
     * @return list<array{group: string, option: string, available: int, total: int}>
     */
    public function summary(): array
    {
        return Option::join('option_groups', 'option_groups.id', '=', 'options.option_group_id')
            ->whereNotNull('option_groups.product_id')
            ->orderBy('option_groups.sort_order')->orderBy('options.sort_order')->orderBy('options.id')
            ->get(['options.name', 'options.is_available', 'option_groups.name as group_name', 'option_groups.product_id'])
            ->toBase()
            ->groupBy('group_name')
            ->flatMap(fn (Collection $group) => $group->groupBy('name')->values())
            ->map(fn (Collection $same) => [
                'group' => $same[0]->group_name,
                'option' => $same[0]->name,
                'available' => $same->where('is_available', true)->unique('product_id')->count(),
                'total' => $same->unique('product_id')->count(),
            ])->all();
    }

    /**
     * Mỗi lựa chọn mang thêm `group_name`, `product_id`, `product_name`, `product_order`, `category_id`, `category_name`, `category_order`.
     *
     * @return Collection<int, Option>
     */
    public function find(string $group, string $option, ?int $category = null): Collection
    {
        return Option::join('option_groups', 'option_groups.id', '=', 'options.option_group_id')
            ->join('products', 'products.id', '=', 'option_groups.product_id') // nhóm dùng chung không có món nên tự rơi ra
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('option_groups.name', $group)->where('options.name', $option)
            ->when($category, fn ($query) => $query->where('products.category_id', $category))
            ->orderBy('options.id')
            ->get(['options.*', 'option_groups.name as group_name', 'products.id as product_id', 'products.name as product_name', 'products.sort_order as product_order',
                'categories.id as category_id', 'categories.name as category_name', 'categories.sort_order as category_order'])
            ->toBase()
            // MySQL coi "Đá", "Da" và "đá" là một nên câu SQL chỉ lọc thô.
            ->filter(fn (Option $row) => $row->group_name === $group && $row->name === $option)->values();
    }

    /** Mã của cả danh sách nhân viên đang xem. */
    public static function version(Collection $options): string
    {
        return Digest::of($options->map(fn (Option $row) => $row->only([
            'id', 'name', 'group_name', 'product_id', 'product_name', 'category_id', 'is_available',
        ]))->all());
    }
}
