<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /** Trang tự hỏi lại chen vào giữa lúc lưu và lúc chuyển trang thì không được nuốt mất thông báo của trang sau. */
    protected function keepFlash(): void
    {
        session()->reflash();
    }

    protected function orderStatus(Order $order): JsonResponse
    {
        $this->keepFlash();

        return response()->json([
            'order_code' => $order->order_code,
            'status' => $order->status,
            'label' => $order->status_label,
            'paid' => (bool) $order->paid_at,
            'finished' => in_array($order->status, ['completed', 'cancelled'], true),
        ])->header('Cache-Control', 'private, no-store');
    }
}
