<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'product_name', 'unit_price',
        'quantity', 'size', 'sugar', 'ice', 'spice',
        'toppings', 'options', 'options_fee', 'line_total', 'note',
    ];

    protected $casts = [
        'toppings' => 'array',
        'options' => 'array',
        'unit_price' => 'integer',
        'options_fee' => 'integer',
        'line_total' => 'integer',
        'quantity' => 'integer',
        'sugar' => 'integer',
        'ice' => 'integer',
    ];

    /**
     * Chữ in của một lựa chọn đã chụp lại trong giỏ hoặc đơn.
     *
     * @param  array{name: string, label: ?string}  $option
     */
    public static function optionLabel(array $option): string
    {
        return filled($option['label'] ?? null) ? $option['label'] : (string) $option['name'];
    }

    /** Tên khách đọc. Tên trống mà còn chữ in thì dùng chữ in, còn hơn mất chữ. */
    private static function fullName(array $option): string
    {
        return filled($option['name']) ? $option['name'] : (string) ($option['label'] ?? '');
    }

    /** Một lựa chọn của nhóm chọn một, viết cho khách. Tên đã có sẵn tên nhóm ("Không đá") thì không nhắc lại. */
    public static function customerChoice(array $option): string
    {
        $name = self::fullName($option);

        return str_contains(mb_strtolower($name), mb_strtolower($option['group'])) ? $name : "{$option['group']}: $name";
    }

    /** Các lựa chọn có chữ để viết ra. Vài đơn cũ có phần phụ thu không rõ tên size, phần đó chỉ giữ tiền. */
    private static function written(array|self $item, callable $name): Collection
    {
        return collect($item['options'] ?? [])->filter(fn (array $option) => filled($name($option)))->values();
    }

    private static function line(array|self $item, callable $name, callable $single, string $afterGroup): string
    {
        return self::written($item, $name)
            // Gộp theo tên nhóm chứ không theo id: đơn chuyển từ bản cũ có thể thiếu id của nhiều nhóm.
            ->chunkWhile(fn (array $option, int $i, $chosen) => $option['multiple'] && $chosen->last()['multiple'] && $option['group'] === $chosen->last()['group'])
            ->map(fn ($chosen) => $chosen->first()['multiple']
                ? $chosen->first()['group'].$afterGroup.$chosen->map($name)->join(', ')
                : $single($chosen->first()))
            ->join(' | ');
    }

    /** Dòng lựa chọn cho nhân viên: tem ly, bàn đơn, tin báo đơn. Nhận dòng giỏ hàng (mảng) hoặc OrderItem. */
    public static function variantLine(array|self $item): string
    {
        return self::line($item, self::optionLabel(...), self::optionLabel(...), ' ');
    }

    /** Dòng lựa chọn cho khách: tên đầy đủ kèm tên nhóm. choice-line.js dựng lại đúng dòng này trên trang món. */
    public static function customerLine(array|self $item): string
    {
        return self::line($item, self::fullName(...), self::customerChoice(...), ': ');
    }

    /**
     * Những gì khách đã đọc và phải xác nhận lại khi đổi, không có chữ in. Xếp theo id vì chỉ đổi thứ tự hiển thị thì vẫn là món cũ.
     *
     * @param  list<array>  $options
     * @return list<array{?int, bool, string, string}>
     */
    public static function confirmable(array $options): array
    {
        return collect($options)->sortBy('id')->map(fn (array $option) => [$option['id'], $option['multiple'], $option['group'], $option['name']])->values()->all();
    }

    /**
     * Các dòng lựa chọn trên bill K80, viết cho khách.
     *
     * @return list<string>
     */
    public function billLines(): array
    {
        [$extras, $singles] = self::written($this, self::fullName(...))->partition('multiple');

        return array_values(array_filter([
            $singles->map(self::customerChoice(...))->join(' | '),
            ...$extras->map(fn ($option) => '+ '.self::fullName($option)),
        ], filled(...)));
    }

    /** Chữ in của lựa chọn đầu tiên, để nhận ra món trong danh sách đơn. Nhóm đầu là chọn nhiều thì bỏ qua. */
    public function firstChoice(): ?string
    {
        $first = self::written($this, self::optionLabel(...))->first();

        return $first && ! $first['multiple'] ? self::optionLabel($first) : null;
    }

    /** Vì sao món này không đặt lại được, theo đúng điều kiện của Product::scopeAvailable(). Null là đang bán. */
    public function unavailableNote(): ?string
    {
        return match (true) {
            ! $this->product?->category?->is_active => 'Đã ngừng bán',
            ! $this->product->is_available => 'Đang tạm hết',
            default => null,
        };
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
