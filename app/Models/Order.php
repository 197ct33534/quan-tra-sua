<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const CANCELABLE = ['pending', 'confirmed'];

    public const OPEN_STATUSES = ['pending', 'confirmed', 'preparing', 'delivering'];

    protected $fillable = [
        'order_code', 'user_id', 'customer_name', 'phone', 'address', 'note',
        'fulfillment', 'subtotal', 'discount', 'coupon_code', 'shipping_fee',
        'total', 'payment_method', 'status', 'paid_at', 'completed_at', 'cancel_reason',
    ];

    protected $casts = [
        'paid_at' => 'datetime', 'completed_at' => 'datetime',
        'subtotal' => 'integer',
        'discount' => 'integer',
        'shipping_fee' => 'integer',
        'total' => 'integer',
    ];

    public const STATUSES = [
        'pending' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'preparing' => 'Đang chuẩn bị',
        'delivering' => 'Đang giao',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, self::CANCELABLE, true);
    }

    public function canTransitionTo(string $status): bool
    {
        if ($status === $this->status) {
            return false;
        }

        if ($status === 'cancelled') {
            return $this->canBeCancelled();
        }

        $flow = ['pending', 'confirmed', 'preparing', 'delivering', 'completed'];
        $from = array_search($this->status, $flow, true);
        $to = array_search($status, $flow, true);

        return $from !== false && $to !== false && $to === $from + 1;
    }

    /**
     * @return array<string, string>
     */
    public function nextStatuses(): array
    {
        $labels = self::STATUSES;
        $labels['delivering'] = $this->labelFor('delivering');

        return array_filter(
            $labels,
            fn (string $label, string $status) => $this->canTransitionTo($status),
            ARRAY_FILTER_USE_BOTH
        );
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->labelFor($this->status);
    }

    public function labelFor(string $status): string
    {
        return $status === 'delivering' && $this->fulfillment === 'takeaway' ? 'Sẵn sàng lấy' : self::STATUSES[$status];
    }

    /** Đơn đang tới đâu, nói với khách thành câu. */
    public function headline(): string
    {
        return match ($this->status) {
            'pending' => 'Quán đang xem đơn',
            'confirmed' => 'Quán đã nhận đơn',
            'preparing' => 'Đang làm món cho bạn',
            'delivering' => $this->fulfillment === 'takeaway' ? 'Món đã sẵn sàng, mời bạn ghé lấy' : 'Món đang trên đường giao',
            'completed' => 'Đơn đã hoàn thành',
            'cancelled' => 'Đơn đã hủy',
        };
    }

    /** Lúc đặt, viết cho khách đọc. Năm nay thì không cần ghi năm. */
    public function placedLabel(): string
    {
        $at = $this->created_at;
        $day = match (true) {
            $at->isToday() => 'Hôm nay',
            $at->isYesterday() => 'Hôm qua',
            $at->isCurrentYear() => $at->format('d/m'),
            default => $at->format('d/m/Y'),
        };

        return $day.', '.$at->format('H:i');
    }

    /** Còn ít nhất một món đang bán để cho vào giỏ. Cần nạp sẵn `items.product.category`. */
    public function canReorder(): bool
    {
        return $this->items->contains(fn (OrderItem $item) => $item->unavailableNote() === null);
    }

    public function getPaymentLabelAttribute(): string
    {
        return $this->paid_at ? 'Đã thanh toán' : 'Chưa thanh toán';
    }

    public function logs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('id');
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'secondary',
            'confirmed' => 'info',
            'preparing' => 'primary',
            'delivering' => 'warning',
            'completed' => 'success',
            'cancelled' => 'danger',
            default => 'secondary',
        };
    }
}
