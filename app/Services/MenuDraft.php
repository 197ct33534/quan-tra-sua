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
    /** Bằng mức form món và form nhóm cho nhập, và đủ nhỏ để cộng không bao giờ tràn số. */
    private const MAX_PRICE = 9999999999;

    private const MAX_EXTRA = 999999999;

    /** @var Collection<string, Collection<int, OptionGroup>> Nhóm dùng chung quán đang có, theo tên đã chuẩn hóa. */
    private Collection $shared;

    /** @var array<string, Collection<int, OptionGroup>> Theo khóa nhóm trong mẫu. */
    private array $matches = [];

    /** @var array<string, ?Category> Theo khóa danh mục trong mẫu. */
    private array $existing = [];

    /** @var array<string, array<string, bool>> Quán đã có món này chưa, theo khóa danh mục rồi khóa món. */
    private array $exists = [];

    private string $version;

    private array $groups = [];

    private array $categories = [];

    /**
     * @param  array  $template  Từ MenuTemplates.
     * @param  ?array  $input  Dữ liệu form thô, theo khóa của mẫu, kèm `version` của trang đã gửi nó. Null là chưa gửi gì. Sai kiểu hay khóa lạ thì bỏ qua.
     */
    public function __construct(private string $key, private array $template, ?array $input = null)
    {
        $this->readMenu();
        $this->version = $this->digest();
        $this->readGroups($this->rows($input['groups'] ?? null), ($input['version'] ?? null) === $this->version);
        $this->readProducts($this->rows($input['products'] ?? null));
    }

    /**
     * Theo khóa nhóm trong mẫu.
     *
     * - `group`: nhóm chưa lưu mang tên trong mẫu và phụ thu đã nhập, `options` theo khóa lựa chọn.
     * - `data`: đúng nhóm sẽ tạo khi `use` là `new`, để đưa thẳng vào OptionGroupWriter::save().
     * - `matches`: nhóm dùng chung quán đang có trùng tên. `same`: id nhóm tương đương khi có đúng một.
     * - `use`: `new`, `none`, id trong `matches`, hoặc null là chưa quyết định. Form có `version` cũ hoặc thiếu thì chỉ giữ id của `same`.
     * - `name`, `prices`: những gì ô nhập phải hiện lại, kể cả khi sai. Giá sai được tính là 0 và `priced` là false.
     * - `needed`: có món đang chọn dùng tới.
     *
     * @return array<string, array{key: string, own: bool, group: OptionGroup, data: array, matches: Collection<int, OptionGroup>, same: ?int, warnings: array<int, string>, use: int|string|null, name: string, prices: array<string, string>, priced: bool, needed: bool}>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * Danh mục và món theo khóa trong mẫu. `optionGroups` của món theo khóa nhóm, đúng thứ tự khách thấy;
     * nhóm chưa quyết định hoặc không dùng thì không có mặt.
     *
     * `price` là những gì ô nhập phải hiện lại, `prices` là giá khách trả. `priced` false là giá món hoặc phụ thu của
     * một nhóm sẽ tạo đang sai, nên `prices` không dùng được.
     *
     * @return array<string, array{key: string, name: string, existing: ?Category, products: array<string, array{key: string, product: Product, exists: bool, on: bool, price: string, priced: bool, state: string, reason: string, prices: list<array{name: ?string, total: int, from: bool}>}>}>
     */
    public function categories(): array
    {
        return $this->categories;
    }

    /** Mã của mẫu và những gì quán đang có mà trang xem trước hiện ra. Không phụ thuộc vào những gì đang nhập. */
    public function version(): string
    {
        return $this->version;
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

    /** Những gì quán đang có trùng tên với mẫu. So tên trong PHP vì MySQL và SQLite so chữ có dấu khác nhau. */
    private function readMenu(): void
    {
        $this->shared = OptionGroup::shared()->orderBy('id')->get()->groupBy(fn (OptionGroup $group) => Text::comparable($group->name));
        foreach ($this->template['groups'] as $key => $preset) {
            $this->matches[$key] = ($preset['own'] ?? false) ? new Collection : $this->shared->get(Text::comparable($preset['name']), new Collection);
        }
        (new Collection(Arr::collapse($this->matches)))->load('options');

        // Dòng sau đè dòng trước: có hai danh mục trùng tên thì lấy cái đang hiện, rồi tới cái có trước.
        $categories = Category::orderBy('is_active')->orderByDesc('id')->get(['id', 'name', 'is_active'])
            ->keyBy(fn (Category $category) => Text::comparable($category->name));
        $products = Product::pluck('name')->mapWithKeys(fn (string $name) => [Text::comparable($name) => true]);
        foreach ($this->template['categories'] as $key => $category) {
            $this->existing[$key] = $categories->get(Text::comparable($category['name']));
            $this->exists[$key] = array_map(fn (array $item) => $products->has(Text::comparable($item['name'])), $category['products']);
        }
    }

    private function digest(): string
    {
        return Digest::of([
            $this->key,
            $this->template,
            array_map(fn (?Category $category) => $category?->only(['id', 'name', 'is_active']), $this->existing),
            $this->exists,
            array_map(fn (Collection $matches) => $matches->map(fn (OptionGroup $group) => [
                $group->only(['id', 'name', 'is_multiple', 'is_required', 'max_select']),
                $group->options->map(fn (Option $option) => $option->only(['id', 'name', 'price', 'is_available', 'is_default']))->all(),
            ])->all(), $this->matches),
        ]);
    }

    /** @param  bool  $fresh  Quán và mẫu vẫn y như lúc chủ quán mở form. */
    private function readGroups(array $input, bool $fresh): void
    {
        foreach ($this->template['groups'] as $key => $preset) {
            $row = $input[$key] ?? null;
            $matches = $this->matches[$key];
            $data = $this->keyedByName(OptionGroupWriter::fromPreset($preset));
            $typed = is_array($row['prices'] ?? null) ? $row['prices'] : [];
            $prices = [];
            $priced = true;
            foreach ($data['options'] as $o => $option) {
                $prices[$o] = $this->typed($typed, $o, $option['price']);
                $price = $this->price($prices[$o], self::MAX_EXTRA);
                $priced = $priced && $price !== null;
                $data['options'][$o]['price'] = $price ?? 0;
            }
            $group = OptionGroupWriter::draft($data);
            $same = $matches->filter(fn (OptionGroup $match) => $this->shape($match) === $this->shape($group));
            $same = $same->count() === 1 ? $same->first()->id : null;
            $taken = $matches->isNotEmpty();
            $name = $taken ? $this->typed($row ?? [], 'name', $this->suggestName($preset['name'], $this->shared->has(...))) : $preset['name'];

            $this->groups[$key] = [
                'key' => $key,
                'own' => $preset['own'] ?? false,
                'group' => $group,
                'data' => ['name' => $name] + $data,
                'matches' => $matches,
                'same' => $same,
                'warnings' => $matches->mapWithKeys(fn (OptionGroup $match) => [$match->id => $this->warning($match, $group)])->filter()->all(),
                'use' => $this->choice($row, $fresh ? $matches->modelKeys() : [$same], $taken, $taken ? $same : 'new'),
                'name' => $name,
                'prices' => $prices,
                'priced' => $priced,
                'needed' => false,
            ];
        }
    }

    private function readProducts(array $input): void
    {
        $attached = array_map(fn (array $row) => match ($row['use']) {
            'new' => (clone $row['group'])->setAttribute('name', $row['name']),
            'none', null => null,
            default => $row['matches']->find($row['use']),
        }, $this->groups);

        foreach ($this->template['categories'] as $c => $category) {
            $current = $this->existing[$c];
            $products = [];
            foreach ($category['products'] as $key => $item) {
                $row = $input[$key] ?? null;
                $exists = $this->exists[$c][$key];
                $typed = $this->typed($row ?? [], 'price', $item['price']);
                $price = $this->price($typed, self::MAX_PRICE);
                $priced = $price !== null;
                $product = new Product([
                    'name' => $item['name'], 'description' => $item['description'] ?? null, 'price' => $price ?? 0, 'image_style' => $category['image_style'],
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
                    $priced = $priced && ($this->groups[$g]['use'] !== 'new' || $this->groups[$g]['priced']);
                }
                $product->setRelation('optionGroups', $groups);
                $products[$key] = ['key' => $key, 'product' => $product, 'exists' => $exists, 'on' => $on, 'price' => $typed, 'priced' => $priced]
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

    /**
     * @param  ?array  $row  Null khi form không có nhóm này: mẫu vừa thêm nó, hoặc chưa gửi gì.
     * @param  list<?int>  $ids  Nhóm đang có mà form được phép trỏ tới. Quán vừa đổi thì chỉ còn nhóm tương đương:
     *                           form gửi cùng một id dù máy chọn sẵn hay chủ quán tự chọn, nên không biết đã ai xem nội dung mới chưa.
     */
    private function choice(?array $row, array $ids, bool $taken, int|string|null $initial): int|string|null
    {
        $use = $row['use'] ?? null;
        // Ô tên chỉ có khi trùng tên. Thiếu nó là lúc mở form chưa trùng, nên chủ quán chưa được hỏi.
        if ($row === null || ($use === 'new' && $taken && ! array_key_exists('name', $row))) {
            return $initial;
        }
        if (in_array($use, ['new', 'none'], true)) {
            return $use;
        }

        return Arr::first(array_filter($ids), fn (int $id) => is_scalar($use) && (string) $use === (string) $id);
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

    /**
     * Theo nhóm bắt buộc đầu tiên có phụ thu, đã cộng phụ thu chọn sẵn của các nhóm khác.
     * `from`: còn nhóm khác khách phải tự chọn, nên giá này là thấp nhất.
     *
     * @return list<array{name: ?string, total: int, from: bool}>
     */
    private function prices(Product $product): array
    {
        $group = $product->optionGroups->first(fn (OptionGroup $group) => $group->is_required && $group->availableOptions()->max('price') > 0);
        if (! $group) {
            return [['name' => null, 'total' => $product->displayPrice(), 'from' => $product->hasFromPrice()]];
        }
        $others = (clone $product)->setRelation('optionGroups', $product->optionGroups->reject(fn (OptionGroup $other) => $other === $group));

        return $group->availableOptions()->map(fn (Option $option) => [
            'name' => $option->name, 'total' => $others->displayPrice() + $option->price, 'from' => $others->hasFromPrice(),
        ])->values()->all();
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

    /** Null khi giá sai. Cùng cách hiểu số nguyên với rule `integer` của form. */
    private function price(string $typed, int $max): ?int
    {
        return filter_var($typed, FILTER_VALIDATE_INT, ['options' => ['default' => null, 'min_range' => 0, 'max_range' => $max]]);
    }
}
