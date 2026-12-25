<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class ShopRegressionTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private function product(string $name = 'Matcha'): Product
    {
        return $this->asDrink(Category::firstOrCreate(['name' => 'Trà', 'slug' => 'tra'])->products()
            ->create(['name' => $name, 'slug' => $name, 'price' => 25000]));
    }

    private function checkout(): array
    {
        return ['customer_name' => 'An', 'phone' => '0900000002', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];
    }

    private function order(array $fields = []): Order
    {
        return Order::create($fields + $this->checkout() + ['order_code' => strtoupper(uniqid()), 'status' => 'pending']);
    }

    public function test_nonempty_category_cannot_be_deleted(): void
    {
        $p = $this->product();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->delete('/admin/categories/'.$p->category_id)
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'ẩn'));
        $this->assertModelExists($p);
        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $p->category_id)->delete();
    }

    public function test_hiding_category_blocks_all_sales_including_existing_cart(): void
    {
        $p = $this->product();
        $data = $this->itemForm($p);
        $this->post(route('cart.add'), $data);
        session()->forget('success');
        $p->category->update(['is_active' => false]);
        foreach (['/', '/menu'] as $url) {
            $this->get($url)->assertOk()->assertDontSee($p->name);
        }
        $this->get('/san-pham/'.$p->slug)->assertNotFound();
        $this->post(route('cart.add'), $data)->assertNotFound();
        $this->post(route('checkout.store'), $this->checkout() + $this->seen())->assertSessionHas('error');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_best_sellers_use_recent_non_cancelled_quantities_only(): void
    {
        $p = $this->product();
        $q = $this->product('Olong');
        $this->get('/menu')->assertDontSee('Bán chạy');
        $q->update(['is_featured' => true]);
        $this->get('/')->assertDontSee('Bán chạy')->assertViewHas('featured', fn ($items) => $items->modelKeys() === [$q->id]);
        foreach ([[$p, 2, 'pending', 0], [$q, 4, 'confirmed', 0], [$p, 20, 'cancelled', 0], [$p, 20, 'completed', 31]] as [$product,$qty,$status,$days]) {
            $order = $this->order(compact('status'));
            $order->forceFill(['created_at' => now()->subDays($days)])->save();
            $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $qty, 'unit_price' => 25000, 'line_total' => 25000 * $qty]);
        }
        $this->get('/')->assertSee('Bán chạy')->assertViewHas('featured', fn ($items) => $items->modelKeys() === [$q->id, $p->id]);
    }

    public function test_merge_respects_fifty_per_line(): void
    {
        $p = $this->product();
        app(CartService::class)->add($p, 50, $this->pick($p, []));
        $this->post(route('cart.add'), $this->itemForm($p))->assertSessionHas('error');
        $this->assertSame(50, app(CartService::class)->count());
    }

    public function test_phone_is_normalized_and_legacy_orders_are_searchable(): void
    {
        $order = $this->order(['phone' => '0900 000 002']);
        $this->post('/track-order', ['order_code' => $order->order_code, 'phone' => '+84.900-000 002'])->assertRedirect(route('track.result'));
        $this->get(route('track.result'))->assertSee($order->order_code);
        app(CartService::class)->add($p = $this->product(), 1, $this->pick($p, []));
        $this->post('/thanh-toan', ['phone' => '09000abc'] + $this->checkout() + $this->seen())->assertSessionHasErrors('phone');
        $this->post('/thanh-toan', ['phone' => '84900.000-002'] + $this->checkout() + $this->seen())->assertSessionHas('success');
        $this->assertDatabaseHas('orders', ['phone' => '0900000002']);
    }

    public function test_login_and_tracking_are_rate_limited(): void
    {
        foreach (['/dang-nhap', '/track-order', '/track-order/huy'] as $url) {
            for ($i = 0; $i < 11; $i++) {
                $response = $this->postJson($url);
            }
            $response->assertStatus(429)->assertJsonPath('message', fn ($message) => str_contains($message, 'thử lại'));
            $this->from('/dang-nhap')->post($url, ['email' => 'an@example.org', 'password' => 'secret', 'password_confirmation' => 'secret', 'phone' => '0900123456'])
                ->assertRedirect('/dang-nhap')->assertSessionHas('error', fn ($error) => str_contains($error, 'thử lại'))
                ->assertSessionHasInput('email', 'an@example.org')->assertSessionHasInput('phone', '0900123456');
            $this->assertArrayNotHasKey('password', session()->getOldInput());
            $this->assertArrayNotHasKey('password_confirmation', session()->getOldInput());
        }
    }

    public function test_takeaway_ready_label(): void
    {
        $this->assertSame('Sẵn sàng lấy', $this->order(['status' => 'delivering'])->status_label);
    }

    public function test_header_and_footer_follow_store_settings(): void
    {
        $this->get('/')->assertDontSee('123 Đường ABC')->assertDontSee('0900 000 000');
        foreach (['address' => '19 Lê Lợi', 'phone' => '0900000019', 'mode' => 'paused'] as $key => $value) {
            DB::table('settings')->insert(compact('key', 'value'));
        }
        $this->get('/')->assertSee('19 Lê Lợi')->assertSee('0900000019')->assertDontSee('Đang mở cửa');
    }

    public function test_concurrent_confirmation_cannot_be_overwritten_by_stale_cancel(): void
    {
        $order = $this->order();
        Order::retrieved(function (Order $loaded) {
            DB::table('orders')->where('id', $loaded->id)->update(['status' => 'confirmed']);
        });
        $this->post('/track-order/huy', $order->only(['order_code', 'phone']) + ['expected_status' => 'pending'])->assertSessionHas('error');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'confirmed']);
    }

    public function test_default_seeder_creates_no_demo_accounts_and_demo_refuses_production(): void
    {
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
