<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Services\ShopSettings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoOrdersCommandTest extends TestCase
{
    use RefreshDatabase;

    private function menu(): void
    {
        $category = Category::create(['slug' => 'mon', 'name' => 'Món']);
        $drink = $category->products()->create(['name' => 'Trà', 'slug' => 'tra', 'price' => 30000, 'has_options' => true]);
        $drink->sizes()->delete();
        $drink->sizes()->create(['code' => 'S', 'label' => 'Nhỏ', 'price' => 0]);
        $noSize = $category->products()->create(['name' => 'Chưa có size', 'slug' => 'chua-size', 'price' => 30000, 'has_options' => true]);
        $noSize->sizes()->delete();
        $category->products()->create(['name' => 'Bánh', 'slug' => 'banh', 'price' => 20000, 'has_options' => false]);
    }

    private function fill(array $options = []): string
    {
        $this->app['env'] = 'demo';
        $code = Artisan::call('demo:orders', $options);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        return $output;
    }

    private function password(string $output): ?string
    {
        return preg_match('/Mật khẩu: (\S+)/u', $output, $match) ? $match[1] : null;
    }

    public function test_it_refuses_to_run_on_a_real_shop(): void
    {
        $this->menu();
        foreach (['production', 'local'] as $env) {
            $this->app['env'] = $env;
            $this->artisan('demo:orders')->assertFailed()->run();
        }
        $this->assertSame(0, Order::count() + User::count() + Coupon::count());
    }

    public function test_it_needs_a_menu_first(): void
    {
        $this->app['env'] = 'demo';
        $this->artisan('demo:orders')->assertFailed()->run();
        $this->assertSame(0, User::count());
    }

    public function test_it_fills_an_edited_menu_and_leaves_the_shop_and_admin_alone(): void
    {
        $this->menu();
        $admin = User::factory()->create(['role' => 'admin']);
        $hash = $admin->password;
        app(ShopSettings::class)->save(['name' => 'Quán Thật', 'phone' => '0911222333']);
        $output = $this->fill();

        $this->assertSame(600, Order::count());
        $this->assertSame(8, Order::whereIn('status', Order::OPEN_STATUSES)->count());
        $this->assertFalse(DB::table('order_items')->where('product_name', 'Chưa có size')->exists());
        $this->assertGreaterThan(0, Coupon::count());
        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertSame(1, User::where('role', 'admin')->count());
        $this->assertSame('Quán Thật', DB::table('settings')->where('key', 'name')->value('value'));

        $staff = User::where('role', 'staff')->sole();
        $password = $this->password($output);
        $this->assertGreaterThanOrEqual(12, strlen($password));
        $this->assertTrue(Hash::check($password, $staff->password));
        $this->assertStringContainsString($staff->email, $output);
        $this->assertFalse(Hash::check('password', User::where('role', 'customer')->firstOrFail()->password));
        $this->actingAs($staff)->get('/admin/orders')->assertOk();
        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
    }

    public function test_running_again_renews_sample_orders_but_keeps_visitor_orders_and_the_staff_login(): void
    {
        $this->menu();
        $password = $this->password($this->fill());
        $visitor = Order::create([
            'order_code' => 'ORD-KHACH', 'customer_name' => 'Khách xem demo', 'phone' => '0900123456', 'fulfillment' => 'takeaway',
            'subtotal' => 20000, 'discount' => 0, 'shipping_fee' => 0, 'total' => 20000, 'payment_method' => 'cod', 'status' => 'pending',
        ]);

        $this->travel(10)->days();
        $this->assertNull($this->password($this->fill()));

        $this->assertTrue($visitor->fresh()->exists);
        $this->assertSame(601, Order::count());
        $this->assertSame(8, Order::whereKeyNot($visitor->id)->whereIn('status', Order::OPEN_STATUSES)->whereDate('created_at', today())->count());
        $this->assertSame(24, User::where('role', 'customer')->count());
        foreach (['order_items', 'order_status_logs'] as $table) {
            $this->assertSame(0, DB::table($table)->whereNotIn('order_id', Order::select('id'))->count());
        }
        $staff = User::where('role', 'staff')->sole();
        $this->assertTrue(Hash::check($password, $staff->password));

        $new = $this->password($this->fill(['--new-password' => true]));
        $this->assertNotSame($password, $new);
        $this->assertTrue(Hash::check($new, $staff->fresh()->password));
    }

    public function test_it_replaces_the_guessable_staff_password_and_warns_about_the_guessable_admin(): void
    {
        Storage::fake('public');
        $this->seed(DemoSeeder::class);
        $output = $this->fill();

        $this->assertFalse(Hash::check('password', User::whereEmail('staff@trasua.test')->sole()->password));
        $this->assertNotNull($this->password($output));
        $this->assertStringContainsString('admin@trasua.test', $output);
        $this->assertSame(600, Order::count());
    }
}
