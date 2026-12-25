<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Support\UniqueSlug;
use Illuminate\Support\Collection;

/** Tạo thực đơn từ bản nháp. Chỉ thêm, không sửa gì quán đang có. */
class MenuTemplateWriter
{
    /** Giá trị lớn nhất của cột `sort_order`. */
    private const LAST = 2147483647;

    public function __construct(private OptionGroupWriter $groups, private PendingProducts $pending) {}

    /**
     * Khóa nhóm và danh mục đang có mà bản nháp dùng lại, để không ai xóa, ẩn hay tắt hết lựa chọn giữa lúc tạo.
     * Phải là câu đầu tiên trong giao dịch: câu đọc thường đầu tiên chốt ảnh chụp dữ liệu của MySQL.
     */
    public function lockReused(MenuDraft $draft): void
    {
        OptionGroup::whereKey(array_filter(array_column($draft->groups(), 'use'), 'is_int'))->orderBy('id')->sharedLock()->pluck('id');
        Category::whereKey(array_column(array_filter(array_column($draft->categories(), 'existing')), 'id'))->orderBy('id')->sharedLock()->pluck('id');
    }

    /**
     * Gọi trong giao dịch, với bản nháp dựng sau lockReused() và đã qua MenuTemplateRequest.
     *
     * - `groups`: số nhóm trong mẫu đã tạo, nhóm riêng của nhiều món tính là một.
     * - `blocked`: số món chưa bán được. Những món đó luôn tắt, kể cả khi `$open`, để không tự lên bán khi có người mở lại
     *   danh mục hay lựa chọn; tên và lý do nằm trong khung ở trang Món.
     *
     * @param  bool  $open  Bán ngay.
     * @return array{products: int, categories: int, groups: int, blocked: int}
     */
    public function save(MenuDraft $draft, array $template, bool $open): array
    {
        $groups = $draft->groups();
        $shared = $created = $off = [];
        $rows = new Collection;
        $categories = 0;
        $order = (int) Category::max('sort_order');
        foreach ($draft->categories() as $key => $row) {
            $chosen = array_filter($row['products'], fn (array $item) => $item['on']);
            if (! $chosen) {
                continue;
            }
            $last = $row['existing'] ? (int) $row['existing']->products()->max('sort_order') : 0;
            $category = $row['existing'] ?? Category::create([
                'name' => $row['name'], 'slug' => UniqueSlug::for(Category::class, $row['name']), 'is_active' => true,
                'tone' => $template['categories'][$key]['tone'], 'sort_order' => min($order + 10 * ++$categories, self::LAST),
            ]);
            foreach ($chosen as $item) {
                $draftProduct = $item['product'];
                $product = $category->products()->create([
                    'slug' => UniqueSlug::for(Product::class, $draftProduct->name),
                    'is_available' => $open && $item['state'] !== 'blocked',
                    'sort_order' => min($last + $draftProduct->sort_order, self::LAST),
                ] + $draftProduct->only(['name', 'description', 'price', 'image_style']));

                $attach = [];
                foreach ($draftProduct->optionGroups->keys() as $i => $g) {
                    $id = match (true) {
                        is_int($groups[$g]['use']) => $groups[$g]['use'],
                        $groups[$g]['own'] => $this->groups->save(new OptionGroup(['product_id' => $product->id]), $groups[$g]['data'])->id,
                        default => $shared[$g] ??= $this->groups->save(new OptionGroup, $groups[$g]['data'])->id,
                    };
                    $attach[$id] = ['sort_order' => ($i + 1) * 10];
                    if ($groups[$g]['use'] === 'new') {
                        $created[$g] = true;
                    }
                }
                $product->optionGroups()->attach($attach);
                $rows->push($item);
                if (! $product->is_available) {
                    $off[] = $product->id;
                }
            }
        }
        if ($off) {
            $this->pending->add($template['name'], $off);
        }

        return ['products' => $rows->count(), 'categories' => $categories, 'groups' => count($created), 'blocked' => $rows->where('state', 'blocked')->count()];
    }
}
