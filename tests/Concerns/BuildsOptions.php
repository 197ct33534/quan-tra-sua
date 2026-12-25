<?php

namespace Tests\Concerns;

use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use PHPUnit\Framework\Assert;

/**
 * Dựng nhóm lựa chọn cho test. Nhóm dùng chung được dùng lại khi gọi cho nhiều món, gọi lại cho cùng món cũng không tạo trùng.
 *
 * Mọi hàm đọc thẳng cơ sở dữ liệu, không để lại quan hệ đã nạp trên $product: test sửa lựa chọn sau đó vẫn thấy dữ liệu mới.
 */
trait BuildsOptions
{
    /**
     * Size riêng của món, cùng Đường, Đá và Topping dùng chung. Nhóm Topping luôn được gắn, kể cả khi chưa có topping nào.
     *
     * @param  array<string, int>  $toppings  Tên => phụ thu, thêm vào nhóm Topping chung nên mọi món đã gắn đều có.
     */
    protected function asDrink(Product $product, array $toppings = []): Product
    {
        $this->attachPreset($product, 'size', own: true);
        $this->attachPreset($product, 'duong');
        $this->attachPreset($product, 'da');

        $group = OptionGroup::shared()->firstOrCreate(['name' => 'Topping'], ['is_multiple' => true, 'is_required' => false, 'sort_order' => 40]);
        $order = (int) $group->options()->max('sort_order');
        foreach ($toppings as $name => $price) {
            $topping = $group->options()->firstOrNew(['name' => $name], ['sort_order' => $order += 10]);
            $topping->fill(['price' => $price])->save();
        }

        return $this->attachGroup($product, $group);
    }

    /** Độ cay dùng chung. */
    protected function asSnack(Product $product): Product
    {
        return $this->attachPreset($product, 'do-cay');
    }

    /**
     * Id lựa chọn theo chữ in trên tem, xếp theo thứ tự hiển thị. Lựa chọn đã hết vẫn lấy được để thử trường hợp bị từ chối.
     * Nhóm bắt buộc không nêu thì lấy mặc định còn bán; không có thì để thiếu.
     *
     * @param  list<string>  $labels
     * @return list<int>
     */
    protected function pick(Product $product, array $labels): array
    {
        $groups = $product->optionGroups()->with('options')->get();
        $options = $groups->flatMap->options;
        foreach ($labels as $label) {
            $found = $options->filter(fn (Option $option) => $option->printLabel() === $label)->count();
            if ($found !== 1) {
                Assert::fail("Món {$product->name} có {$found} lựa chọn in là \"{$label}\". Đang có: ".$options->map->printLabel()->join(', ').'.');
            }
        }

        return $groups->flatMap(function (OptionGroup $group) use ($labels) {
            $named = $group->options->filter(fn (Option $option) => in_array($option->printLabel(), $labels, true));

            return $named->isEmpty() ? array_filter([$group->defaultOption()]) : $named;
        })->map(fn (Option $option) => $option->id)->values()->all();
    }

    /**
     * Dữ liệu form trang món cho các lựa chọn này.
     *
     * @param  list<int>  $ids
     * @return array{options: array<int, int|list<int>>}
     */
    protected function optionInput(Product $product, array $ids): array
    {
        $input = [];
        $left = $ids;
        foreach ($product->optionGroups()->with('options')->get() as $group) {
            $chosen = array_values(array_intersect($ids, $group->options->modelKeys()));
            $left = array_diff($left, $chosen);
            if (! $chosen) {
                continue;
            }
            if (! $group->is_multiple && count($chosen) > 1) {
                Assert::fail("Nhóm {$group->name} chỉ gửi được một lựa chọn.");
            }
            $input[$group->id] = $group->is_multiple ? $chosen : $chosen[0];
        }
        if ($left) {
            Assert::fail("Món {$product->name} không có lựa chọn số ".implode(', ', $left).'.');
        }

        return ['options' => $input];
    }

    private function attachPreset(Product $product, string $key, bool $own = false): Product
    {
        $preset = config("option_presets.$key");
        $group = OptionGroup::firstOrCreate(
            ['product_id' => $own ? $product->id : null, 'name' => $preset['name']],
            collect($preset)->except('name', 'options')->all(),
        );
        if ($group->wasRecentlyCreated) {
            foreach ($preset['options'] as $i => $option) {
                $group->options()->create($option + ['sort_order' => ($i + 1) * 10]);
            }
        }

        return $this->attachGroup($product, $group);
    }

    private function attachGroup(Product $product, OptionGroup $group): Product
    {
        $product->optionGroups()->syncWithoutDetaching([$group->id => ['sort_order' => $group->sort_order]]);

        return $product->unsetRelation('optionGroups');
    }
}
