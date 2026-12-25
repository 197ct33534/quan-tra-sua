<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use InvalidArgumentException;

class CartService
{
    protected string $key = 'cart';

    public function __construct(protected OptionSelection $selection) {}

    /**
     * Mỗi dòng: rowId => product_id, name, image_url, base_price, options, options_fee, unit_price, quantity, line_total, note.
     * `options` là bản chụp của OptionSelection. Dòng thêm từ trước khi có nhóm lựa chọn không có khóa này.
     */
    public function items(): array
    {
        return Session::get($this->key, []);
    }

    /**
     * @param  array<int|string>  $optionIds
     * @param  ?string  $replace  Mã dòng đang sửa, dòng này được thay bằng dòng mới.
     * @return list<array{name: string, old: int|string, new: int|string}> Khác rỗng khi dòng này đã có trong giỏ với tên hay đơn giá khác.
     *
     * @throws InvalidArgumentException Câu báo đọc được cho khách.
     */
    public function add(Product $product, int $quantity = 1, array $optionIds = [], ?string $replace = null): array
    {
        $options = $this->selection->resolve($product->loadMissing('optionGroups.options'), $optionIds);
        $rowId = $this->makeRowId($product->id, array_column($options, 'id'));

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
            'quantity' => $quantity,
            'note' => $this->cleanNote($note),
        ] + $this->priceSnapshot($product, $options, $quantity);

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

    /** Chữ của một dòng trong giỏ. Dòng tạo trước khi có nhóm lựa chọn thì ghép từ chữ cũ, để khách nhớ mình đã chọn gì. */
    public static function rowLine(array $item): string
    {
        if (isset($item['options'])) {
            return OrderItem::customerLine($item);
        }

        return collect([$item['size_label'] ?? null, $item['sugar_label'] ?? null, $item['ice_label'] ?? null, $item['spice_label'] ?? null,
            implode(', ', array_column($item['toppings'] ?? [], 'name'))])->filter()->join(' | ');
    }

    public function isEmpty(): bool
    {
        return empty($this->items());
    }

    /**
     * Đọc lại tên, giá và phụ thu của cả giỏ. Dòng không còn hợp lệ thì giữ nguyên để khách tự sửa hoặc xóa.
     *
     * `changes` gồm cả đổi giá (old, new là số tiền) và đổi tên món, nhóm hay lựa chọn (old, new là tên).
     * `errors` là lý do của từng dòng không đặt được (theo mã dòng), `error` là lý do đầu tiên.
     *
     * @return array{changes: list<array{name: string, old: int|string, new: int|string}>, error: ?string, errors: array<string, string>, products: Collection<int, Product>}
     */
    public function refresh(): array
    {
        $cart = $this->items();
        if (! $cart) {
            return ['changes' => [], 'error' => null, 'errors' => [], 'products' => new EloquentCollection];
        }

        $products = Product::available()->whereIn('id', array_unique(array_column($cart, 'product_id')))
            ->with('optionGroups.options')
            ->get(['id', 'category_id', 'name', 'slug', 'price', 'image', 'image_style'])->keyBy('id');
        $changes = [];
        $errors = [];
        $fresh = $cart;

        foreach ($cart as $rowId => $item) {
            if ($item['quantity'] > 50) {
                $errors[$rowId] ??= 'Mỗi dòng giỏ hàng chỉ được tối đa 50 phần. Vui lòng giảm số lượng.';
            }

            $product = $products->get($item['product_id']);
            if (! $product) {
                $errors[$rowId] ??= 'Món '.($item['name'] ?? 'này').' hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.';

                continue;
            }
            if (! isset($item['options'])) {
                $errors[$rowId] ??= "Lựa chọn của món {$item['name']} vừa thay đổi. Bạn chọn lại giúp quán nhé.";

                continue;
            }

            try {
                $options = $this->selection->resolve($product, array_column($item['options'], 'id'));
            } catch (InvalidArgumentException $e) {
                // Luôn nêu đúng tên món khách đang thấy trong giỏ.
                $errors[$rowId] ??= (str_contains($e->getMessage(), "món {$item['name']} ") ? '' : "Món {$item['name']} cần chọn lại. ").$e->getMessage();

                continue;
            }

            $fresh[$rowId] = array_replace($item, ['name' => $product->name], $this->priceSnapshot($product, $options, $item['quantity']));
            array_push($changes, ...$this->rowChanges($item, $fresh[$rowId]));
        }

        if ($fresh !== $cart) {
            Session::put($this->key, $fresh);
        }

        $error = array_values($errors)[0] ?? null;

        return compact('changes', 'error', 'errors', 'products');
    }

    /** @return list<array{name: string, old: int|string, new: int|string}> Một dòng trước và sau khi đọc lại từ thực đơn. */
    protected function rowChanges(array $before, array $after): array
    {
        $changes = self::renames($before, $after);
        if ($before['unit_price'] !== $after['unit_price']) {
            $changes[] = ['name' => $after['name'], 'old' => $before['unit_price'], 'new' => $after['unit_price']];
        }

        return $changes;
    }

    /**
     * Tên món, nhóm và lựa chọn đã đổi giữa hai bản chụp có cùng các id lựa chọn, viết đúng như khách đọc.
     * Chữ in đổi thì không nêu vì khách không thấy.
     *
     * @param  array{name: string, options: list<array>}  $before
     * @param  array{name: string, options: list<array>}  $after
     * @return list<array{name: string, old: string, new: string}>
     */
    public static function renames(array $before, array $after): array
    {
        $pairs = [[$before['name'], $after['name']]];
        $options = array_column($after['options'], null, 'id');
        foreach ($before['options'] as $old) {
            $new = $options[$old['id']];
            [$oldText, $newText] = [OrderItem::customerChoice($old), OrderItem::customerChoice($new)];
            if (! $old['multiple'] && ! $new['multiple'] && $oldText !== $newText) {
                $pairs[] = [$oldText, $newText];

                continue;
            }
            $kind = fn (array $option) => match (true) {
                $old['multiple'] === $new['multiple'] => $option['group'],
                $option['multiple'] => $option['group'].' (chọn nhiều)',
                default => $option['group'].' (chọn một)',
            };
            // Nhiều lựa chọn cùng nhóm thì báo nhóm một lần.
            $pairs["group {$new['group_id']}"] = [$kind($old), $kind($new)];
            $pairs[] = [$old['name'], $new['name']];
        }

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

        // Cùng món khác lựa chọn là nhiều dòng nhưng đổi giá như nhau, chỉ cần báo một lần.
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
            $names->isEmpty() ? '' : 'Thực đơn vừa thay đổi. '.self::describeChanges($names->all()).'.',
            $prices->isEmpty() ? '' : 'Giá vừa thay đổi. '.self::describeChanges($prices->all()).'.',
        ]);

        return implode(' ', $sentences);
    }

    /** @param  list<array{id: int, price: int}>  $options  Bản chụp của OptionSelection. */
    protected function priceSnapshot(Product $product, array $options, int $quantity): array
    {
        $optionsFee = array_sum(array_column($options, 'price'));
        $unitPrice = $product->price + $optionsFee;

        return [
            'base_price' => $product->price,
            'options' => $options,
            'options_fee' => $optionsFee,
            'unit_price' => $unitPrice,
            'line_total' => $unitPrice * $quantity,
        ];
    }

    protected function cleanNote(?string $note): ?string
    {
        return mb_substr(trim((string) $note), 0, 200) ?: null;
    }

    /** @param  list<int>  $optionIds */
    protected function makeRowId(int $productId, array $optionIds): string
    {
        sort($optionIds);

        return md5($productId.'|'.implode(',', $optionIds));
    }
}
