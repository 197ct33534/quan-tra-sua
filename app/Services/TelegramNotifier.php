<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotifier
{
    /** Telegram từ chối tin dài hơn mức này. */
    private const MAX_LENGTH = 4096;

    public function notifyNewOrder(Order $order): void
    {
        $token = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (! $token || ! $chatId) {
            return;
        }

        try {
            $response = Http::timeout(5)->post(
                'https://api.telegram.org/bot'.$token.'/sendMessage',
                ['chat_id' => $chatId, 'text' => NewOrderMessage::for($order, self::MAX_LENGTH)]
            );

            if (! $response->successful()) {
                Log::warning('Telegram từ chối thông báo đơn.', [
                    'order' => $order->order_code,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Không gửi được Telegram cho đơn mới.', [
                'order' => $order->order_code,
                // Lỗi mạng kèm nguyên URL, trong đó có token của bot.
                'error' => str_replace($token, '***', $e->getMessage()),
            ]);
        }
    }
}
