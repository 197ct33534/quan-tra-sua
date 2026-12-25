<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Support\Digest;
use App\Support\Text;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LogicException;

/**
 * Dựng món chưa lưu từ mẫu, thực đơn đang có và những gì chủ quán chọn. Trang xem trước và bước lưu cùng dùng,
 * nên giá và tình trạng chủ quán thấy là do chính các hàm của trang bán hàng tính. Không ghi cơ sở dữ liệu.
 */
class MenuDraft
{
    /** Bằng mức form món cho nhập, và đủ nhỏ để cộng không bao giờ tràn số. */
    private const MAX_PRICE = 9999999999;

    private array $groups = [];

    private array $categories = [];

    /**
     * @param  array  $template  Từ MenuTemplates.
     * @param  ?array  $input  Dữ liệu form thô, theo khóa của mẫu. Null là chưa gửi gì. Sai kiểu hay khóa lạ thì bỏ qua.
     */
    public function __construct(private string $key, private array $template, ?array $input = null)
    {
        $this->readGroups($this->rows($input['groups'] ?? null));
        $this->readProducts($this->rows($input['products'] ?? null));
    }

    /**
     * Theo khóa nhóm trong mẫu.
     *
     * - `group`: nhóm chưa lưu mang tên trong mẫu và phụ thu đã nhập, `options` theo khóa lựa chọn.
     * - `data`: đúng nhóm sẽ tạo khi `use` là `new`, để đưa thẳng vào OptionGroupWriter::save().
     * - `matches`: nhóm dùng chung quán đang có trùng tên. `same`: id nhóm tương đương khi có đúng một.
     * - `use`: `new`, `none`, id trong `matches`, hoặc null là chưa quyết định.
     * - `name`, `prices`: những gì ô nhập phải hiện lại, kể cả khi sai. Giá sai được tính là 0.
     * - `needed`: có món đang chọn dùng tới.
     *
     * @return array<string, array{key: string, own: bool, group: OptionGroup, data: array, matches: Collection<int, OptionGroup>, same: ?int, warnings: array<int, string>, use: int|string|null, name: string, prices: array<string, string>, needed: bool}>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * Danh mục và món theo khóa trong mẫu. `optionGroups` của món theo khóa nhóm, đúng thứ tự khách thấy;
     * nhóm chưa quyết định hoặc không dùng thì không có mặt.
     *
     * `price` là những gì ô nhập phải hiện lại, `prices` là giá khách trả.
     *
     * @return array<string, array{key: string, name: string, existing: ?Category, products: array<string, array{key: string, product: Product, exists: bool, on: bool, price: string, state: string, reason: string, prices: list<array{name: ?string, total: int}>}>}>
     */
    public function categories(): array
    {
        return $this->categories;
    }

    /** Mã của mẫu và những gì quán đang có mà trang xem trước hiện ra. Không phụ thuộc vào những gì đang nhập. */
    public function version(): string
    {
        return Digest::of([
            $this->key,
            $this->template,
            array_map(fn (array $category) => [$category['existing']?->only(['id', 'name', 'is_active']), array_column($category['products'], 'exists')], $this->categories),
            array_map(fn (array $row) => $row['matches']->map(fn (OptionGroup $group) => [
                $group->only(['id', 'name', 'is_multiple', 'is_required', 'max_select']),
                $group->options->map(fn (Option $option) => $option->only(['id', 'name', 'price', 'is_available', 'is_default']))->all(),
            ])->all(), $this->groups),
        ]);
    }

    /**
     * Món có bán được ngay không. Món phải nạp sẵn `optionGroups.options`; danh mục null là danh mục sắp tạo.
     *
     * @return array{state: 'ready'|'choose'|'blocked', reason: string}
     */
    public static function state(Product $product, ?Category $category): array
    {
        if ($group = $product->blockedGroup()) {
            return ['state' => 'blocked', 'reason' => "Chưa bán được: nhóm {$group->name} đã hết mọi lựa chọn"];
        }
        if ($category?->is_active === false) { // danh mục vừa tạo chưa nạp lại thì là null
            return ['state' => 'blocked', 'reason' => "Chưa bán được: danh mục {$category->name} đang ẩn"];
        }
        if ($product->hasFromPrice()) {
            $groups = $product->optionGroups->filter(fn (OptionGroup $group) => $group->is_required && ! $group->defaultOption());

            return ['state' => 'choose', 'reason' => 'Khách cần tự chọn '.$groups->pluck('name')->join(', ')];
        }

        return ['state' => 'ready', 'reason' => 'Thêm nhanh được'];
    }

    private function readGroups(array $input): void
    {
        // So tên trong PHP vì MySQL và SQLite so chữ có dấu khác nhau.
        $shared = OptionGroup::shared()->orderBy('id')->get()->groupBy(fn (OptionGroup $group) => Text::comparable($group->name));
        $matches = [];
        foreach ($this->template['groups'] as $key => $preset) {
            $matches[$key] = ($preset['own'] ?? false) ? new Collection : $shared->get(Text::comparable($preset['name']), new Collection);
        }
        (new Collection(Arr::collapse($matches)))->load('options');

        foreach ($this->template['groups'] as $key => $preset) {
            $row = $input[$key] ?? null;
            $data = $this->keyedByName(OptionGroupWriter::fromPreset($preset));
            $typed = is_array($row['prices'] ?? null) ? $row['prices'] : [];
            $prices = [];
            foreach ($data['options'] as $o => $option) {
                $prices[$o] = $this->typed($typed, $o, $option['price']);
                $data['options'][$o]['price'] = $this->price($prices[$o]);
            }
            $group = OptionGroupWriter::draft($data);
            $same = $matches[$key]->filter(fn (OptionGroup $match) => $this->shape($match) === $this->shape($group));
            $same = $same->count() === 1 ? $same->first()->id : null;
            $taken = $matches[$key]->isNotEmpty();
            $name = $taken ? $this->typed($row ?? [], 'name', $this->suggestName($preset['name'], $shared->has(...))) : $preset['name'];

            $this->groups[$key] = [
                'key' => $key,
                'own' => $preset['own'] ?? false,
                'group' => $group,
                'data' => ['name' => $name] + $data,
                'matches' => $matches[$key],
                'same' => $same,
                'warnings' => $matches[$key]->mapWithKeys(fn (OptionGroup $match) => [$match->id => $this->warning($match, $group)])->filter()->all(),
                'use' => $this->choice($row, $matches[$key], $taken ? $same : 'new'),
                'name' => $name,
                'prices' => $prices,
                'needed' => false,
            ];
        }
    }

    private function readProducts(array $input): void
    {
        $names = Product::pluck('name')->mapWithKeys(fn (string $name) => [Text::comparable($name) => true]);
        // Dòng sau đè dòng trước: có hai danh mục trùng tên thì lấy cái đang hiện.
        $existing = Category::orderBy('is_active')->orderByDesc('id')->get(['id', 'name', 'is_active'])
            ->keyBy(fn (Category $category) => Text::comparable($category->name));
        $attached = array_map(fn (array $row) => match ($row['use']) {
            'new' => (clone $row['group'])->setAttribute('name', $row['name']),
            'none', null => null,
            default => $row['matches']->find($row['use']),
        }, $this->groups);

        foreach ($this->template['categories'] as $c => $category) {
            $current = $existing->get(Text::comparable($category['name']));
            $products = [];
            foreach ($category['products'] as $key => $item) {
                $row = $input[$key] ?? null;
                $exists = $names->has(Text::comparable($item['name']));
                $price = $this->typed($row ?? [], 'price', $item['price']);
                $product = new Product([
                    'name' => $item['name'], 'price' => $this->price($price), 'image_style' => $category['image_style'],
                    'is_available' => false, 'sort_order' => (count($products) + 1) * 10,
                ]);
                // Món mới có trong mẫu sau khi mở form thì chưa có dòng nào, coi như ban đầu.
                $on = ! $exists && ($row === null || filter_var($row['on'] ?? false, FILTER_VALIDATE_BOOL));
                $groups = new Collection;
                foreach ($item['groups'] as $g) {
                    if ($attached[$g]) {
                        $groups->put($g, $attached[$g]);
                    }
                    $this->groups[$g]['needed'] = $this->groups[$g]['needed'] || $on;
                }
                $product->setRelation('optionGroups', $groups);
                $products[$key] = ['key' => $key, 'product' => $product, 'exists' => $exists, 'on' => $on, 'price' => $price]
                    + self::state($product, $current) + ['prices' => $this->prices($product)];
            }
            $this->categories[$c] = ['key' => $c, 'name' => $category['name'], 'existing' => $current, 'products' => $products];
        }
    }

    /** Khóa lựa chọn tính từ tên, để giá đã nhập theo đúng lựa chọn khi mẫu đổi thứ tự. */
    private function keyedByName(array $data): array
    {
        $keys = array_map(fn (array $option) => Str::slug($option['name']), $data['options']);
        if (in_array('', $keys, true) || count(array_unique($keys)) < count($keys)) {
            throw new LogicException("Mẫu {$this->key}: nhóm {$data['name']} có lựa chọn trùng khóa hoặc không có khóa.");
        }

        return ['options' => array_combine($keys, $data['options']), 'default' => isset($data['default']) ? $keys[$data['default']] : null] + $data;
    }

    /** @param  ?array  $row  Null khi form không có nhóm này: mẫu vừa thêm nó, hoặc chưa gửi gì. */
    private function choice(?array $row, Collection $matches, int|string|null $initial): int|string|null
    {
        $use = $row['use'] ?? null;
        // Ô tên chỉ có khi trùng tên. Thiếu nó là lúc mở form chưa trùng, nên chủ quán chưa được hỏi.
        if ($row === null || ($use === 'new' && $matches->isNotEmpty() && ! array_key_exists('name', $row))) {
            return $initial;
        }

        return in_array($use, ['new', 'none'], true) ? $use
            : $matches->first(fn (OptionGroup $match) => is_scalar($use) && (string) $use === (string) $match->id)?->id;
    }

    /** Những gì làm hai nhóm hỏi khách cùng một câu. Không kể thứ tự, phụ thu, chữ in, còn hay hết. */
    private function shape(OptionGroup $group): array
    {
        $names = $group->options->map(fn (Option $option) => Text::comparable($option->name))->all();
        sort($names, SORT_STRING);

        return [$group->is_multiple, $group->is_required, $group->max_select, $names];
    }

    private function warning(OptionGroup $match, OptionGroup $group): ?string
    {
        // Chỉ nhóm chọn một, bắt buộc mới chọn sẵn.
        $default = fn (OptionGroup $group) => $group->is_required && ! $group->is_multiple ? $group->options->firstWhere('is_default', true)?->name : null;
        [$theirs, $ours] = [$default($match), $default($group)];

        return match (true) {
            $ours === null || ! $match->is_required || $match->is_multiple => null,
            $theirs === null => 'Nhóm này không chọn sẵn, khách phải tự chọn.',
            Text::comparable($theirs) !== Text::comparable($ours) => "Nhóm này chọn sẵn {$theirs}, mẫu chọn sẵn {$ours}.",
            default => null,
        };
    }

    private function suggestName(string $name, callable $taken): string
    {
        for ($i = 1; ; $i++) {
            $suffix = ' ('.$this->template['name'].($i > 1 ? " $i" : '').')';
            $suggestion = rtrim(mb_substr($name, 0, 60 - mb_strlen($suffix))).$suffix;
            if (! $taken(Text::comparable($suggestion))) {
                return $suggestion;
            }
        }
    }

    /** @return list<array{name: ?string, total: int}> Theo nhóm bắt buộc đầu tiên có phụ thu, đã cộng phụ thu chọn sẵn của các nhóm khác. */
    private function prices(Product $product): array
    {
        $group = $product->optionGroups->first(fn (OptionGroup $group) => $group->is_required && $group->availableOptions()->max('price') > 0);
        if (! $group) {
            return [['name' => null, 'total' => $product->displayPrice()]];
        }
        $others = (clone $product)->setRelation('optionGroups', $product->optionGroups->reject(fn (OptionGroup $other) => $other === $group));

        return $group->availableOptions()->map(fn (Option $option) => ['name' => $option->name, 'total' => $others->displayPrice() + $option->price])->values()->all();
    }

    private function rows(mixed $value): array
    {
        return array_filter(is_array($value) ? $value : [], 'is_array');
    }

    /** Những gì đã gõ, kể cả ô để trống (Laravel đổi thành null). Không có ô đó hoặc sai kiểu thì lấy của mẫu. */
    private function typed(array $row, int|string $key, int|string $default): string
    {
        $value = array_key_exists($key, $row) ? $row[$key] : $default;

        return (string) ($value === null || is_scalar($value) ? $value : $default);
    }

    /** Cùng cách hiểu số nguyên với rule `integer` của form. */
    private function price(string $typed): int
    {
        return filter_var($typed, FILTER_VALIDATE_INT, ['options' => ['default' => 0, 'min_range' => 0, 'max_range' => self::MAX_PRICE]]);
    }
}
