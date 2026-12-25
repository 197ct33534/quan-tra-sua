<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class OrderItem extends Model
{
    public const SUGAR_LEVELS = [100, 70, 50, 30, 0];

    public const ICE_LEVELS = [100, 70, 50, 0];

    public const SPICE_LEVELS = [
        'none' => 'Không cay',
        'mild' => 'Cay ít',
        'medium' => 'Cay vừa',
        'hot' => 'Cay nhiều',
    ];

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

    public static function sugarLabel(?int $level): ?string
    {
        return match ($level) {
            100 => '100% đường (chuẩn)',
            70 => '70% đường',
            50 => '50% đường',
            30 => '30% đường',
            0 => 'Không đường',
            default => null,
        };
    }

    public static function iceLabel(?int $level): ?string
    {
        return match ($level) {
            100 => '100% đá (chuẩn)',
            70 => '70% đá',
            50 => '50% đá',
            0 => 'Không đá',
            default => null,
        };
    }

    public static function spiceLabel(?string $spice): ?string
    {
        return self::SPICE_LEVELS[$spice] ?? null;
    }

    /**
     * Chữ in của một lựa chọn đã chụp lại trong giỏ hoặc đơn.
     *
     * @param  array{name: string, label: ?string}  $option
     */
    public static function optionLabel(array $option): string
    {
        return filled($option['label'] ?? null) ? $option['label'] : (string) $option['name'];
    }

    /** Các lựa chọn có chữ để in. Vài đơn cũ có phần phụ thu không rõ tên size, phần đó chỉ giữ tiền. */
    private static function printed(array|self $item): Collection
    {
        return collect($item['options'] ?? [])->filter(fn (array $option) => filled(self::optionLabel($option)))->values();
    }

    /** Dòng tùy chọn in trên tem. Nhận dòng giỏ hàng (mảng) hoặc OrderItem. Script trang món dựng lại đúng dòng này. */
    public static function variantLine(array|self $item): string
    {
        return self::printed($item)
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
        [$extras, $singles] = self::printed($this)->partition('multiple');

        return array_values(array_filter([
            $singles->map(self::optionLabel(...))->join(' | '),
            ...$extras->map(fn ($option) => '+ '.self::optionLabel($option)),
        ], filled(...)));
    }

    /** Chữ in của lựa chọn đầu tiên, để nhận ra món trong danh sách đơn. Nhóm đầu là chọn nhiều thì bỏ qua. */
    public function firstChoice(): ?string
    {
        $first = self::printed($this)->first();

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
