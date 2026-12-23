<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function orderStatus(Order $order): JsonResponse
    {
        return response()->json([
            'order_code' => $order->order_code,
            'status' => $order->status,
            'label' => $order->status_label,
            'paid' => (bool) $order->paid_at,
            'finished' => in_array($order->status, ['completed', 'cancelled'], true),
        ])->header('Cache-Control', 'private, no-store');
    }
}
