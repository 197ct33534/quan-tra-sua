<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'toppings', 'options_fee', 'line_total', 'note',
    ];

    protected $casts = [
        'toppings' => 'array',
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

    /** Dòng tùy chọn in trên tem. Nhận dòng giỏ hàng (mảng) hoặc OrderItem. */
    public static function variantLine(array|self $item): string
    {
        $level = fn (?int $value, string $what) => $value === null ? null : ($value === 0 ? "Không $what" : $value.'% '.mb_convert_case($what, MB_CASE_TITLE));
        $toppings = collect($item['toppings'] ?? [])->pluck('name')->join(', ');

        return collect([
            ($item['size'] ?? null) ? 'Size '.$item['size'] : null,
            $level($item['sugar'] ?? null, 'đường'),
            $level($item['ice'] ?? null, 'đá'),
            self::spiceLabel($item['spice'] ?? null),
            $toppings !== '' ? 'Topping '.$toppings : null,
        ])->filter()->join(' | ');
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
