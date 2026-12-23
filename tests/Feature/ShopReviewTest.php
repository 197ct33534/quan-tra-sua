<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creation_validates_credentials_and_refuses_duplicates(): void
    {
        $create = fn ($email, $phone, $password) => $this->artisan('admin:create')
            ->expectsQuestion('Họ tên', 'An')->expectsQuestion('Email', $email)
            ->expectsQuestion('Số điện thoại', $phone)->expectsQuestion('Mật khẩu', $password)
            ->expectsQuestion('Nhập lại mật khẩu', $password);
        $create('bad', '123', '12345678')->assertFailed()->run();
        $create('an@example.org', '0900123456', '1234567')->assertFailed()->run();
        $create('an@example.org', '+84 900.123-456', '12345678')->assertSuccessful()->run();
        $create('an@example.org', '0900123456', '123456789')->assertFailed()->run();
        $user = User::sole();
        $this->assertSame('admin', $user->role);
        $this->assertSame('0900123456', $user->phone);
        $this->assertTrue(Hash::check('12345678', $user->password));
    }

    public function test_search_uses_slug_and_literal_wildcards(): void
    {
        $category = Category::create(['name' => 'Món', 'slug' => 'mon']);
        foreach (['tra-sua-x' => 'Trà sữa X', 'kem' => 'Kem', 'giam' => 'Giảm 5%_!'] as $slug => $name) {
            $category->products()->create(compact('slug', 'name') + ['price' => 10000]);
        }
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        foreach (['/menu', '/admin/products'] as $url) {
            foreach (['tra sua', 'TRÀ SỮA'] as $q) {
                $this->get($url.'?q='.urlencode($q))->assertSee('Trà sữa X')->assertDontSee('Kem');
            }
            foreach (['%', '_', '%_!'] as $q) {
                $this->get($url.'?q='.urlencode($q))->assertSee('Giảm 5%_!')->assertDontSee('Kem');
            }
            $this->get($url.'?q=***')->assertDontSee('Kem');
        }
        $this->cancelledOrder();
        $this->get('/admin/orders?q=%25')->assertDontSee('ORD-123');
        $this->get('/admin/orders?q=_')->assertDontSee('ORD-123');
    }

    private function cancelledOrder(): Order
    {
        return Order::create(['order_code' => 'ORD-123', 'customer_name' => 'An', 'phone' => '0900123456', 'status' => 'cancelled', 'payment_method' => 'vietqr', 'paid_at' => now(), 'total' => 10000]);
    }

    public function test_refund_is_visible_and_payment_cannot_be_reinstated(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $order = $this->cancelledOrder();
        $url = '/admin/orders/'.$order->id;
        foreach ([$url, '/admin/orders?view=list'] as $page) {
            $this->get($page)->assertSee('Cần hoàn tiền')->assertSee('Đã hoàn tiền');
        }
        $this->put($url.'/payment', ['paid' => 0])->assertSessionHas('success');
        $this->get($url)->assertDontSee('Cần hoàn tiền')->assertDontSee('Đã nhận tiền');
        $this->put($url.'/payment', ['paid' => 1])->assertSessionHas('error');
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_board_warns_about_refunds_and_history_names_the_staff(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Lê Quầy']);
        $order = $this->cancelledOrder();
        $order->logs()->create(['from_status' => 'pending', 'to_status' => 'cancelled', 'user_id' => $staff->id, 'created_at' => now()]);
        $this->actingAs($staff)->get('/admin/orders')->assertSee('cần hoàn lại')->assertSee('ORD-123');
        $this->get('/admin/orders/'.$order->id)->assertSeeInOrder(['Lịch sử', 'Đã hủy', 'Lê Quầy']);
        $this->put("/admin/orders/$order->id/payment", ['paid' => 0]);
        $this->get('/admin/orders')->assertDontSee('cần hoàn lại');
    }

    public function test_admin_chooses_category_colour_used_by_the_menu(): void
    {
        $category = Category::create(['name' => 'Món', 'slug' => 'mon']);
        $category->products()->create(['slug' => 'kem', 'name' => 'Kem', 'price' => 10000]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = ['name' => 'Món', 'is_active' => 1];
        $this->put(route('admin.categories.update', $category), $data + ['tone' => 'xanh lè'])->assertSessionHasErrors('tone');
        $this->put(route('admin.categories.update', $category), $data + ['tone' => 'ember'])->assertSessionHasNoErrors();
        $this->put(route('admin.categories.update', $category), $data);
        $this->assertSame('ember', $category->fresh()->tone);
        $this->get('/menu')->assertSee('tone-ember');
    }

    public function test_submitting_checkout_twice_creates_one_order_and_shows_it(): void
    {
        $category = Category::create(['name' => 'Món', 'slug' => 'mon']);
        $product = $category->products()->create(['slug' => 'kem', 'name' => 'Kem', 'price' => 10000]);
        $this->post('/gio-hang/them', ['product_id' => $product->id, 'quantity' => 1]);
        $data = ['customer_name' => 'An', 'phone' => '0900123456', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];
        foreach ([1, 2] as $_) {
            $this->post('/thanh-toan', $data)->assertRedirect(route('checkout.success'));
        }
        $this->assertSame(1, Order::count());
        $this->get(route('checkout.success'))->assertOk()->assertSee(Order::first()->order_code);
    }

    public function test_demo_completed_orders_are_spread_with_variable_intervals(): void
    {
        Storage::fake('public');
        $this->travelTo(today()->setTime(21, 45));
        $this->seed(DemoSeeder::class);
        $orders = Order::with('logs')->whereDate('completed_at', today())->get();
        $this->assertGreaterThanOrEqual(5, $orders->pluck('completed_at')->map->hour->unique()->count());
        $intervals = [];
        foreach ($orders as $order) {
            $this->assertGreaterThanOrEqual(8, $order->created_at->hour);
            $this->assertFalse($order->completed_at->isFuture());
            $this->assertTrue($order->completed_at->eq($order->logs->last()->created_at));
            foreach ([1 => [1, 4], 2 => [3, 9], 3 => [5, 20]] as $i => [$min,$max]) {
                $minutes = (int) $order->logs[$i - 1]->created_at->diffInMinutes($order->logs[$i]->created_at);
                $this->assertContains($minutes, range($min, $max));
                $intervals[$i][] = $minutes;
            }
        }
        foreach ($intervals as $times) {
            $this->assertGreaterThan(1, count(array_unique($times)));
        }
    }

    public function test_demo_just_after_opening_does_not_invent_completed_orders(): void
    {
        Storage::fake('public');
        $this->travelTo(today()->setTime(8, 1));
        $this->seed(DemoSeeder::class);
        $this->assertSame(0, Order::whereDate('completed_at', today())->count());
        $this->assertSame(0, Order::where('created_at', '>', now())->count());
    }
}
