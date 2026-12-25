<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        return filled($option['label'] ?? null) ? $option['label'] : $option['name'];
    }

    /** Dòng tùy chọn in trên tem. Nhận dòng giỏ hàng (mảng) hoặc OrderItem. Script trang món dựng lại đúng dòng này. */
    public static function variantLine(array|self $item): string
    {
        return collect($item['options'] ?? [])
            // Gộp theo tên nhóm chứ không theo id: đơn chuyển từ bản cũ có thể thiếu id của nhiều nhóm.
            ->chunkWhile(fn (array $option, int $i, $chosen) => $option['multiple'] && $chosen->last()['multiple'] && $option['group'] === $chosen->last()['group'])
            ->map(fn ($chosen) => ($chosen->first()['multiple'] ? $chosen->first()['group'].' ' : '').$chosen->map(self::optionLabel(...))->join(', '))
            ->join(' | ');
    }

    /**
     * Các dòng lựa chọn trên bill K80.
     *
     * @return list<string>
     */
    public function billLines(): array
    {
        [$extras, $singles] = collect($this->options)->partition('multiple');

        return array_values(array_filter([
            $singles->map(self::optionLabel(...))->join(' | '),
            ...$extras->map(fn ($option) => '+ '.self::optionLabel($option)),
        ], filled(...)));
    }

    /** Chữ in của lựa chọn đầu tiên, để nhận ra món trong danh sách đơn. Nhóm đầu là chọn nhiều thì bỏ qua. */
    public function firstChoice(): ?string
    {
        $first = $this->options[0] ?? null;

        return $first && ! $first['multiple'] ? self::optionLabel($first) : null;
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
