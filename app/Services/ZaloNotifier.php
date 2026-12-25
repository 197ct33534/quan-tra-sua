<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ZaloNotifier
{
    /** Zalo Bot từ chối tin dài hơn mức này. */
    private const MAX_LENGTH = 2000;

    public function notifyNewOrder(Order $order): void
    {
        $token = config('services.zalo.bot_token');
        $chatId = config('services.zalo.chat_id');

        if (! $token || ! $chatId) {
            return;
        }

        try {
            $response = Http::timeout(5)->post(
                'https://bot-api.zaloplatforms.com/bot'.$token.'/sendMessage',
                ['chat_id' => (string) $chatId, 'text' => NewOrderMessage::for($order, self::MAX_LENGTH)]
            );

            // Zalo có thể trả HTTP 200 kèm ok = false.
            if (! $response->successful() || $response->json('ok') !== true) {
                Log::warning('Zalo từ chối thông báo đơn.', [
                    'order' => $order->order_code,
                    'status' => $response->status(),
                    'error_code' => $response->json('error_code'),
                    'description' => $response->json('description'),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Không gửi được Zalo cho đơn mới.', [
                'order' => $order->order_code,
                // Lỗi mạng kèm nguyên URL, trong đó có token của bot.
                'error' => str_replace($token, '***', $e->getMessage()),
            ]);
        }
    }
}
