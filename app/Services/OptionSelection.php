<?php

namespace App\Services;

use App\Models\Product;
use InvalidArgumentException;

/** Nơi duy nhất kiểm tra lựa chọn của khách. Dùng quan hệ `optionGroups.options` đã nạp trên món. */
class OptionSelection
{
    /**
     * @param  array<int|string>  $optionIds
     * @return list<array{group_id: int, group: string, multiple: bool, id: int, name: string, label: ?string, price: int}> Xếp theo thứ tự nhóm rồi thứ tự lựa chọn.
     *
     * @throws InvalidArgumentException Câu báo đọc được cho khách.
     */
    public function resolve(Product $product, array $optionIds): array
    {
        $ids = array_unique(array_map('intval', $optionIds));
        $sellable = $product->optionGroups->flatMap(fn ($group) => $group->availableOptions()->modelKeys())->all();
        if (array_diff($ids, $sellable)) {
            throw new InvalidArgumentException("Lựa chọn của món {$product->name} vừa thay đổi. Bạn chọn lại giúp quán nhé.");
        }

        $snapshots = [];
        foreach ($product->optionGroups as $group) {
            $chosen = $group->options->whereIn('id', $ids);
            $error = match (true) {
                $group->is_required && $chosen->isEmpty() => 'bạn chưa chọn.',
                ! $group->is_multiple && $chosen->count() > 1 => 'chỉ được chọn một.',
                $group->is_multiple && $group->max_select !== null && $chosen->count() > $group->max_select => "chọn tối đa {$group->max_select}.",
                default => null,
            };
            if ($error) {
                throw new InvalidArgumentException("{$group->name}: {$error}");
            }
            foreach ($chosen as $option) {
                $snapshots[] = $option->snapshot($group);
            }
        }

        return $snapshots;
    }

    /**
     * Thêm mặc định cho nhóm chọn một, bắt buộc đang trống. Chỉ dành cho đặt lại đơn cũ, nơi khác phải để khách tự chọn.
     *
     * @param  array<int|string>  $optionIds
     * @return array{ids: list<int>, filled: bool}
     */
    public function fillDefaults(Product $product, array $optionIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $optionIds)));
        $added = [];
        foreach ($product->optionGroups as $group) {
            if (! array_intersect($ids, $group->options->modelKeys()) && $default = $group->defaultOption()) {
                $added[] = $default->id;
            }
        }

        return ['ids' => [...$ids, ...$added], 'filled' => $added !== []];
    }
}
