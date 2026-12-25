<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OptionSelection;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_has_realistic_orders_and_consistent_snapshots(): void
    {
        Storage::fake('public');
        $this->travelTo(today()->setTime(0, 1));
        $this->seed(DemoSeeder::class);
        $this->assertSame(7, Category::count());
        $products = Product::with('optionGroups.options')->get()->keyBy('id');
        $this->assertCount(50, $products);
        $this->assertSame([], $products->whereNull('image')->pluck('name')->all());
        $this->assertSame(['Topping', 'Đá', 'Đường', 'Độ cay'], OptionGroup::shared()->pluck('name')->sort()->values()->all());
        $this->assertSame(8, OptionGroup::shared()->where('name', 'Topping')->sole()->options()->count());
        $this->assertSame(['cup' => 34, 'plate' => 16], $products->countBy('image_style')->sortKeys()->all());
        foreach ($products as $product) {
            [$groups, $defaults] = $product->image_style === 'cup'
                ? [['Size', 'Đường', 'Đá', 'Topping'], ['Size S', '100% Đường', '100% Đá']]
                : [['Độ cay'], ['Không cay']];
            $this->assertSame($groups, $product->optionGroups->pluck('name')->all());
            $this->assertSame($defaults, array_map(OrderItem::optionLabel(...), $product->defaultSelection()));
            $this->assertSame($product->price, $product->displayPrice());
        }
        $this->assertSame(0, DB::table('product_sizes')->count() + DB::table('toppings')->count());
        $this->assertSame(0, DB::table('order_items')->whereNull('options')->count());
        $this->assertSame(24, User::where('role', 'customer')->count());
        $this->assertGreaterThan(5, User::whereEmail('khach@trasua.test')->firstOrFail()->orders()->count());
        $coupons = Coupon::withCount('uses')->get()->keyBy('code');
        $this->assertCount(5, $coupons);
        $this->assertCount(3, $coupons->filter->isCurrentlyValid());
        $this->assertSame(1, $coupons['HETLUOT']->uses_count);
        $this->get('/')->assertSee(config('app.name'))->assertSee('Bán chạy');
        $orders = Order::with('items', 'logs')->get();
        $this->assertCount(600, $orders);
        foreach (['pending', 'confirmed', 'preparing', 'delivering'] as $status) {
            $current = $orders->where('status', $status);
            $this->assertCount(2, $current);
            $this->assertCount(2, $current->pluck('fulfillment')->unique());
            $this->assertTrue($current->every(fn ($order) => $order->created_at->isToday()));
        }
        foreach ($orders as $order) {
            $this->assertFalse($order->created_at->isFuture());
            $this->assertFalse($order->logs->last()->created_at->isFuture());
            $this->assertSame($order->status, $order->logs->last()->to_status);
            if ($order->status === 'cancelled') {
                $this->assertNotEmpty($order->cancel_reason);
            }
            if ($order->status === 'completed') {
                $this->assertFalse($order->completed_at->isFuture());
                $this->assertNotNull($order->paid_at);
            }
            $subtotal = 0;
            foreach ($order->items as $item) {
                $p = $products[$item->product_id];
                // MySQL tự xếp lại khóa của JSON nên không so thứ tự khóa.
                $this->assertEquals(app(OptionSelection::class)->resolve($p, array_column($item->options, 'id')), $item->options);
                $fee = array_sum(array_column($item->options, 'price'));
                $this->assertSame($fee, $item->options_fee);
                $this->assertSame($p->price + $fee, $item->unit_price);
                $this->assertSame($item->unit_price * $item->quantity, $item->line_total);
                $subtotal += $item->line_total;
            }
            $coupon = $coupons->get($order->coupon_code);
            $discount = $coupon ? min($subtotal, $coupon->type === 'percent' ? intdiv($subtotal * $coupon->value, 100) : $coupon->value) : 0;
            $shipping = $order->fulfillment === 'delivery' && $subtotal < 150000 ? 15000 : 0;
            $this->assertSame($subtotal, $order->subtotal);
            $this->assertSame($discount, $order->discount);
            $this->assertSame($shipping, $order->shipping_fee);
            $this->assertSame($subtotal - $discount + $shipping, $order->total);
        }
    }
}
