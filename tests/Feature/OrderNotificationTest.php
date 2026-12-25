<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Services\NewOrderMessage;
use App\Services\OptionSelection;
use App\Services\TelegramNotifier;
use App\Services\ZaloNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class OrderNotificationTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private function order(int $lines = 1): Order
    {
        $order = Order::create([
            'order_code' => 'TS001', 'customer_name' => 'An', 'phone' => '0900123456', 'fulfillment' => 'takeaway',
            'subtotal' => 80000, 'discount' => 0, 'shipping_fee' => 0, 'total' => 80000,
            'payment_method' => 'cod', 'status' => 'pending',
        ]);
        $product = $this->asDrink(Category::create(['slug' => 'tra-sua', 'name' => 'Trà sữa'])->products()
            ->create(['name' => 'Trà sữa', 'slug' => 'tra-sua', 'price' => 30000]), ['Trân châu' => 5000, 'Pudding' => 5000]);
        $options = app(OptionSelection::class)->resolve($product->fresh(), $this->pick($product, ['Size L', '50% Đường', 'Không đá', 'Trân châu', 'Pudding']));
        foreach (range(1, $lines) as $i) {
            $order->items()->create([
                'product_id' => $product->id, 'product_name' => "Trà sữa $i", 'unit_price' => 30000, 'quantity' => 2,
                'options' => $options, 'note' => 'Ít ngọt',
                'options_fee' => 10000, 'line_total' => 80000,
            ]);
        }

        return $order;
    }

    public function test_message_lists_size_sugar_ice_and_toppings_for_each_item(): void
    {
        $text = NewOrderMessage::for($this->order(), 2000);

        $this->assertStringContainsString("• Trà sữa 1 x2\n  Size L | 50% Đường | Không đá | Topping Trân châu, Pudding\n  Ghi chú: Ít ngọt\nTổng 80.000đ", $text);
    }

    public function test_item_without_options_has_no_blank_detail_line(): void
    {
        $order = $this->order();
        $order->items()->update(['options' => null, 'note' => null]);

        $this->assertStringContainsString("• Trà sữa 1 x2\nTổng", NewOrderMessage::for($order, 2000));
    }

    public function test_long_order_fits_the_limit_and_keeps_the_total(): void
    {
        $text = NewOrderMessage::for($this->order(60), 2000);

        $this->assertLessThanOrEqual(2000, mb_strlen($text));
        $this->assertMatchesRegularExpression('/… và \d+ món nữa, xem trong trang quản lý\nTổng 80\.000đ/u', $text);
        $shown = preg_match_all('/^• /mu', $text);
        $this->assertStringContainsString('và '.(60 - $shown).' món nữa', $text);
    }

    public function test_both_channels_send_the_same_details(): void
    {
        config([
            'services.telegram' => ['bot_token' => 'TG', 'chat_id' => '1'],
            'services.zalo' => ['bot_token' => 'ZL', 'chat_id' => 'abc'],
        ]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        Log::shouldReceive('warning')->never();
        $order = $this->order();

        app(TelegramNotifier::class)->notifyNewOrder($order);
        app(ZaloNotifier::class)->notifyNewOrder($order);

        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.telegram.org/botTG/sendMessage'
            && $r['chat_id'] === '1' && str_contains($r['text'], 'Topping Trân châu'));
        Http::assertSent(fn ($r) => $r->url() === 'https://bot-api.zaloplatforms.com/botZL/sendMessage'
            && $r['chat_id'] === 'abc' && str_contains($r['text'], 'Topping Trân châu'));
    }

    public function test_zalo_is_off_until_both_values_are_set(): void
    {
        Http::fake();
        $order = $this->order();
        foreach ([[null, null], ['ZL', null], [null, 'abc']] as [$token, $chatId]) {
            config(['services.zalo' => ['bot_token' => $token, 'chat_id' => $chatId]]);
            app(ZaloNotifier::class)->notifyNewOrder($order);
        }
        Http::assertNothingSent();
    }

    public function test_zalo_rejection_with_http_200_is_logged(): void
    {
        config(['services.zalo' => ['bot_token' => 'ZL', 'chat_id' => 'abc']]);
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 410, 'description' => 'invalid chat_id'])]);
        Log::shouldReceive('warning')->once()->withArgs(fn ($message, $context) => $context['error_code'] === 410);

        app(ZaloNotifier::class)->notifyNewOrder($this->order());
    }

    public function test_checkout_sends_zalo_and_survives_a_network_failure_without_leaking_the_token(): void
    {
        config(['services.zalo' => ['bot_token' => 'SECRET', 'chat_id' => 'abc']]);
        $product = Category::create(['slug' => 'mon', 'name' => 'Món'])->products()
            ->create(['name' => 'Bánh tráng', 'slug' => 'banh', 'price' => 20000]);
        Http::fake(fn ($request) => throw new ConnectionException('timeout for '.$request->url()));
        Log::shouldReceive('warning')->once()->withArgs(fn ($message, $context) => str_contains($message, 'Zalo')
            && str_contains($context['error'], '***') && ! str_contains($context['error'], 'SECRET'));

        $this->post('/gio-hang/them', $this->itemForm($product));
        $this->post('/thanh-toan', ['customer_name' => 'An', 'phone' => '0900123456', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'] + $this->seen())
            ->assertRedirect(route('checkout.success'));
        $this->assertSame(1, Order::count());
    }
}
