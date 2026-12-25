<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'code', 'type', 'value', 'min_order_value', 'starts_at', 'usage_limit', 'description', 'expires_at', 'is_active',
    ];

    protected $casts = [
        'starts_at' => 'datetime', 'usage_limit' => 'integer',
        'value' => 'integer',
        'min_order_value' => 'integer',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function setCodeAttribute(string $code): void
    {
        $this->attributes['code'] = strtoupper(trim($code));
    }

    public function uses()
    {
        return $this->hasMany(Order::class, 'coupon_code', 'code')->where('status', '!=', 'cancelled');
    }

    /** Chỉ `running` là khách dùng được. Bốn trạng thái còn lại cho chủ quán biết vì sao không. */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at?->isFuture() => 'upcoming',
            $this->expires_at && ! $this->expires_at->isFuture() => 'expired',
            $this->usage_limit !== null && ($this->uses_count ?? $this->uses()->count()) >= $this->usage_limit => 'used_up',
            default => 'running',
        };
    }

    public function isCurrentlyValid(): bool
    {
        return $this->state() === 'running';
    }

    /** Mã đang chạy đứng đầu, rồi tới mã sắp chạy. Cần `withCount('uses')` trước đó. */
    public function scopeRunningFirst(Builder $query): void
    {
        $now = now();
        $query->orderByRaw('CASE WHEN is_active = 1 AND starts_at > ? THEN 1
            WHEN is_active = 1 AND (expires_at IS NULL OR expires_at > ?) AND (usage_limit IS NULL OR uses_count < usage_limit) THEN 0
            ELSE 2 END', [$now, $now])->latest('id');
    }

    /** Mức giảm để đọc: "15%" hoặc "15.000đ". */
    public function amountLabel(): string
    {
        return $this->type === self::TYPE_PERCENT ? $this->value.'%' : number_format((int) $this->value, 0, ',', '.').'đ';
    }

    /** Mức giảm in to trên phiếu: "15%", "15K", hoặc "15.500đ" khi lẻ dưới nghìn. */
    public function amountShort(): string
    {
        return $this->type !== self::TYPE_PERCENT && $this->value % 1000 === 0
            ? number_format(intdiv($this->value, 1000), 0, ',', '.').'K' : $this->amountLabel();
    }

    public function appliesTo(int $subtotal): bool
    {
        return $this->isCurrentlyValid() && $subtotal >= $this->min_order_value;
    }

    public function discountFor(int $subtotal): int
    {
        if (! $this->appliesTo($subtotal)) {
            return 0;
        }

        return $this->amountOff($subtotal);
    }

    /** Số tiền bớt khi chưa xét điều kiện. resources/js/coupon-preview.js tính lại y hệt, sửa một bên thì sửa cả hai. */
    public function amountOff(int $subtotal): int
    {
        $amount = $this->type === self::TYPE_PERCENT
            ? intdiv($subtotal * $this->value, 100)
            : $this->value;

        return min(max(0, $amount), $subtotal);
    }
}
