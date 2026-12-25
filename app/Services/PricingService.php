<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\OrderItem;
use App\Support\Digest;

class PricingService
{
    public const SESSION_KEY = 'coupon_code';

    public const SHIPPING_FEE = 15000;

    public const FREE_SHIPPING_FROM = 150000;

    /**
     * @return array{subtotal: int, discount: int, shipping_fee: int, total: int, coupon: ?Coupon, notice: ?string}
     */
    public function quote(int $subtotal, string $fulfillment = 'delivery', bool $lock = false): array
    {
        $resolved = $this->resolveCoupon($subtotal, $lock);
        $discount = $resolved['coupon'] ? $resolved['coupon']->discountFor($subtotal) : 0;
        $shipping = $this->shippingFee($fulfillment, $subtotal);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping_fee' => $shipping,
            'total' => $this->total($subtotal, $discount, $shipping),
            'coupon' => $resolved['coupon'],
            'notice' => $resolved['notice'],
        ];
    }

    /**
     * Tổng phải trả của từng cách nhận hàng, từ cùng một báo giá.
     *
     * @param  array{subtotal: int, discount: int}  $quote
     * @return array{delivery: int, takeaway: int}
     */
    public function totals(array $quote): array
    {
        $total = fn (string $fulfillment) => $this->total($quote['subtotal'], $quote['discount'], $this->shippingFee($fulfillment, $quote['subtotal']));

        return ['delivery' => $total('delivery'), 'takeaway' => $total('takeaway')];
    }

    /**
     * Mã xác nhận cho từng cách nhận hàng, để khách đổi cách nhận trên trang mà không cần tải lại.
     *
     * @param  array<string, array{name: string, quantity: int, unit_price: int, options?: list<array>, note?: ?string}>  $items
     * @param  array{subtotal: int, discount: int, coupon: ?Coupon}  $quote
     * @return array{delivery: string, takeaway: string}
     */
    public function digests(array $items, array $quote): array
    {
        ksort($items, SORT_STRING);
        $lines = [];
        foreach ($items as $rowId => $item) {
            // Cả tên và chữ in khách đọc được: đổi tên topping mà giữ giá thì vẫn là món khác. Xếp theo id vì đổi thứ tự hiển thị thì vẫn là món cũ.
            $options = collect($item['options'] ?? [])->sortBy('id')
                ->map(fn ($option) => [$option['id'], $option['multiple'] ? $option['group'] : null, $option['name'], OrderItem::optionLabel($option)])->values()->all();
            $lines[] = [
                (string) $rowId, (int) $item['quantity'], (int) $item['unit_price'],
                $item['name'], $options, $item['note'] ?? null,
            ];
        }

        $totals = $this->totals($quote);
        $digest = fn (string $fulfillment) => Digest::of([
            'lines' => $lines,
            'coupon' => $quote['coupon']?->code,
            'discount' => $quote['discount'],
            'shipping_fee' => $this->shippingFee($fulfillment, $quote['subtotal']),
            'total' => $totals[$fulfillment],
        ]);

        return ['delivery' => $digest('delivery'), 'takeaway' => $digest('takeaway')];
    }

    protected function total(int $subtotal, int $discount, int $shipping): int
    {
        return max(0, $subtotal - $discount) + $shipping;
    }

    public function shippingFee(string $fulfillment, int $subtotal): int
    {
        if ($fulfillment === 'takeaway') {
            return 0;
        }

        if ($subtotal >= (int) app(ShopSettings::class)->all()['free_shipping_from']) {
            return 0;
        }

        return (int) app(ShopSettings::class)->all()['shipping_fee'];
    }

    public function rememberCoupon(string $code): void
    {
        session([self::SESSION_KEY => strtoupper(trim($code))]);
    }

    public function forgetCoupon(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * @return array{coupon: ?Coupon, notice: ?string}
     */
    protected function resolveCoupon(int $subtotal, bool $lock): array
    {
        $code = session(self::SESSION_KEY);
        if (! is_string($code) || $code === '') {
            return ['coupon' => null, 'notice' => null];
        }

        $query = Coupon::where('code', $code);
        if ($lock) {
            // Chờ transaction trước giữ mã xong mới đếm lượt dùng.
            $coupon = $query->lockForUpdate()->first();
            if ($coupon?->usage_limit !== null) {
                $coupon->loadCount('uses');
            }
        } else {
            $coupon = $query->withCount('uses')->first();
        }
        if (! $coupon || ! $coupon->isCurrentlyValid()) {
            return ['coupon' => null, 'notice' => 'Mã giảm giá không còn hiệu lực.'];
        }

        if ($subtotal < $coupon->min_order_value) {
            return ['coupon' => null, 'notice' => 'Đơn chưa đạt giá trị tối thiểu của mã giảm giá.'];
        }

        return ['coupon' => $coupon, 'notice' => null];
    }
}
