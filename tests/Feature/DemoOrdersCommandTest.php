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
use App\Services\ShopSettings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsOptions;
use Tests\TestCase;

class DemoOrdersCommandTest extends TestCase
{
    use BuildsOptions, RefreshDatabase;

    private function menu(): void
    {
        $category = Category::create(['slug' => 'mon', 'name' => 'Món']);
        $add = fn (string $name, int $price) => $category->products()->create(['name' => $name, 'slug' => Str::slug($name), 'price' => $price]);
        $this->asDrink($add('Trà', 30000), ['Pudding' => 7000, 'Kem' => 5000]);
        OptionGroup::where('name', 'Topping')->sole()->options()->where('name', 'Pudding')->update(['is_available' => false]);
        $noSize = $this->asDrink($add('Chưa có size', 30000));
        $noSize->optionGroups()->where('name', 'Size')->sole()->options()->delete();
        $soldOut = $this->asDrink($add('Hết size', 30000));
        $soldOut->optionGroups()->where('name', 'Size')->sole()->options()->update(['is_available' => false]);
        $this->asSnack($add('Bánh', 20000));
        $add('Nước suối', 10000);
        $this->ownGroup($add('Cơm', 40000), ['name' => 'Món kèm', 'is_multiple' => true, 'is_required' => true, 'max_select' => 1], ['Trứng' => 5000, 'Chả' => 8000]);
        $this->ownGroup($add('Phở', 50000), ['name' => 'Thêm', 'is_multiple' => true, 'max_select' => 2], ['Quẩy' => 0]);
        $this->ownGroup($add('Bánh kem', 200000), ['name' => 'Nến', 'is_multiple' => false], ['Nến số' => 10000, 'Nến que' => 0]);
    }

    /** @param  array<string, int>  $options  Tên => phụ thu, không có mặc định. */
    private function ownGroup(Product $product, array $group, array $options): void
    {
        $group = OptionGroup::create($group + ['product_id' => $product->id]);
        foreach ($options as $name => $price) {
            $group->options()->create(compact('name', 'price'));
        }
        $this->attachGroup($product, $group);
    }

    /** Đơn mẫu và món trong đơn, bỏ các id tự tăng. */
    private function samples(): array
    {
        $items = OrderItem::orderBy('id')->get()->groupBy('order_id');

        return Order::orderBy('id')->get()->map(fn (Order $order) => [
            collect($order->getAttributes())->except('id', 'user_id')->all(),
            $items[$order->id]->map(fn (OrderItem $item) => collect($item->getAttributes())->except('id', 'order_id')->all())->all(),
        ])->all();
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
        $this->assertSame(['Bánh', 'Bánh kem', 'Cơm', 'Nước suối', 'Phở', 'Trà'], OrderItem::distinct()->pluck('product_name')->sort()->values()->all());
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

    public function test_sample_lines_are_choices_a_customer_could_really_make(): void
    {
        $this->menu();
        $this->fill();
        $products = Product::with('optionGroups.options')->get()->keyBy('id');
        $chosen = [];
        foreach (OrderItem::all() as $item) {
            $product = $products[$item->product_id];
            $ids = array_column($item->options, 'id');
            $this->assertEquals(app(OptionSelection::class)->resolve($product, $ids), $item->options); // MySQL tự xếp lại khóa của JSON
            $fee = array_sum(array_column($item->options, 'price'));
            $this->assertSame([$fee, $product->price + $fee, ($product->price + $fee) * $item->quantity], [$item->options_fee, $item->unit_price, $item->line_total]);
            $chosen[$item->product_name][] = OrderItem::variantLine($item);
        }
        $this->assertSame([''], array_values(array_unique($chosen['Nước suối'])));
        foreach (['Cơm' => ['Món kèm Chả', 'Món kèm Trứng'], 'Phở' => ['', 'Thêm Quẩy'], 'Bánh kem' => ['', 'Nến que', 'Nến số']] as $name => $lines) {
            $this->assertSame($lines, collect($chosen[$name])->unique()->sort()->values()->all());
        }
        $this->assertStringContainsString('Topping Kem', implode($chosen['Trà']));
        $this->assertStringNotContainsString('Pudding', implode($chosen['Trà']));
    }

    public function test_the_same_moment_gives_the_same_orders(): void
    {
        $this->menu();
        $this->travelTo(today()->setTime(15, 30));
        $this->fill();
        $first = $this->samples();
        $this->assertCount(600, $first);
        $this->fill();
        $this->assertSame($first, $this->samples());
    }

    public function test_a_menu_with_nothing_to_sell_changes_nothing(): void
    {
        $this->menu();
        Product::whereNotIn('name', ['Chưa có size', 'Hết size'])->delete();
        $this->app['env'] = 'demo';
        $this->assertThrows(fn () => Artisan::call('demo:orders'), RuntimeException::class, 'Chưa có món nào để tạo đơn mẫu.');
        $this->assertSame(0, Order::count() + User::count());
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
