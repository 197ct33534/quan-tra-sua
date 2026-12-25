<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Topping;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use InvalidArgumentException;

class CartService
{
    protected string $key = 'cart';

    /**
     * Mỗi item: rowId => product, size, sugar, ice, spice, toppings, giá snapshot.
     */
    public function items(): array
    {
        return Session::get($this->key, []);
    }

    /**
     * @param  array{sugar?: int|string|null, ice?: int|string|null, spice?: string|null}  $variants
     * @return list<array{name: string, old: int|string, new: int|string}> Khác rỗng khi dòng này đã có trong giỏ với tên hay đơn giá khác.
     */
    public function add(Product $product, int $quantity = 1, ?string $size = null, array $toppingIds = [], array $variants = [], ?string $replace = null, ?Collection $availableToppings = null): array
    {
        $sugar = null;
        $ice = null;
        $spice = null;
        $sizeRow = null;

        if ($product->has_options) {
            $sizeRow = $this->resolveSize($product, $size);
            $size = $sizeRow->code;
            $sugar = $this->normalizeLevel($variants['sugar'] ?? 100, OrderItem::SUGAR_LEVELS, 'Mức đường không hợp lệ.');
            $ice = $this->normalizeLevel($variants['ice'] ?? 100, OrderItem::ICE_LEVELS, 'Mức đá không hợp lệ.');
        } else {
            $size = null;
            $spice = $this->normalizeSpice($variants['spice'] ?? 'none');
        }

        $toppings = [];
        if ($product->has_options && ! empty($toppingIds)) {
            $rows = $availableToppings?->whereIn('id', $toppingIds) ?? Topping::active()->whereIn('id', $toppingIds)->get();
            if ($rows->count() !== count($toppingIds)) {
                throw new InvalidArgumentException('Topping đã chọn không còn bán.');
            }
            foreach ($rows as $t) {
                $toppings[] = $this->toppingSnapshot($t);
            }
        }

        $rowId = $this->makeRowId($product->id, $size, $sugar, $ice, $spice, array_column($toppings, 'id'));

        $cart = $this->items();
        $before = $cart[$rowId] ?? null;

        $replacedNote = $replace !== null ? ($cart[$replace]['note'] ?? null) : null;
        if ($replace !== null) {
            if (($cart[$replace]['product_id'] ?? null) !== $product->id) {
                throw new InvalidArgumentException('Dòng giỏ hàng không còn tồn tại.');
            }
            unset($cart[$replace]);
        }
        $quantity += $cart[$rowId]['quantity'] ?? 0;
        $note = collect([$cart[$rowId]['note'] ?? null, $replacedNote])->filter()->unique()->join('; ');
        if ($quantity < 1 || $quantity > 50) {
            throw new InvalidArgumentException('Mỗi dòng giỏ hàng chỉ được tối đa 50 phần.');
        }
        $cart[$rowId] = [
            'product_id' => $product->id,
            'name' => $product->name,
            'image_url' => $product->image_url,
            'size' => $size,
            'sugar' => $sugar,
            'sugar_label' => OrderItem::sugarLabel($sugar),
            'ice' => $ice,
            'ice_label' => OrderItem::iceLabel($ice),
            'spice' => $spice,
            'spice_label' => OrderItem::spiceLabel($spice),
            'quantity' => $quantity,
            'note' => $this->cleanNote($note),
        ] + $this->priceSnapshot($product, $sizeRow, $toppings, $quantity);

        Session::put($this->key, $cart);

        return $before ? $this->rowChanges($before, $cart[$rowId]) : [];
    }

    public function update(string $rowId, int $quantity): void
    {
        $cart = $this->items();
        if (! isset($cart[$rowId])) {
            return;
        }

        if ($quantity > 50) {
            throw new InvalidArgumentException('Mỗi dòng giỏ hàng chỉ được tối đa 50 phần.');
        }
        if ($quantity <= 0) {
            unset($cart[$rowId]);
        } else {
            $cart[$rowId]['quantity'] = $quantity;
            $cart[$rowId]['line_total'] = $cart[$rowId]['unit_price'] * $quantity;
        }

        Session::put($this->key, $cart);
    }

    public function updateNote(string $rowId, ?string $note): void
    {
        $cart = $this->items();
        if (! isset($cart[$rowId])) {
            return;
        }

        $cart[$rowId]['note'] = $this->cleanNote($note);

        Session::put($this->key, $cart);
    }

    public function remove(string $rowId): void
    {
        $cart = $this->items();
        unset($cart[$rowId]);
        Session::put($this->key, $cart);
    }

    public function clear(): void
    {
        Session::forget($this->key);
    }

    public function subtotal(): int
    {
        return (int) collect($this->items())->sum('line_total');
    }

    public function count(): int
    {
        return (int) collect($this->items())->sum('quantity');
    }

    public function isEmpty(): bool
    {
        return empty($this->items());
    }

    /**
     * Đọc lại tên, giá và phụ thu của cả giỏ. Dòng không còn bán được thì giữ nguyên để khách tự xóa.
     *
     * `changes` gồm cả đổi giá (old, new là số tiền) và đổi tên món hay topping (old, new là tên).
     *
     * @return array{changes: list<array{name: string, old: int|string, new: int|string}>, error: ?string, products: Collection<int, Product>}
     */
    public function refresh(): array
    {
        $cart = $this->items();
        if (! $cart) {
            return ['changes' => [], 'error' => null, 'products' => new EloquentCollection];
        }

        $products = Product::available()->whereIn('id', array_unique(array_column($cart, 'product_id')))
            ->with('sizes:id,product_id,code,label,price')
            ->get(['id', 'category_id', 'name', 'slug', 'price', 'has_options'])->keyBy('id');
        $ids = collect($cart)->pluck('toppings')->flatten(1)->pluck('id')->unique();
        $toppings = $ids->isEmpty() ? collect() : Topping::active()->whereIn('id', $ids)->get(['id', 'name', 'price'])->keyBy('id');
        $changes = [];
        $error = null;
        $fresh = $cart;

        foreach ($cart as $rowId => $item) {
            if ($item['quantity'] > 50) {
                $error ??= 'Mỗi dòng giỏ hàng chỉ được tối đa 50 phần. Vui lòng giảm số lượng.';
            }

            $product = $products->get($item['product_id']);
            $size = $product?->has_options ? $product->sizes->firstWhere('code', '===', $item['size']) : null;
            if (! $product || $product->has_options !== ($item['size'] !== null) || ($product->has_options && ! $size)) {
                $error ??= 'Món '.($item['name'] ?? 'này').' hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.';

                continue;
            }

            $chosen = $item['toppings'] ?? [];
            $gone = collect($chosen)->first(fn ($topping) => ! $toppings->has($topping['id']));
            if ($gone) {
                $error ??= 'Topping '.($gone['name'] ?? 'đã chọn').' hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.';

                continue;
            }

            $extras = array_map(fn ($topping) => $this->toppingSnapshot($toppings->get($topping['id'])), $chosen);
            $fresh[$rowId] = array_replace($item, ['name' => $product->name], $this->priceSnapshot($product, $size, $extras, $item['quantity']));
            array_push($changes, ...$this->rowChanges($item, $fresh[$rowId]));
        }

        if ($fresh !== $cart) {
            Session::put($this->key, $fresh);
        }

        return compact('changes', 'error', 'products');
    }

    /**
     * So một dòng trước và sau khi đọc lại từ thực đơn: tên món, tên topping, đơn giá.
     *
     * @return list<array{name: string, old: int|string, new: int|string}>
     */
    protected function rowChanges(array $before, array $after): array
    {
        $pairs = [[$before['name'], $after['name']]];
        $names = array_column($after['toppings'], 'name', 'id');
        foreach ($before['toppings'] ?? [] as $topping) {
            $pairs[] = [$topping['name'], $names[$topping['id']]];
        }
        $pairs[] = [$before['unit_price'], $after['unit_price']];

        $changes = [];
        foreach ($pairs as [$old, $new]) {
            if ($old !== $new) {
                $changes[] = ['name' => $after['name'], 'old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * @param  list<array{name: string, old: int|string, new: int|string}>  $changes
     */
    public static function describeChanges(array $changes): string
    {
        $vnd = fn (int $amount) => number_format($amount, 0, ',', '.').'đ';

        // Cùng món khác mức đường, đá là nhiều dòng nhưng đổi giá như nhau, chỉ cần báo một lần.
        return collect($changes)->map(fn ($change) => is_int($change['old'])
            ? $change['name'].': '.$vnd($change['old']).' nay là '.$vnd($change['new'])
            : $change['old'].' nay là '.$change['new'])->unique()->join('; ');
    }

    /**
     * Nối câu báo đổi tên, đổi giá vào sau một thông báo có sẵn (nếu có).
     *
     * @param  list<array{name: string, old: int|string, new: int|string}>  $changes
     */
    public static function withChanges(string $message, array $changes): string
    {
        [$prices, $names] = collect($changes)->partition(fn ($change) => is_int($change['old']));
        $sentences = array_filter([
            $message === '' ? '' : ($changes ? rtrim($message, '.').'.' : $message),
            $names->isEmpty() ? '' : 'Tên vừa thay đổi. '.self::describeChanges($names->all()).'.',
            $prices->isEmpty() ? '' : 'Giá vừa thay đổi. '.self::describeChanges($prices->all()).'.',
        ]);

        return implode(' ', $sentences);
    }

    /**
     * @param  list<array{id: int, name: string, price: int}>  $toppings
     */
    protected function priceSnapshot(Product $product, ?ProductSize $size, array $toppings, int $quantity): array
    {
        $optionsFee = (int) $size?->price + array_sum(array_column($toppings, 'price'));
        $unitPrice = (int) $product->price + $optionsFee;

        return [
            'base_price' => (int) $product->price,
            'size_label' => $size ? $this->formatSizeLabel($size) : null,
            'toppings' => $toppings,
            'options_fee' => $optionsFee,
            'unit_price' => $unitPrice,
            'line_total' => $unitPrice * $quantity,
        ];
    }

    protected function toppingSnapshot(Topping $topping): array
    {
        return ['id' => $topping->id, 'name' => $topping->name, 'price' => (int) $topping->price];
    }

    protected function cleanNote(?string $note): ?string
    {
        return mb_substr(trim((string) $note), 0, 200) ?: null;
    }

    protected function resolveSize(Product $product, ?string $size): ProductSize
    {
        $row = $size !== null ? $product->sizes->firstWhere('code', '===', $size) : $product->sizes->first();

        if (! $row) {
            throw new InvalidArgumentException('Sản phẩm chưa có kích cỡ hợp lệ.');
        }

        return $row;
    }

    protected function formatSizeLabel(ProductSize $size): string
    {
        if ((int) $size->price <= 0) {
            return $size->label;
        }

        return $size->label.' +'.number_format((int) $size->price, 0, ',', '.').'đ';
    }

    /**
     * @param  array<int, int>  $allowed
     */
    protected function normalizeLevel(int|string|null $value, array $allowed, string $message): int
    {
        $level = (int) $value;
        if (! in_array($level, $allowed, true)) {
            throw new InvalidArgumentException($message);
        }

        return $level;
    }

    protected function normalizeSpice(?string $spice): string
    {
        $spice = $spice ?: 'none';
        if (! array_key_exists($spice, OrderItem::SPICE_LEVELS)) {
            throw new InvalidArgumentException('Mức cay không hợp lệ.');
        }

        return $spice;
    }

    protected function makeRowId(int $productId, ?string $size, ?int $sugar, ?int $ice, ?string $spice, array $toppingIds): string
    {
        sort($toppingIds);

        return md5(implode('|', [
            $productId,
            $size ?? '',
            $sugar ?? '',
            $ice ?? '',
            $spice ?? '',
            implode(',', $toppingIds),
        ]));
    }
}
