<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Option;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\OptionSelection;
use App\Services\PricingService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class ShopFeaturesTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private function user(string $role = 'customer'): User
    {
        return User::factory()->create(compact('role'));
    }

    private function product(): Product
    {
        return $this->asDrink(Category::firstOrCreate(['name' => 'Trà', 'slug' => 'tra'])->products()->create([
            'name' => 'Trà đào', 'slug' => uniqid(), 'price' => 25000, 'is_available' => true,
        ]));
    }

    private function addDefault(): void
    {
        $product = $this->product();
        app(CartService::class)->add($product, 1, $this->pick($product, []));
    }

    /** Bản chụp lưu trong đơn. */
    private function chosen(Product $product, array $labels): array
    {
        return app(OptionSelection::class)->resolve($product->fresh(), $this->pick($product, $labels));
    }

    private function checkout(): array
    {
        return ['customer_name' => 'Hà', 'phone' => '0900000002', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];
    }

    private function order(array $data = []): Order
    {
        return Order::create($data + $this->checkout() + ['order_code' => strtoupper(uniqid()), 'status' => 'pending', 'subtotal' => 25000, 'total' => 25000]);
    }

    public function test_permissions_for_guest_customer_staff_and_admin(): void
    {
        $order = $this->order(['payment_method' => 'vietqr']);
        $admin = ['/admin', '/admin/settings', '/admin/coupons', '/admin/coupons/create', '/admin/products/create', '/admin/reports', '/admin/reports?csv=1'];
        $both = ['/admin/orders', '/admin/orders/check-new', "/admin/orders/$order->id", "/admin/orders/$order->id/labels", "/admin/orders/$order->id/print"];
        foreach (array_merge($admin, $both, ['/tai-khoan']) as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $payment = "/admin/orders/$order->id/payment";
        $this->put($payment, ['paid' => 1])->assertRedirect(route('login'));
        $this->actingAs($this->user());
        foreach (array_merge($admin, $both) as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put($payment, ['paid' => 1])->assertForbidden();
        $this->actingAs($this->user('staff'));
        $this->get('/admin')->assertRedirect(route('admin.orders.index'));
        foreach (array_diff($admin, ['/admin']) as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/admin/orders')->assertDontSee('/admin/reports')->assertDontSee('/admin/settings')->assertDontSee('/admin/coupons');
        $this->put('/admin/settings')->assertForbidden();
        $this->post('/admin/coupons')->assertForbidden();
        $this->post('/admin/products')->assertForbidden();
        foreach ($both as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($this->user('admin'));
        foreach (array_merge($admin, $both) as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_settings_hours_pricing_and_checkout(): void
    {
        $this->travelTo(today()->setTime(14, 0));
        $shop = app(ShopSettings::class);
        $this->actingAs($this->user('admin'));
        $values = ['mode' => 'auto', 'opens_at' => '22:00', 'closes_at' => '02:00', 'name' => 'Mây', 'phone' => '0900 123 456', 'shipping_fee' => 22000, 'free_shipping_from' => 40000, 'bank_id' => '970422', 'account_no' => '012345', 'account_name' => 'MAY', 'facebook' => 'https://example.org/may'];
        $this->put('/admin/settings', $values)->assertSessionHas('success');
        $this->get('/menu')->assertOk()->assertSee('Mây')->assertSee('https://example.org/may')->assertDontSee('Zalo');
        $this->postJson('/gio-hang/them', $this->quickForm($this->product()))->assertJson(['count' => 1]);
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('error', fn ($error) => str_contains($error, '22:00'));
        $this->get('/thanh-toan')->assertRedirect(route('cart.index'));
        $this->assertDatabaseCount('orders', 0);
        foreach ([22 => true, 23 => true, 0 => true, 1 => true, 2 => false] as $hour => $open) {
            $this->travelTo(today()->setTime($hour, 0));
            $this->assertSame($open, $shop->isOpen());
        }
        $this->travelTo(today()->setTime(23, 0));
        $this->get('/thanh-toan')->assertSee('22.000đ');
        $this->post('/thanh-toan', ['payment_method' => 'vietqr', 'fulfillment' => 'delivery', 'address' => 'Q1'] + $this->checkout() + $this->seen())->assertSessionHas('success');
        $order = Order::firstOrFail();
        $this->assertSame(47000, $order->total);
        $this->get('/don-hang/'.$order->order_code)->assertSee('970422-012345')->assertSee('amount=47000');
        $this->assertSame(0, app(PricingService::class)->shippingFee('delivery', 40000));
        $this->put('/admin/settings', ['mode' => 'paused'] + $values)->assertSessionHas('success');
        $this->assertFalse($shop->isOpen());
        $this->put('/admin/settings', ['facebook' => 'javascript:alert(1)', 'shipping_fee' => -1] + $values)->assertSessionHasErrors(['facebook', 'shipping_fee']);
    }

    public function test_coupon_crud_expiry_and_transactional_recheck(): void
    {
        $this->actingAs($this->user('admin'));
        $data = ['code' => 'giam', 'value' => 20, 'type' => 'percent', 'is_active' => 1, 'min_order_value' => 0, 'usage_limit' => 1, 'description' => 'Mã hôm nay'];
        foreach ([0, 101] as $value) {
            $this->post('/admin/coupons', compact('value') + $data)->assertSessionHasErrors('value');
        }
        $this->post('/admin/coupons', ['starts_at' => now()->addHour()->toDateTimeString()] + $data)->assertSessionHas('success');
        $coupon = Coupon::firstOrFail();
        $url = '/admin/coupons/'.$coupon->id;
        $this->assertSame('GIAM', $coupon->code);
        $this->get($url.'/edit')->assertOk()->assertSee('GIAM');
        $this->addDefault();
        $this->post(route('cart.coupon.apply'), ['code' => 'giam'])->assertSessionHas('error');
        $this->put($url, ['starts_at' => null] + $data)->assertSessionHas('success');
        $this->get('/gio-hang')->assertSee('Mã hôm nay');
        $this->post(route('cart.coupon.apply'), ['code' => 'giam'])->assertSessionHas('success');
        $other = $this->order(['coupon_code' => 'GIAM']);
        $this->get('/gio-hang')->assertDontSee('Mã hôm nay')->assertSee('Gỡ mã');
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('error');
        $other->update(['status' => 'cancelled']);
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('success');
        $this->assertDatabaseHas('orders', ['coupon_code' => 'GIAM', 'discount' => 5000, 'total' => 20000]);
        $this->post($url.'/toggle')->assertSessionHas('success');
        $this->assertFalse($coupon->fresh()->is_active);
        $this->delete($url)->assertSessionHas('success');
        $this->assertModelMissing($coupon);
    }

    public function test_admin_manages_sizes_without_reintroducing_defaults(): void
    {
        $this->actingAs($this->user('admin'));
        $data = ['name' => 'Trà cam', 'category_id' => $this->product()->category_id, 'price' => 12000, 'has_options' => 1, 'is_featured' => 1, 'is_available' => 1];
        $size = ['code' => 'XL', 'label' => 'Rất lớn', 'price' => 3000, 'sort_order' => 0];
        $this->post('/admin/products', $data)->assertSessionHasErrors('sizes');
        $this->post('/admin/products', $data + ['sizes' => [$size, ['code' => 'xl'] + $size]])->assertSessionHasErrors('sizes.0.code');
        $this->post('/admin/products', $data + ['sizes' => [$size, ['code' => 'L'] + $size]])->assertSessionHas('success');
        $product = Product::where('name', 'Trà cam')->firstOrFail();
        $this->assertTrue($product->is_featured);
        $this->assertCount(2, $product->sizes);
        $this->get("/admin/products/$product->id/edit")->assertSee('Rất lớn');
        $this->put("/admin/products/$product->id", $data + ['sizes' => [['price' => 4000] + $size]])->assertSessionHas('success');
        $this->assertSame(['XL' => 4000], $product->fresh()->sizes->pluck('price', 'code')->all());
        $this->postJson('/gio-hang/them', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->assertSame(16000, app(CartService::class)->subtotal());
        $this->get('/menu')->assertSee('16.000đ');
    }

    public function test_board_transition_logs_labels_filter_and_payment(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff);
        $order = $this->order(['payment_method' => 'vietqr']);
        $order->items()->create(['product_name' => 'Trà', 'options' => $this->chosen($this->asDrink($this->product(), ['Thạch' => 5000]), ['Size M', '50% Đường', 'Không đá', 'Thạch']), 'quantity' => 3, 'unit_price' => 10000, 'line_total' => 30000]);
        $url = '/admin/orders/'.$order->id;
        $this->get($url.'/labels')->assertOk()->assertSee('50mm 30mm')->assertSee('1/3')->assertSee('3/3')->assertSee('Không đá')->assertSee('Thạch');
        $this->get('/admin/orders?view=list&q=0900%20000%20002&date='.today()->toDateString())->assertSee($order->order_code);
        $this->get('/admin/orders?status=confirmed')->assertDontSee($order->order_code);
        $this->get('/admin/orders?q=Hà')->assertSee($order->order_code);
        $this->get('/admin/orders')->assertSee('Xác nhận')->assertSee('Chưa thanh toán');
        $version = $this->getJson('/admin/orders/check-new')->json('version');
        $this->put($url, ['status' => 'cancelled'])->assertSessionHasErrors('cancel_reason');
        $this->put($url, ['status' => 'confirmed'])->assertSessionHas('success');
        $this->assertNotSame($version, $this->getJson('/admin/orders/check-new')->json('version'));
        $this->put($url, ['status' => 'confirmed'])->assertSessionHas('error');
        $this->put($url.'/payment', ['paid' => 1])->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->paid_at);
        $this->get($url)->assertSee('Hoàn tác nhận tiền');
        $this->actingAs($this->user('admin'))->put($url.'/payment', ['paid' => 0])->assertSessionHas('success');
        $this->assertNull($order->fresh()->paid_at);
        $this->put($url, ['status' => 'cancelled', 'cancel_reason' => 'Đặt trùng'])->assertSessionHas('success');
        $this->assertSame('Đặt trùng', $order->fresh()->cancel_reason);
        $this->assertDatabaseHas('order_status_logs', ['order_id' => $order->id, 'user_id' => $staff->id, 'from_status' => 'pending', 'to_status' => 'confirmed']);
        $this->assertSame(2, $order->logs()->count());
        $cod = $this->order(['status' => 'delivering']);
        $this->put('/admin/orders/'.$cod->id.'/payment', ['paid' => 1])->assertSessionHas('error');
        $this->put('/admin/orders/'.$cod->id, ['status' => 'completed'])->assertSessionHas('success');
        $cod->refresh();
        $this->assertNotNull($cod->paid_at);
        $this->assertTrue($cod->completed_at->eq($cod->paid_at));
    }

    public function test_reporting_uses_completion_time_and_escapes_csv(): void
    {
        $this->travelTo(today()->setTime(13, 0));
        $this->actingAs($this->user('admin'));
        $order = $this->order(['status' => 'completed', 'completed_at' => now()->subHour()]);
        $order->forceFill(['created_at' => now()->subDays(3)])->save();
        $order->items()->create(['product_name' => '=1+2', 'quantity' => 2, 'unit_price' => 12500, 'line_total' => 25000]);
        $this->order(['status' => 'completed', 'completed_at' => now()->subDay()->addHour()]);
        $this->order(['status' => 'completed', 'completed_at' => now()->subDay()->subHour()]);
        $this->order(['status' => 'cancelled']);
        $this->order();
        $this->get('/admin')->assertOk()->assertViewHas('today', fn ($v) => $v === ['revenue' => 25000, 'count' => 1, 'average' => 25000])->assertViewHas('yesterday', fn ($v) => $v['count'] === 1);
        $this->get('/admin/reports')->assertOk()->assertViewHas('revenue', 25000)->assertViewHas('hourly', fn ($h) => $h[12] === 25000)->assertSee('25%');
        foreach ([7, 30] as $range) {
            $this->get('/admin/reports?range='.$range)->assertViewHas('daily', fn ($days) => count($days) === $range && array_sum($days) === 75000);
        }
        $this->get('/admin/reports?from=2024-01-01&to=2025-01-01')->assertSessionHasErrors('to');
        $this->get('/admin/reports?from=2024-01-01&to=2024-12-31')->assertOk();
        $csv = $this->get('/admin/reports?csv=1')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=1+2", $csv);
        $this->assertStringContainsString('Đã hủy', $csv);
    }

    public function test_registration_profile_and_password_changes(): void
    {
        $data = ['name' => 'Hà', 'email' => 'ha@example.org', 'password' => 'password', 'password_confirmation' => 'password'];
        $this->post('/dang-ky', $data + ['phone' => '12345'])->assertSessionHasErrors('phone');
        $this->post('/dang-ky', $data + ['phone' => '+84 900-000.002'])->assertSessionHas('success');
        $this->assertSame('0900000002', auth()->user()->phone);
        $this->get('/tai-khoan')->assertOk();
        $this->put('/tai-khoan', ['phone' => '0900', 'name' => 'An'])->assertSessionHasErrors('phone');
        $this->put('/tai-khoan', ['phone' => '84 900000111', 'name' => 'An', 'address' => 'Q1', 'role' => 'admin'])->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['name' => 'An', 'phone' => '0900000111', 'address' => 'Q1', 'role' => 'customer']);
        $new = ['password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->put('/tai-khoan/mat-khau', $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->put('/tai-khoan/mat-khau', $new + ['current_password' => 'password'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('new-password', auth()->user()->fresh()->password));
    }

    public function test_reorder_reprices_and_reports_unavailable_items_and_options(): void
    {
        $customer = $this->user();
        $order = $this->order(['user_id' => $customer->id, 'status' => 'completed']);
        $p = $this->product();
        $q = $this->product();
        $this->asDrink($p, ['Kem' => 5000]);
        foreach ([[$p, 'Đào', []], [$q, 'Cam', []], [$p, 'Đào kem', ['Kem']]] as [$product,$name,$extras]) {
            $order->items()->create(['product_id' => $product->id, 'product_name' => $name, 'options' => $this->chosen($product, ['Size M', '30% Đường', 'Không đá', ...$extras]), 'quantity' => 2, 'unit_price' => 10000, 'line_total' => 20000]);
        }
        Option::where('name', 'Kem')->update(['is_available' => false]);
        $q->update(['is_available' => false]);
        Option::where('label', 'Size M')->update(['price' => 9000]);
        $url = '/don-hang/'.$order->order_code.'/dat-lai';
        $this->post($url)->assertRedirect(route('login'));
        $this->actingAs($this->user())->post($url)->assertNotFound();
        $this->actingAs($customer)->get('/don-hang')->assertSee('Đặt lại');
        $this->post($url)->assertRedirect(route('cart.index'))->assertSessionHas('error', fn ($m) => str_contains($m, 'Cam') && str_contains($m, 'Đào kem'));
        $this->assertSame(68000, app(CartService::class)->subtotal());
        $this->get('/gio-hang')->assertSee('30% Đường')->assertSee('Không đá');
    }

    public function test_cart_quick_add_edit_and_failed_merge_are_atomic(): void
    {
        $p = $this->product();
        $url = route('cart.add');
        $data = $this->itemForm($p);
        $cart = app(CartService::class);
        $line = fn (string $id) => OrderItem::variantLine($cart->items()[$id]);
        $this->postJson($url, $this->quickForm($p))->assertJson(['count' => 1]);
        $id = array_key_first($cart->items());
        $this->assertStringContainsString('Size S', $line($id));
        $this->get('/gio-hang')->assertSee('Sửa món');
        $this->get('/san-pham/'.$p->slug.'?edit='.$id)->assertSee($id)->assertSee('Lưu thay đổi');
        $this->post($url, ['row_id' => $id] + $this->itemForm($p, ['Size L', 'Không đường'], 2))->assertSessionHas('success');
        $next = array_key_first($cart->items());
        $this->assertNotSame($id, $next);
        $this->assertSame(70000, $cart->subtotal());
        $this->assertStringContainsString('Không đường', $line($next));
        $this->postJson($url, ['quantity' => 50] + $data)->assertJson(['count' => 52]);
        $this->post($url, ['row_id' => $next] + $data)->assertSessionHas('error');
        $this->assertCount(2, $cart->items());
        $this->assertSame(52, $cart->count());
        $this->postJson($url, $this->quickForm($p))->assertStatus(422);
        $this->post($url, ['row_id' => $next, 'options' => [999999]] + $data)->assertSessionHas('error');
        $this->assertSame(52, $cart->count());
    }

    public function test_status_json_requires_matching_session_or_ownership(): void
    {
        $user = $this->user();
        $order = $this->order(['user_id' => $user->id]);
        $url = '/don-hang/'.$order->order_code;
        $this->getJson($url)->assertUnauthorized();
        $this->getJson(route('track.result'))->assertNotFound();
        $this->getJson(route('checkout.success'))->assertNotFound();
        $this->post('/track-order', $order->only(['order_code', 'phone']))->assertRedirect(route('track.result'));
        $this->getJson(route('track.result'))->assertJson(['status' => 'pending', 'finished' => false])->assertJsonMissingPath('phone');
        $this->addDefault();
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('success');
        $this->getJson(route('checkout.success'))->assertJson(['status' => 'pending']);
        $this->assertDatabaseHas('order_status_logs', ['from_status' => null, 'to_status' => 'pending']);
        $this->actingAs($this->user())->getJson($url)->assertNotFound();
        $this->actingAs($user)->get($url)->assertSee('data-order="'.$order->order_code, false);
        $this->post($url.'/huy')->assertSessionHas('success');
        $this->getJson($url)->assertJson(['status' => 'cancelled', 'finished' => true]);
        $this->get($url)->assertDontSee('data-order=', false);
    }

    private function queryCount(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_order_date_filters_include_both_ends_of_the_day_only(): void
    {
        $this->actingAs($this->user('admin'));
        $this->travelTo(today()->setTime(12, 0));
        $day = today();
        $orders = [];
        foreach ([$day->copy()->subSecond(), $day, $day->copy()->endOfDay(), $day->copy()->addDay()] as $time) {
            $order = $this->order(['status' => 'completed', 'completed_at' => $time]);
            $order->forceFill(['created_at' => $time])->saveQuietly();
            $orders[] = $order->id;
        }
        $this->get('/admin/orders?date='.$day->toDateString())->assertOk()
            ->assertViewHas('orders', fn ($page) => $page->pluck('id')->all() === [$orders[2], $orders[1]]);
        $this->get('/admin/orders')->assertOk()->assertViewHas('deskCounts', fn ($counts) => $counts['completed_today'] === 2);
    }

    public function test_polling_tracks_new_orders_and_payment_changes_in_one_query(): void
    {
        $this->actingAs($this->user('admin'));
        $first = $this->order();
        $second = $this->order(['payment_method' => 'vietqr']);
        $url = '/admin/orders/check-new?after_id='.$first->id;
        $this->assertSame(1, $this->queryCount($url));
        $before = $this->getJson($url)->assertJson(['latest_id' => $second->id, 'pending_count' => 2, 'new_count' => 1])->json('version');
        $this->put("/admin/orders/$second->id/payment", ['paid' => 1])->assertSessionHas('success');
        $paid = $this->getJson($url)->json('version');
        $this->assertNotSame($before, $paid);
        $this->put("/admin/orders/$second->id/payment", ['paid' => 0])->assertSessionHas('success');
        $this->assertNotSame($paid, $this->getJson($url)->json('version'));
    }

    public function test_checkout_batches_items_and_status_check_skips_order_details(): void
    {
        $cart = app(CartService::class);
        $product = $this->asDrink($this->product(), ['Kem' => 5000]);
        $cart->add($product, 2, $this->pick($product, ['Size M', '50% Đường', 'Kem']));
        $cart->add($product, 1, $this->pick($product, ['Size S']));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('success');
        $writes = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'insert into') && str_contains($q['query'], 'order_items'));
        DB::disableQueryLog();
        $this->assertCount(1, $writes);
        $items = Order::sole()->items()->orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertSame('Size M | 50% Đường | 100% Đá | Topping Kem', OrderItem::variantLine($items[0]));
        $this->assertNotNull($items[1]->created_at);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('checkout.success'))->assertOk()->assertJson(['status' => 'pending']);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_menu_board_and_cart_query_counts_do_not_grow_with_rows(): void
    {
        $this->actingAs($this->user('admin'));
        $add = function () {
            $p = $this->asDrink($this->product(), ['Kem' => 5000]);
            app(CartService::class)->add($p, 1, $this->pick($p, ['Size M', 'Kem']));
            $this->order()->items()->create(['product_id' => $p->id, 'product_name' => 'Trà', 'quantity' => 1, 'unit_price' => 10000, 'line_total' => 10000]);
        };
        $add();
        $limits = ['/' => 5, '/menu' => 5, '/admin/orders' => 6, '/admin/orders?view=list&partial=1' => 3, '/gio-hang' => 6, '/thanh-toan' => 5];
        foreach ($limits as $url => $limit) {
            $before[$url] = $this->queryCount($url);
            $this->assertLessThanOrEqual($limit, $before[$url], $url);
        }
        for ($i = 0; $i < 10; $i++) {
            $add();
        }
        foreach ($limits as $url => $limit) {
            $this->assertSame($before[$url], $this->queryCount($url), $url);
        }
        Option::where('name', 'Kem')->update(['is_available' => false]);
        $this->post('/thanh-toan', $this->checkout() + $this->seen())->assertSessionHas('error');
    }
}
