<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

class OrderStatusService
{
    public function transition(Order $order, string $to, ?string $expected = null, ?string $note = null): bool
    {
        $expected ??= $order->status;

        return DB::transaction(function () use ($order, $to, $expected, $note) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            if ($expected !== $current->status || ! $current->canTransitionTo($to)) {
                return false;
            }
            $current->status = $to;
            if ($to === 'completed') {
                $current->completed_at = now();
                if ($current->payment_method === 'cod') {
                    $current->paid_at = $current->completed_at;
                }
            }
            if ($to === 'cancelled') {
                $current->cancel_reason = $note;
            }
            $current->save();
            $current->logs()->create(['from_status' => $expected, 'to_status' => $to, 'user_id' => auth()->id(), 'note' => $current->cancel_reason]);

            return true;
        }, 3);
    }
}
