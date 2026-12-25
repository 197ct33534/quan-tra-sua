<?php

namespace App\Services;

use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\OrderItem;
use Illuminate\Support\Str;

/** Dựng ly có chữ dài nhất từ form chưa lưu, để chủ quán thấy trước tem có vừa không. Không ghi cơ sở dữ liệu. */
class LabelSample
{
    /** Nhóm không giới hạn thì khách chọn bao nhiêu cũng được, tem mẫu chỉ lấy chừng này. */
    private const UNLIMITED = 3;

    /**
     * @param  array  $input  Dữ liệu thô của form nhóm hoặc form món, có thể thiếu hoặc sai kiểu.
     * @return array{item: OrderItem, note: ?string}
     */
    public function build(array $input): array
    {
        // Chỉ form nhóm có `is_multiple` ở ngoài cùng, và `name` ở đó là tên nhóm chứ không phải tên món.
        $isGroupForm = array_key_exists('is_multiple', $input);
        $name = $isGroupForm ? null : $input['name'] ?? null;
        $groups = $isGroupForm ? [OptionGroupWriter::draft($input)] : $this->productGroups($input);

        $snapshots = $notes = [];
        foreach ($groups as $group) {
            $limit = match (true) {
                ! $group->is_multiple => 1,
                (bool) $group->max_select => max(1, $group->max_select),
                default => self::UNLIMITED,
            };
            $options = $group->options->filter(fn (Option $option) => filled($option->name))->sortBy('sort_order');
            $longest = $options->sortByDesc(fn (Option $option) => mb_strlen($option->printLabel()))->take($limit);
            foreach ($options->filter(fn (Option $option) => $longest->contains(fn (Option $chosen) => $chosen === $option)) as $option) {
                $snapshots[] = $option->snapshot($group);
            }
            if ($group->is_multiple && ! $group->max_select && $options->count() > $limit) {
                $notes[] = "$limit lựa chọn ".Str::limit((string) $group->name, 60);
            }
        }

        $item = new OrderItem(['product_name' => is_scalar($name) && filled($name) ? (string) $name : 'Tên món', 'quantity' => 1]);
        $item->setAttribute('options', $snapshots);

        return ['item' => $item, 'note' => $notes ? 'Tem mẫu với '.implode(', ', $notes) : null];
    }

    /** @return list<OptionGroup> Nhóm dùng chung đang bật và nhóm riêng, theo thứ tự khách thấy. */
    private function productGroups(array $input): array
    {
        $rows = fn (string $key) => array_filter(is_array($input[$key] ?? null) ? $input[$key] : [], 'is_array');
        $chosen = array_filter($rows('groups'), fn ($row) => (bool) ($row['on'] ?? false));
        $groups = OptionGroup::shared()->with('options')->findMany(array_keys($chosen))
            ->each(fn (OptionGroup $group) => $group->sort_order = is_numeric($chosen[$group->id]['sort_order'] ?? null) ? $chosen[$group->id]['sort_order'] : $group->sort_order)
            ->sortBy('id')->values()->all();

        foreach (array_values($rows('own')) as $i => $row) {
            $group = OptionGroupWriter::draft($row);
            // Nhóm mới chưa có id: đặt tạm số âm để chữ trên tem không gộp hai nhóm mới làm một.
            $group->id ??= -$i - 1;
            $groups[] = $group;
        }

        return collect($groups)->sortBy('sort_order')->values()->all();
    }
}
