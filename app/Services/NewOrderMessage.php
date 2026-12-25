<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;

class NewOrderMessage
{
    /** Nội dung báo đơn mới, dùng chung cho Telegram và Zalo. Đơn quá dài thì bớt món, luôn giữ dòng tổng tiền. */
    public static function for(Order $order, int $limit): string
    {
        $order->loadMissing('items');

        $items = $order->items->map(fn (OrderItem $item) => implode("\n", array_filter([
            '• '.$item->product_name.' x'.$item->quantity,
            ($options = OrderItem::variantLine($item)) !== '' ? '  '.$options : null,
            $item->note ? '  Ghi chú: '.$item->note : null,
        ])))->all();

        $build = fn (int $shown) => implode("\n", array_filter([
            'Đơn mới '.$order->order_code,
            $order->customer_name.' · '.$order->phone,
            $order->fulfillment === 'takeaway' ? 'Nhận tại quán' : (string) $order->address,
            ...array_slice($items, 0, $shown),
            $shown < count($items) ? '… và '.(count($items) - $shown).' món nữa, xem trong trang quản lý' : null,
            'Tổng '.number_format((int) $order->total, 0, ',', '.').'đ',
            $order->payment_method === 'vietqr' ? 'Thanh toán: VietQR' : 'Thanh toán: COD',
        ]));

        $shown = count($items);
        while ($shown > 0 && mb_strlen($build($shown)) > $limit) {
            $shown--;
        }

        return $build($shown);
    }
}
