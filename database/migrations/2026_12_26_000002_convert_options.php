<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chuyển size, đường, đá, độ cay, topping và mọi dòng đơn cũ sang nhóm lựa chọn, rồi đọc lại và đối chiếu
 * với bảng, cột cũ trước khi ghi nhận. Lệch một chỗ thì dừng và hoàn tác tất cả.
 *
 * Tệp này tự mang cách in và danh sách mức cũ, không gọi model, service hay config, để chạy đúng dù code về sau đổi.
 *
 * @can-kiem-tra
 */
return new class extends Migration
{
    /** Dòng trong bảng settings ghi id đơn cuối cùng trước khi chuyển. */
    private const MARK = 'options_converted_after_order';

    private const LEVELS = ['Đường' => [100, 70, 50, 30, 0], 'Đá' => [100, 70, 50, 0]];

    private const SPICES = ['none' => 'Không cay', 'mild' => 'Cay ít', 'medium' => 'Cay vừa', 'hot' => 'Cay nhiều'];

    private const POSITIONS = ['Size' => 10, 'Đường' => 20, 'Đá' => 30, 'Topping' => 40, 'Độ cay' => 10];

    private const MAX_PRICE = 4294967295; // cột `options.price` là số nguyên không dấu 32 bit

    private const MAX_REPORTED = 50;

    /**
     * Kết quả đúng của các nhóm có sẵn, viết riêng để đối chiếu. Đừng tính từ các hằng số ở trên, vì như vậy một mức
     * bị thiếu ở trên sẽ thiếu ở cả hai vế. Mỗi nhóm: chọn nhiều, bắt buộc, tối đa, thứ tự, rồi từng lựa chọn
     * gồm tên, chữ in, phụ thu, còn bán, mặc định.
     */
    private const EXPECTED_GROUPS = [
        'Đường' => [false, true, null, 20, [
            ['100%', '100% Đường', 0, true, true],
            ['70%', '70% Đường', 0, true, false],
            ['50%', '50% Đường', 0, true, false],
            ['30%', '30% Đường', 0, true, false],
            ['Không đường', null, 0, true, false],
        ]],
        'Đá' => [false, true, null, 30, [
            ['100%', '100% Đá', 0, true, true],
            ['70%', '70% Đá', 0, true, false],
            ['50%', '50% Đá', 0, true, false],
            ['Không đá', null, 0, true, false],
        ]],
        'Độ cay' => [false, true, null, 10, [
            ['Không cay', null, 0, true, true],
            ['Cay ít', null, 0, true, false],
            ['Cay vừa', null, 0, true, false],
            ['Cay nhiều', null, 0, true, false],
        ]],
    ];

    /** @var list<array{order: int, item: string, id: int, reason: string}> Các dòng đơn lỗi, chỉ giữ 50 dòng đầu. */
    private array $badLines = [];

    private int $badCount = 0;

    public function up(): void
    {
        if ($this->lastOldOrder() !== null || DB::table('option_groups')->exists() || DB::table('order_items')->whereNotNull('options')->exists()) {
            throw new RuntimeException('Dữ liệu cũ đã được chuyển sang nhóm lựa chọn rồi. Chuyển lần nữa sẽ trùng nhóm và ghi đè đơn mới, nên không làm gì.');
        }

        // MySQL không bọc migration trong transaction, nên tự mở.
        $summary = DB::transaction(function () {
            $before = $this->totals();
            // Mốc phân biệt đơn cũ với đơn đặt sau nâng cấp. Không nhìn nội dung đơn được: nước đóng chai bán sau
            // nâng cấp và đơn đời đầu không ghi size đều có `options` là `[]`.
            DB::table('settings')->insert(['key' => self::MARK, 'value' => (string) (int) DB::table('orders')->max('id')]);
            $this->convertOrders($this->convertMenu());

            foreach ($this->totals() as $name => $total) {
                if ($total !== $before[$name]) {
                    throw new RuntimeException("{$name} lệch sau khi chuyển: trước là {$before[$name]}, sau là {$total}. Đã hoàn tác, chưa có gì được chuyển.");
                }
            }
            $this->checkMenu();

            return $before + ['Số nhóm' => DB::table('option_groups')->count(), 'Số lựa chọn' => DB::table('options')->count()] + $this->checkOrders();
        });

        if ($summary['Số món'] || $summary['Số đơn'] || $summary['Số nhóm']) {
            $this->printSummary($summary);
        }

        // Đơn đặt trong lúc chuyển thì transaction ở trên không thấy, chỉ đếm được sau khi ghi nhận.
        $missed = DB::table('order_items')->whereNull('options')->count();
        if ($missed > 0) {
            echo "\n  CẢNH BÁO: có {$missed} dòng đơn được ghi trong lúc đang chuyển dữ liệu nên chưa có lựa chọn món.\n"
                ."  Tem và bill của các dòng này sẽ thiếu size, đường, đá, topping. Tìm chúng bằng: order_items có options là NULL.\n"
                ."  Nâng cấp phải chạy bằng ./deploy.sh, để quán ngưng nhận đơn trong lúc chuyển.\n\n";
        }
    }

    public function down(): void
    {
        // Phải tự từ chối ở đây chứ không để 000001: `down()` chạy xong là Laravel xóa migration này khỏi lịch sử,
        // dù 000001 từ chối ngay sau đó, và lần migrate sau sẽ chuyển dữ liệu lần nữa.
        $lastOldOrder = $this->lastOldOrder();
        if ($lastOldOrder === null) {
            throw new RuntimeException('Không quay lui được: không còn dấu mốc '.self::MARK.' trong bảng settings nên không biết đơn nào đặt sau khi nâng cấp. Xem mục Quay lui trong DEPLOYMENT.md.');
        }
        $newOrders = DB::table('orders')->where('id', '>', $lastOldOrder)->count();

        if ($newOrders > 0) {
            throw new RuntimeException("Không quay lui được: đã có {$newOrders} đơn đặt sau khi nâng cấp, quay lui thì các đơn đó sẽ mất chi tiết món khách chọn. Xem mục Quay lui trong DEPLOYMENT.md.");
        }

        DB::transaction(function () {
            foreach (['option_group_product', 'options', 'option_groups'] as $table) {
                DB::table($table)->delete(); // không dùng truncate: trên MySQL nó kết thúc transaction
            }
            DB::table('order_items')->whereNotNull('options')->update(['options' => null]);
            DB::table('products')->update(['image_style' => 'default']);
            DB::table('settings')->where('key', self::MARK)->delete();
        });
    }

    /** Id đơn cuối cùng trước khi chuyển, 0 khi chưa có đơn nào. Null khi chưa chuyển. */
    private function lastOldOrder(): ?int
    {
        $value = DB::table('settings')->where('key', self::MARK)->value('value');

        return $value === null ? null : (int) $value;
    }

    /** @return array<string, int|string> */
    private function totals(): array
    {
        return [
            'Số món' => DB::table('products')->count(),
            'Số đơn' => DB::table('orders')->count(),
            'Số dòng đơn' => DB::table('order_items')->count(),
            'Tổng tiền các đơn' => $this->vnd(DB::table('orders')->sum('total')),
        ];
    }

    /**
     * Tạo nhóm và gắn vào món. `products` là các nhóm của từng món, với id lựa chọn theo mã cũ; `shared` là id
     * các nhóm dùng chung; `sizes` là tên size theo món và mã.
     *
     * @return array{products: array<int, array<string, array{id: int, options: array<int|string, int>}>>, shared: array<string, int>, sizes: array<int, array<int|string, string>>}
     */
    private function convertMenu(): array
    {
        [$drinks, $others] = DB::table('products')->orderBy('id')->get(['id', 'has_options'])->partition(fn ($product) => (bool) $product->has_options);
        $toppings = DB::table('toppings')->orderBy('name')->orderBy('id')->get();
        $sizes = DB::table('product_sizes')->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $this->checkPrices();

        $shared = [];
        if ($drinks->isNotEmpty()) {
            foreach (self::LEVELS as $name => $levels) {
                $shared[$name] = $this->createGroup($name, collect($levels)->mapWithKeys(fn (int $level) => [$level => $this->levelText($level, $name)]));
            }
        }
        if ($drinks->isNotEmpty() || $toppings->isNotEmpty()) {
            $shared['Topping'] = $this->createGroup('Topping', $toppings->mapWithKeys(fn ($topping) => [
                $topping->id => [$topping->name, null, (int) $topping->price, (bool) $topping->is_active],
            ]), multiple: true);
        }
        if ($others->isNotEmpty()) {
            $shared['Độ cay'] = $this->createGroup('Độ cay', collect(self::SPICES)->map(fn (string $name) => [$name, null]));
        }

        $menu = ['products' => [], 'shared' => array_map(fn (array $group) => $group['id'], $shared), 'sizes' => []];
        foreach ($drinks as $product) {
            $own = $sizes->get($product->id, collect())->keyBy('code');
            $menu['sizes'][$product->id] = $own->map(fn ($size) => $size->label)->all();
            $menu['products'][$product->id] = [
                'Size' => $this->createGroup('Size', $own->map(fn ($size) => [$size->label, 'Size '.$size->code, (int) $size->price]), $product->id),
                'Đường' => $shared['Đường'], 'Đá' => $shared['Đá'], 'Topping' => $shared['Topping'],
            ];
        }
        foreach ($others as $product) {
            $menu['products'][$product->id] = ['Độ cay' => $shared['Độ cay']];
        }

        $rows = collect($menu['products'])->flatMap(fn (array $groups, int $product) => collect($groups)->map(fn (array $group, string $name) => [
            'product_id' => $product, 'option_group_id' => $group['id'], 'sort_order' => self::POSITIONS[$name],
        ])->values());
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('option_group_product')->insert($chunk->values()->all());
        }

        DB::table('products')->where('has_options', true)->update(['image_style' => 'cup']);
        DB::table('products')->where('has_options', false)->update(['image_style' => 'plate']);

        return $menu;
    }

    /** Bảng cũ chứa được số tiền mà cột mới không chứa được. Dừng sớm để nêu được tên món. */
    private function checkPrices(): void
    {
        $outside = fn ($query, string $column) => $query->where($column, '<', 0)->orWhere($column, '>', self::MAX_PRICE);
        $bad = DB::table('product_sizes')->join('products', 'products.id', '=', 'product_sizes.product_id')->where('products.has_options', true)
            ->where(fn ($query) => $outside($query, 'product_sizes.price'))->orderBy('product_sizes.id')
            ->get(['products.name', 'product_sizes.label', 'product_sizes.price'])
            ->map(fn ($size) => "- Món {$size->name}, size {$size->label}: {$this->vnd($size->price)}")
            ->concat(DB::table('toppings')->where(fn ($query) => $outside($query, 'price'))->orderBy('id')->get(['name', 'price'])
                ->map(fn ($topping) => "- Topping {$topping->name}: {$this->vnd($topping->price)}"));

        if ($bad->isNotEmpty()) {
            throw new RuntimeException("Phụ thu phải từ 0đ đến {$this->vnd(self::MAX_PRICE)}. Chưa có gì được chuyển. Sửa giá các mục này rồi chạy lại:\n".$this->capped($bad->all(), $bad->count(), 'mục'));
        }
    }

    /**
     * Nhóm chọn một thì bắt buộc và lựa chọn đầu tiên là mặc định, đúng như trước nâng cấp.
     *
     * @param  Collection<int|string, array{0: string, 1: ?string, 2?: int, 3?: bool}>  $options  Tên, chữ in, phụ thu, còn bán; khóa là mã cũ.
     * @return array{id: int, options: array<int|string, int>}
     */
    private function createGroup(string $name, Collection $options, ?int $productId = null, bool $multiple = false): array
    {
        $time = ['created_at' => now(), 'updated_at' => now()];
        $group = DB::table('option_groups')->insertGetId([
            'product_id' => $productId, 'name' => $name, 'is_multiple' => $multiple, 'is_required' => ! $multiple, 'sort_order' => self::POSITIONS[$name],
        ] + $time);

        $ids = [];
        foreach ($options as $key => $option) {
            $ids[$key] = DB::table('options')->insertGetId([
                'option_group_id' => $group, 'name' => $option[0], 'label' => $option[1], 'price' => $option[2] ?? 0,
                'is_available' => $option[3] ?? true, 'is_default' => ! $multiple && $ids === [], 'sort_order' => count($ids),
            ] + $time);
        }

        return ['id' => $group, 'options' => $ids];
    }

    private function convertOrders(array $menu): void
    {
        $this->oldLines()->chunkById(500, function (Collection $lines) use ($menu) {
            foreach ($lines as $line) {
                $this->collectBad($line, fn () => DB::table('order_items')->where('id', $line->id)->update([
                    'options' => json_encode($this->lineOptions($line, $menu), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]));
            }
        });
        $this->stopIfBad('không chuyển được');
    }

    /** Bản chụp của một dòng đơn. Topping giữ thứ tự lúc bán vì tem in theo thứ tự đó. */
    private function lineOptions(object $line, array $menu): array
    {
        $toppings = $this->oldToppings($line);
        $hasSize = $line->size !== null && $line->size !== '';

        // Đơn cũ chỉ lưu tổng phụ thu và giá từng topping, phần còn lại là của size.
        $rest = (int) $line->options_fee - array_sum(array_column($toppings, 'price'));
        $unpriced = collect($toppings)->first(fn (array $topping) => $topping['price'] === null); // giá 0 là topping tặng, không phải thiếu giá
        if ($rest < 0) {
            $this->stop('options_fee, toppings', "phụ thu đã thu {$this->vnd($line->options_fee)} nhỏ hơn tổng giá topping {$this->vnd($line->options_fee - $rest)}");
        }
        if ($rest > 0 && $unpriced) {
            $this->stop('toppings', "topping {$unpriced['name']} thiếu giá, không biết {$this->vnd($rest)} còn lại là của size hay của topping");
        }
        if ($rest > 0 && ! $hasSize) {
            $this->stop('options_fee', "phụ thu {$this->vnd($rest)} không thuộc topping nào mà dòng này không có size");
        }

        $offered = $menu['products'][$line->product_id] ?? [];
        // Chỉ có id khi món đó hiện vẫn có đúng lựa chọn này.
        $option = fn (string $group, int|string|null $key, string $name, ?string $label = null, int $price = 0) => [
            'group_id' => $offered[$group]['id'] ?? $menu['shared'][$group] ?? null, 'group' => $group, 'multiple' => $group === 'Topping',
            'id' => $offered[$group]['options'][$key] ?? null, 'name' => $name, 'label' => $label, 'price' => $price,
        ];

        $options = [];
        if ($line->size === '0') {
            // Tem cũ không in mã size "0". Có phụ thu thì giữ một lựa chọn không có chữ để khỏi mất số tiền.
            if ($rest > 0) {
                $options[] = $option('Size', '0', '', null, $rest);
            }
        } elseif ($hasSize) {
            // Size đã xóa thì đơn chỉ còn mã.
            $options[] = $option('Size', $line->size, $menu['sizes'][$line->product_id][$line->size] ?? $line->size, 'Size '.$line->size, $rest);
        }
        foreach (['Đường' => $line->sugar, 'Đá' => $line->ice] as $group => $level) {
            if ($level !== null) {
                $options[] = $option($group, (int) $level, ...$this->levelText((int) $level, $group));
            }
        }
        if ($line->spice !== null && $line->spice !== '') {
            $options[] = $option('Độ cay', $line->spice, self::SPICES[$line->spice] ?? $this->stop('spice', "mức cay \"{$line->spice}\" không có trong danh sách cũ"));
        }
        foreach ($toppings as $topping) {
            $options[] = $option('Topping', $topping['id'] ?? '', $topping['name'], null, $topping['price'] ?? 0);
        }

        return $options;
    }

    /**
     * @return list<array{id: ?int, name: string, price: ?int}> `price` null là đơn cũ không ghi giá.
     */
    private function oldToppings(object $line): array
    {
        $toppings = $line->toppings === null || $line->toppings === 'null' ? [] : json_decode($line->toppings, true);
        if (! is_array($toppings)) {
            $this->stop('toppings', 'không đọc được danh sách topping');
        }

        return array_map(function ($topping) {
            $name = is_array($topping) && is_string($topping['name'] ?? null) ? $topping['name'] : '';
            if ($name === '') {
                $this->stop('toppings', 'có topping không có tên');
            }
            $price = $topping['price'] ?? null;
            $amount = $price === null ? null : filter_var($price, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($amount === false) {
                $this->stop('toppings', "giá của topping {$name} không phải số tiền hợp lệ");
            }

            return ['id' => filter_var($topping['id'] ?? null, FILTER_VALIDATE_INT) ?: null, 'name' => $name, 'price' => $amount];
        }, array_values($toppings));
    }

    /** @return array{string, ?string} Tên và chữ in của một mức đường hay đá. */
    private function levelText(int $level, string $group): array
    {
        return $level === 0 ? ['Không '.mb_strtolower($group), null] : ["{$level}%", "{$level}% {$group}"];
    }

    /** Đọc lại mọi nhóm, lựa chọn vừa tạo và cách gắn vào từng món, so với thực đơn tính theo cách cũ. */
    private function checkMenu(): void
    {
        $sizes = DB::table('product_sizes')->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $toppings = DB::table('toppings')->orderBy('name')->orderBy('id')->get();
        $products = DB::table('products')->orderBy('id')->get(['id', 'name', 'price', 'has_options', 'image_style']);

        $options = DB::table('options')->orderBy('sort_order')->orderBy('id')->get()->groupBy('option_group_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($row) => [$row->name, $row->label, (int) $row->price, (bool) $row->is_available, (bool) $row->is_default])->all())->all();
        $groups = DB::table('option_groups')->orderBy('id')->get();
        $content = fn (object $group) => [
            (bool) $group->is_multiple, (bool) $group->is_required, $group->max_select, (int) $group->sort_order, $options[$group->id] ?? [],
        ];

        // Nhóm dùng chung: đúng những nhóm cần có, mỗi tên một nhóm.
        $hasDrinks = $products->contains(fn ($product) => (bool) $product->has_options);
        $hasOthers = $products->contains(fn ($product) => ! $product->has_options);
        $expected = array_filter([
            'Đường' => $hasDrinks ? [self::EXPECTED_GROUPS['Đường']] : null,
            'Đá' => $hasDrinks ? [self::EXPECTED_GROUPS['Đá']] : null,
            'Độ cay' => $hasOthers ? [self::EXPECTED_GROUPS['Độ cay']] : null,
            'Topping' => $hasDrinks || $toppings->isNotEmpty() ? [[true, false, null, 40, $toppings
                ->map(fn ($topping) => [$topping->name, null, (int) $topping->price, (bool) $topping->is_active, false])->all()]] : null,
        ]);
        $actual = $groups->whereNull('product_id')->groupBy('name')->map(fn (Collection $same) => $same->map($content)->values()->all())->all();
        foreach (array_keys($expected + $actual) as $name) {
            $this->same("Nhóm {$name}", $expected[$name] ?? [], $actual[$name] ?? []);
        }

        $owned = $groups->whereNotNull('product_id')->groupBy('product_id');
        $groupsById = $groups->keyBy('id');
        $attached = DB::table('option_group_product')->orderBy('sort_order')->orderBy('option_group_id')->get()->groupBy('product_id');
        foreach ($products as $product) {
            $drink = (bool) $product->has_options;
            $own = $drink ? $sizes->get($product->id, collect())->values() : collect();
            $mine = $attached->get($product->id, collect());
            $facts = [
                'size' => [
                    $drink ? [['Size', false, true, null, 10, $own->map(fn ($size, int $i) => [$size->label, "Size {$size->code}", (int) $size->price, true, $i === 0])->all()]] : [],
                    $owned->get($product->id, collect())->map(fn ($group) => [$group->name, ...$content($group)])->values()->all(),
                ],
                'các nhóm' => [
                    $drink ? [['Size', 10, true], ['Đường', 20, false], ['Đá', 30, false], ['Topping', 40, false]] : [['Độ cay', 10, false]],
                    $mine->map(fn ($row) => [$groupsById[$row->option_group_id]->name, (int) $row->sort_order, $groupsById[$row->option_group_id]->product_id === $product->id])->all(),
                ],
                'giá hiển thị' => [
                    (int) $product->price + (int) $own->first()?->price,
                    (int) $product->price + $mine->sum(fn ($row) => $this->shownSurcharge($groupsById[$row->option_group_id], $options[$row->option_group_id] ?? [])),
                ],
                'lựa chọn mặc định' => [
                    $drink ? [...$own->take(1)->map(fn ($size) => "Size {$size->code}"), '100% Đường', '100% Đá'] : ['Không cay'],
                    $mine->flatMap(fn ($row) => array_filter($options[$row->option_group_id] ?? [], fn (array $option) => $option[4]))
                        ->map(fn (array $option) => $option[1] ?? $option[0])->values()->all(),
                ],
                'kiểu ảnh' => [$drink ? 'cup' : 'plate', $product->image_style],
            ];
            foreach ($facts as $what => [$old, $new]) {
                $this->same("Món {$product->name} (mã {$product->id})", $old, $new, " {$what}");
            }
        }
    }

    /** Phụ thu cộng vào giá hiển thị: mặc định còn bán của nhóm bắt buộc, không có thì mức thấp nhất còn bán. */
    private function shownSurcharge(object $group, array $options): int
    {
        $available = $group->is_required ? array_filter($options, fn (array $option) => $option[3]) : [];
        $default = array_filter($available, fn (array $option) => $option[4]);

        return $available ? min(array_column($default ?: $available, 2)) : 0;
    }

    private function same(string $who, mixed $old, mixed $new, string $what = ''): void
    {
        if ($old !== $new) {
            [$was, $is] = array_map(fn ($value) => json_encode($value, JSON_UNESCAPED_UNICODE), [$old, $new]);
            throw new RuntimeException("{$who} lệch{$what} sau khi chuyển: trước là {$was}, sau là {$is}. Đã hoàn tác, chưa có gì được chuyển.");
        }
    }

    /**
     * Từng dòng đơn: đọc lại JSON, so chữ trên tem, tiền phụ thu và lựa chọn mà nó trỏ tới.
     *
     * @return array<string, int>
     */
    private function checkOrders(): array
    {
        $drinks = DB::table('products')->pluck('has_options', 'id')->map(fn ($value) => (bool) $value)->all();
        $sizes = DB::table('product_sizes')->get(['product_id', 'code', 'label'])->mapWithKeys(fn ($size) => ["{$size->product_id}|{$size->code}" => $size->label])->all();
        $toppingNames = DB::table('toppings')->pluck('name', 'id')->all();
        $options = DB::table('options')->get(['id', 'option_group_id', 'name', 'label'])->keyBy('id')->all();
        $attached = DB::table('option_group_product')->get(['product_id', 'option_group_id'])->mapWithKeys(fn ($row) => ["{$row->product_id}|{$row->option_group_id}" => true])->all();
        $missing = $unpriced = 0;

        $this->oldLines('options')->chunkById(500, function (Collection $lines) use ($drinks, $sizes, $toppingNames, $options, $attached, &$missing, &$unpriced) {
            foreach ($lines as $line) {
                $this->collectBad($line, function () use ($line, $drinks, $sizes, $toppingNames, $options, $attached, &$missing, &$unpriced) {
                    $chosen = json_decode($line->options ?? '', true);
                    if (! is_array($chosen)) {
                        $this->stop('size, toppings', 'chưa được chuyển');
                    }

                    [$old, $new] = [$this->oldLabel($line), $this->newLabel($chosen)];
                    if ($old !== $new) {
                        $this->stop('size, sugar, ice, spice, toppings', "chữ trên tem trước là \"{$old}\", sau khi chuyển là \"{$new}\"");
                    }
                    $fee = array_sum(array_column($chosen, 'price'));
                    if ($fee !== (int) $line->options_fee) {
                        $this->stop('options_fee, toppings', "phụ thu đã thu {$this->vnd($line->options_fee)}, sau khi chuyển là {$this->vnd($fee)}");
                    }

                    // Tổng đúng vẫn có thể chia sai giữa size và topping.
                    $toppings = $this->oldToppings($line);
                    $sizeFee = (int) $line->options_fee - array_sum(array_column($toppings, 'price'));
                    $parts = [
                        ...($sizeFee > 0 || $line->size ? [['Size', false, $sizeFee]] : []),
                        ...($line->sugar !== null ? [['Đường', false, 0]] : []),
                        ...($line->ice !== null ? [['Đá', false, 0]] : []),
                        ...($line->spice ? [['Độ cay', false, 0]] : []),
                        ...array_map(fn (array $topping) => ['Topping', true, (int) $topping['price']], $toppings),
                    ];
                    $newParts = array_map(fn (array $entry) => [$entry['group'], $entry['multiple'], $entry['price']], $chosen);
                    if ($newParts !== $parts) {
                        [$was, $is] = array_map(fn (array $list) => implode(', ', array_map(fn (array $part) => "{$part[0]} {$this->vnd($part[2])}", $list)), [$parts, $newParts]);
                        $this->stop('options_fee, toppings', "phụ thu từng phần trước là {$was}, sau khi chuyển là {$is}");
                    }

                    // Id sai hay mất không làm đổi chữ trên tem, chỉ lộ ra khi khách đặt lại đơn, nên phải so riêng.
                    $drink = $drinks[$line->product_id] ?? null;
                    $sold = $toppings;
                    foreach ($chosen as $entry) {
                        $topping = $entry['multiple'] ? array_shift($sold) : null;
                        $stillOffered = match ($entry['group']) {
                            'Size' => $drink === true && isset($sizes["{$line->product_id}|{$line->size}"]),
                            'Đường' => $drink === true && in_array((int) $line->sugar, [100, 70, 50, 30, 0], true),
                            'Đá' => $drink === true && in_array((int) $line->ice, [100, 70, 50, 0], true),
                            'Topping' => $drink === true && isset($toppingNames[$topping['id'] ?? '']),
                            'Độ cay' => $drink === false,
                        };
                        $option = $options[$entry['id'] ?? ''] ?? null;
                        $expected = match ($entry['group']) {
                            'Size' => [$sizes["{$line->product_id}|{$line->size}"] ?? null, "Size {$line->size}"],
                            'Topping' => [$toppingNames[$topping['id'] ?? ''] ?? null, null],
                            default => [$entry['name'], $entry['label']],
                        };
                        $right = $stillOffered
                            ? $option && $option->option_group_id === $entry['group_id'] && isset($attached["{$line->product_id}|{$entry['group_id']}"])
                                && [$option->name, $option->label] === $expected
                                && ($entry['group'] !== 'Size' || $line->size === '0' || $entry['name'] === $option->name)
                            : $entry['id'] === null;
                        if (! $right) {
                            $this->stop('product_id, size, sugar, ice, spice, toppings', "lựa chọn \"{$entry['name']}\" không trỏ đúng tới thực đơn mới");
                        }
                    }

                    $missing += (int) in_array(null, array_column($chosen, 'id'), true);
                    $unpriced += (int) in_array(null, array_column($toppings, 'price'), true);
                });
            }
        });
        $this->stopIfBad('không khớp sau khi chuyển');

        return ['Dòng đơn có lựa chọn không còn tồn tại' => $missing, 'Dòng đơn có topping thiếu giá' => $unpriced];
    }

    private function oldLines(string ...$more)
    {
        return DB::table('order_items')->select(['id', 'order_id', 'product_id', 'product_name', 'size', 'sugar', 'ice', 'spice', 'toppings', 'options_fee', ...$more]);
    }

    /** Bản chép nguyên cách in tem trước nâng cấp (`OrderItem::variantLine`). Đừng sửa theo code mới. */
    private function oldLabel(object $line): string
    {
        $level = fn (?int $value, string $what) => $value === null ? null : ($value === 0 ? "Không $what" : $value.'% '.mb_convert_case($what, MB_CASE_TITLE));
        $toppings = collect(json_decode($line->toppings ?? '[]', true) ?? [])->pluck('name')->join(', ');

        return collect([
            $line->size ? 'Size '.$line->size : null,
            $level($line->sugar, 'đường'),
            $level($line->ice, 'đá'),
            self::SPICES[$line->spice] ?? null,
            $toppings !== '' ? 'Topping '.$toppings : null,
        ])->filter()->join(' | ');
    }

    /** Quy tắc in mới: nhóm chọn một in chữ in hoặc tên, nhóm chọn nhiều thêm tên nhóm ở trước. Không có chữ thì bỏ qua. */
    private function newLabel(array $options): string
    {
        return collect($options)->groupBy('group')->map(function (Collection $chosen, string $group) {
            $text = $chosen->map(fn (array $option) => filled($option['label']) ? $option['label'] : $option['name'])->join(', ');

            return $chosen[0]['multiple'] ? "{$group} {$text}" : $text;
        })->filter(fn (string $text) => $text !== '')->join(' | ');
    }

    /** Dòng đơn đang xét bị lỗi. `collectBad` ghi lại rồi xét tiếp dòng sau, để người nâng cấp thấy hết lỗi trong một lần. */
    private function stop(string $columns, string $reason): never
    {
        throw new DomainException("{$reason}. Xem cột {$columns}");
    }

    private function collectBad(object $line, Closure $work): void
    {
        try {
            $work();
        } catch (DomainException $e) {
            if (++$this->badCount <= self::MAX_REPORTED) {
                $this->badLines[] = ['order' => $line->order_id, 'item' => $line->product_name, 'id' => $line->id, 'reason' => $e->getMessage()];
            }
        }
    }

    private function stopIfBad(string $problem): void
    {
        if ($this->badCount === 0) {
            return;
        }
        $codes = DB::table('orders')->whereIn('id', array_column($this->badLines, 'order'))->pluck('order_code', 'id');
        $rows = array_map(fn (array $bad) => "- Đơn {$codes[$bad['order']]}, món {$bad['item']}: {$bad['reason']} ở dòng order_items.id = {$bad['id']}.", $this->badLines);

        throw new RuntimeException("Có {$this->badCount} dòng đơn {$problem}. Đã hoàn tác, chưa có gì được chuyển. Kiểm tra các dòng này rồi chạy lại:\n".$this->capped($rows, $this->badCount, 'dòng'));
    }

    /** @param  list<string>  $rows */
    private function capped(array $rows, int $total, string $unit): string
    {
        $rest = $total - self::MAX_REPORTED;

        return implode("\n", array_slice($rows, 0, self::MAX_REPORTED)).($rest > 0 ? "\nvà {$rest} {$unit} nữa" : '');
    }

    private function vnd(int|float|string|null $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').'đ';
    }

    private function printSummary(array $summary): void
    {
        echo "\n\n  Đã chuyển sang nhóm lựa chọn. Từng món và từng dòng đơn đã đối chiếu khớp với dữ liệu cũ.\n\n";
        foreach ($summary as $name => $value) {
            echo '  '.$name.' '.str_repeat('.', 46 - mb_strlen($name)).' '.(is_int($value) ? number_format($value, 0, ',', '.') : $value)."\n";
        }
        echo "\n";
    }
};
