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
    private const LEVELS = ['Đường' => [100, 70, 50, 30, 0], 'Đá' => [100, 70, 50, 0]];

    private const SPICES = ['none' => 'Không cay', 'mild' => 'Cay ít', 'medium' => 'Cay vừa', 'hot' => 'Cay nhiều'];

    private const POSITIONS = ['Size' => 10, 'Đường' => 20, 'Đá' => 30, 'Topping' => 40, 'Độ cay' => 10];

    public function up(): void
    {
        if (DB::table('option_groups')->exists() || DB::table('order_items')->whereNotNull('options')->exists()) {
            throw new RuntimeException('Dữ liệu cũ đã được chuyển sang nhóm lựa chọn rồi. Chuyển lần nữa sẽ trùng nhóm và ghi đè đơn mới, nên không làm gì.');
        }

        // MySQL không bọc migration trong transaction, nên tự mở.
        $summary = DB::transaction(function () {
            $before = $this->totals();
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
    }

    public function down(): void
    {
        // Cùng điều kiện với migration 000001. Phải tự từ chối ở đây: `down()` chạy xong là Laravel xóa migration này
        // khỏi lịch sử, dù 000001 từ chối ngay sau đó, và lần migrate sau sẽ chuyển dữ liệu lần nữa.
        $newOrders = DB::table('order_items')
            ->whereJsonLength('options', '>', 0)
            ->whereNull(['size', 'sugar', 'ice', 'spice'])
            ->where(fn ($query) => $query->whereNull('toppings')->orWhereJsonLength('toppings', 0))
            ->distinct()->count('order_id');

        if ($newOrders > 0) {
            throw new RuntimeException("Không quay lui được: đã có {$newOrders} đơn đặt sau khi nâng cấp, quay lui thì các đơn đó sẽ mất chi tiết món khách chọn. Xem mục Quay lui trong DEPLOYMENT.md.");
        }

        DB::transaction(function () {
            foreach (['option_group_product', 'options', 'option_groups'] as $table) {
                DB::table($table)->delete(); // không dùng truncate: trên MySQL nó kết thúc transaction
            }
            DB::table('order_items')->whereNotNull('options')->update(['options' => null]);
            DB::table('products')->update(['image_style' => 'default']);
        });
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
                DB::table('order_items')->where('id', $line->id)->update([
                    'options' => json_encode($this->lineOptions($line, $menu), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
        });
    }

    /** Bản chụp của một dòng đơn. Topping giữ thứ tự lúc bán vì tem in theo thứ tự đó. */
    private function lineOptions(object $line, array $menu): array
    {
        $toppings = $this->oldToppings($line);
        $hasSize = $line->size !== null && $line->size !== '';

        // Đơn cũ chỉ lưu tổng phụ thu và giá từng topping, phần còn lại là của size.
        $rest = (int) $line->options_fee - array_sum(array_column($toppings, 'price'));
        $unpriced = collect($toppings)->firstWhere('price', null);
        if ($rest < 0) {
            $this->stop($line, "phụ thu đã thu {$this->vnd($line->options_fee)} nhỏ hơn tổng giá topping {$this->vnd($line->options_fee - $rest)}");
        }
        if ($rest > 0 && $unpriced) {
            $this->stop($line, "topping {$unpriced['name']} thiếu giá, không biết {$this->vnd($rest)} còn lại là của size hay của topping");
        }
        if ($rest > 0 && ! $hasSize) {
            $this->stop($line, "phụ thu {$this->vnd($rest)} không thuộc topping nào mà dòng này không có size");
        }

        $offered = $menu['products'][$line->product_id] ?? [];
        // Chỉ có id khi món đó hiện vẫn có đúng lựa chọn này.
        $option = fn (string $group, int|string|null $key, string $name, ?string $label = null, int $price = 0) => [
            'group_id' => $offered[$group]['id'] ?? $menu['shared'][$group] ?? null, 'group' => $group, 'multiple' => $group === 'Topping',
            'id' => $offered[$group]['options'][$key] ?? null, 'name' => $name, 'label' => $label, 'price' => $price,
        ];

        $options = [];
        if ($hasSize) {
            // Size đã xóa thì đơn chỉ còn mã.
            $options[] = $option('Size', $line->size, $menu['sizes'][$line->product_id][$line->size] ?? $line->size, 'Size '.$line->size, $rest);
        }
        foreach (['Đường' => $line->sugar, 'Đá' => $line->ice] as $group => $level) {
            if ($level !== null) {
                $options[] = $option($group, (int) $level, ...$this->levelText((int) $level, $group));
            }
        }
        if ($line->spice !== null && $line->spice !== '') {
            $options[] = $option('Độ cay', $line->spice, self::SPICES[$line->spice] ?? $this->stop($line, "mức cay \"{$line->spice}\" không có trong danh sách cũ"));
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
            $this->stop($line, 'không đọc được danh sách topping');
        }

        return array_map(function ($topping) use ($line) {
            $name = is_array($topping) && is_string($topping['name'] ?? null) ? $topping['name'] : '';
            if ($name === '') {
                $this->stop($line, 'có topping không có tên');
            }
            $price = $topping['price'] ?? null;
            $amount = $price === null ? null : filter_var($price, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($amount === false) {
                $this->stop($line, "giá của topping {$name} không phải số tiền hợp lệ");
            }

            return ['id' => filter_var($topping['id'] ?? null, FILTER_VALIDATE_INT) ?: null, 'name' => $name, 'price' => $amount];
        }, array_values($toppings));
    }

    /** @return array{string, ?string} Tên và chữ in của một mức đường hay đá. */
    private function levelText(int $level, string $group): array
    {
        return $level === 0 ? ['Không '.mb_strtolower($group), null] : ["{$level}%", "{$level}% {$group}"];
    }

    /** Từng món: đọc lại nhóm vừa tạo, so với thực đơn tính theo cách cũ. */
    private function checkMenu(): void
    {
        $sizes = DB::table('product_sizes')->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $toppings = DB::table('toppings')->orderBy('name')->orderBy('id')->get()
            ->map(fn ($topping) => [$topping->name, null, (int) $topping->price, (bool) $topping->is_active])->all();
        $groups = DB::table('option_group_product')->join('option_groups', 'option_groups.id', '=', 'option_group_product.option_group_id')
            ->orderBy('option_group_product.sort_order')->orderBy('option_groups.id')
            ->get(['option_group_product.product_id', 'option_groups.id', 'option_groups.name', 'option_groups.is_required'])->groupBy('product_id');
        $options = DB::table('options')->orderBy('sort_order')->orderBy('id')->get()->groupBy('option_group_id');

        foreach (DB::table('products')->orderBy('id')->get(['id', 'name', 'price', 'has_options', 'image_style']) as $product) {
            $own = $product->has_options ? $sizes->get($product->id, collect()) : collect();
            $old = [
                'giá hiển thị' => (int) $product->price + (int) $own->first()?->price,
                'các nhóm' => $product->has_options ? ['Size', 'Đường', 'Đá', 'Topping'] : ['Độ cay'],
                'size' => $own->map(fn ($size) => [$size->label, "Size {$size->code}", (int) $size->price, true])->all(),
                'topping' => $product->has_options ? $toppings : [],
                'lựa chọn mặc định' => $product->has_options
                    ? [...$own->take(1)->map(fn ($size) => "Size {$size->code}"), '100% Đường', '100% Đá']
                    : ['Không cay'],
                'kiểu ảnh' => $product->has_options ? 'cup' : 'plate',
            ];

            $attached = $groups->get($product->id, collect());
            $required = $attached->where('is_required', true)->map(fn ($group) => $options->get($group->id, collect())->where('is_available', true));
            $listed = fn (string $name) => $attached->where('name', $name)->flatMap(fn ($group) => $options->get($group->id, collect()))
                ->map(fn ($option) => [$option->name, $option->label, (int) $option->price, (bool) $option->is_available])->values()->all();
            $new = [
                'giá hiển thị' => (int) $product->price + $required->sum(fn (Collection $choices) => (int) ($choices->firstWhere('is_default', true)?->price ?? $choices->min('price'))),
                'các nhóm' => $attached->pluck('name')->all(),
                'size' => $listed('Size'),
                'topping' => $listed('Topping'),
                'lựa chọn mặc định' => $required->map(fn (Collection $choices) => $choices->firstWhere('is_default', true))->filter()
                    ->map(fn ($option) => $option->label ?? $option->name)->values()->all(),
                'kiểu ảnh' => $product->image_style,
            ];

            foreach ($old as $what => $expected) {
                if ($new[$what] !== $expected) {
                    [$was, $is] = array_map(fn ($value) => json_encode($value, JSON_UNESCAPED_UNICODE), [$expected, $new[$what]]);
                    throw new RuntimeException("Món {$product->name} (mã {$product->id}) lệch {$what} sau khi chuyển: trước là {$was}, sau là {$is}. Đã hoàn tác, chưa có gì được chuyển.");
                }
            }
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
        $sizes = DB::table('product_sizes')->get(['product_id', 'code'])->mapWithKeys(fn ($size) => ["{$size->product_id}|{$size->code}" => true])->all();
        $toppingNames = DB::table('toppings')->pluck('name', 'id')->all();
        $options = DB::table('options')->get(['id', 'option_group_id', 'name', 'label'])->keyBy('id')->all();
        $attached = DB::table('option_group_product')->get(['product_id', 'option_group_id'])->mapWithKeys(fn ($row) => ["{$row->product_id}|{$row->option_group_id}" => true])->all();
        $missing = $unpriced = 0;

        $this->oldLines('options')->chunkById(500, function (Collection $lines) use ($drinks, $sizes, $toppingNames, $options, $attached, &$missing, &$unpriced) {
            foreach ($lines as $line) {
                $chosen = json_decode($line->options ?? '', true);
                if (! is_array($chosen)) {
                    $this->stop($line, 'chưa được chuyển');
                }

                [$old, $new] = [$this->oldLabel($line), $this->newLabel($chosen)];
                if ($old !== $new) {
                    $this->stop($line, "chữ trên tem trước là \"{$old}\", sau khi chuyển là \"{$new}\"");
                }
                $fee = array_sum(array_column($chosen, 'price'));
                if ($fee !== (int) $line->options_fee) {
                    $this->stop($line, "phụ thu đã thu {$this->vnd($line->options_fee)}, sau khi chuyển là {$this->vnd($fee)}");
                }

                // Id sai hay mất không làm đổi chữ trên tem, chỉ lộ ra khi khách đặt lại đơn, nên phải so riêng.
                $drink = $drinks[$line->product_id] ?? null;
                $toppings = $this->oldToppings($line);
                $sold = $toppings;
                foreach ($chosen as $entry) {
                    $topping = $entry['multiple'] ? array_shift($sold) : null;
                    $stillOffered = match ($entry['group']) {
                        'Size' => $drink === true && isset($sizes["{$line->product_id}|{$line->size}"]),
                        'Đường' => $drink === true && in_array((int) $line->sugar, self::LEVELS['Đường'], true),
                        'Đá' => $drink === true && in_array((int) $line->ice, self::LEVELS['Đá'], true),
                        'Topping' => $drink === true && isset($toppingNames[$topping['id'] ?? '']),
                        'Độ cay' => $drink === false,
                    };
                    $option = $options[$entry['id'] ?? ''] ?? null;
                    $right = $stillOffered
                        ? $option && $option->option_group_id === $entry['group_id'] && isset($attached["{$line->product_id}|{$entry['group_id']}"])
                            && [$option->name, $option->label] === ($topping ? [$toppingNames[$topping['id']], null] : [$entry['name'], $entry['label']])
                        : $entry['id'] === null;
                    if (! $right) {
                        $this->stop($line, "lựa chọn \"{$entry['name']}\" không trỏ đúng tới thực đơn mới");
                    }
                }

                $missing += (int) in_array(null, array_column($chosen, 'id'), true);
                $unpriced += (int) in_array(null, array_column($toppings, 'price'), true);
            }
        });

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

    /** Quy tắc in mới: nhóm chọn một in chữ in hoặc tên, nhóm chọn nhiều thêm tên nhóm ở trước. */
    private function newLabel(array $options): string
    {
        return collect($options)->groupBy('group')->map(function (Collection $chosen, string $group) {
            $text = $chosen->map(fn (array $option) => filled($option['label']) ? $option['label'] : $option['name'])->join(', ');

            return $chosen[0]['multiple'] ? "{$group} {$text}" : $text;
        })->join(' | ');
    }

    private function stop(object $line, string $reason): never
    {
        $code = DB::table('orders')->where('id', $line->order_id)->value('order_code');

        throw new RuntimeException("Đơn {$code}, món {$line->product_name} (order_items.id = {$line->id}): {$reason}. Đã hoàn tác, chưa có gì được chuyển. Kiểm tra dòng này rồi chạy lại.");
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
