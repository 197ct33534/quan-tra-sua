<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trang "Đơn của tôi": đơn đang xử lý, khối gọi lại như lần trước, đơn trước đây. */
class MyOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 15:00:00');
        $this->customer = User::factory()->create();
        $this->actingAs($this->customer);
    }

    private function product(string $name, array $extra = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà']);

        return $category->products()->create($extra + ['name' => $name, 'slug' => Str::slug($name), 'price' => 20000]);
    }

    /** @param  list<Product|string>  $products  Chuỗi là tên một món đã bị xóa khỏi thực đơn. */
    private function order(string $code, string $status, string $at, array $products, array $extra = []): Order
    {
        $order = new Order;
        $order->forceFill($extra + [
            'order_code' => $code, 'user_id' => $this->customer->id, 'customer_name' => 'An', 'phone' => '0900000111',
            'fulfillment' => 'delivery', 'subtotal' => 20000, 'total' => 35000, 'payment_method' => 'cod',
            'status' => $status, 'paid_at' => $status === 'completed' ? now() : null, 'created_at' => $at,
        ])->save();
        foreach ($products as $product) {
            $order->items()->create([
                'product_id' => $product instanceof Product ? $product->id : null,
                'product_name' => $product instanceof Product ? $product->name : $product,
                'quantity' => 2, 'unit_price' => 10000, 'line_total' => 20000,
                'options' => [['group' => 'Size', 'group_id' => 1, 'multiple' => false, 'id' => 1, 'name' => 'Lớn', 'label' => 'Size L', 'price' => 0]],
            ]);
        }

        return $order;
    }

    /** @return array{open: string, last: string, past: string} HTML của từng khối, rỗng khi khối không hiện. */
    private function sections(string $url = '/don-hang'): array
    {
        $html = $this->get($url)->assertOk()->getContent();

        return array_map(
            fn (string $id) => str_contains($html, "id=\"$id\"") ? Str::before(Str::after($html, "id=\"$id\""), '</section>') : '',
            ['open' => 'don-dang-lam', 'last' => 'dat-lai', 'past' => 'don-truoc'],
        );
    }

    public function test_open_last_and_past_orders_stand_apart(): void
    {
        $tea = $this->product('Trà đào');
        $this->order('CU', 'completed', '2026-12-20 09:00', [$tea]);
        $this->order('HUY', 'cancelled', '2026-12-24 10:00', [$tea]);
        $this->order('GAN', 'completed', '2026-12-24 09:16', [$tea]);
        $this->order('MOI', 'delivering', '2026-12-25 14:30', [$tea], ['fulfillment' => 'takeaway']);
        $this->order('NGUOI-KHAC', 'completed', '2026-12-25 14:00', [$tea], ['user_id' => User::factory()->create()->id]);

        ['open' => $open, 'last' => $last, 'past' => $past] = $this->sections();

        $this->assertStringContainsString('Món đã sẵn sàng, mời bạn ghé lấy', $open);
        $this->assertStringContainsString('Bước 4/5, sẵn sàng lấy', $open);
        $this->assertStringContainsString('14:30, chưa thanh toán', $open);
        $this->assertStringContainsString(route('orders.show', 'MOI'), $open);

        $this->assertStringContainsString('Đơn hôm qua, 09:16', $last);
        $this->assertStringContainsString('Size: Lớn', $last);
        $this->assertStringContainsString('35.000đ', $last);
        $this->assertStringContainsString('theo giá hiện tại', $last);
        $this->assertStringContainsString(route('orders.reorder', 'GAN'), $last);

        $this->assertSame(['HUY', 'CU'], $this->codes($past));
        $this->assertStringContainsString('Đã hủy', $past);
        $this->assertStringContainsString('20/12, 09:00', $past);
        $this->assertStringContainsString(route('orders.reorder', 'CU'), $past);
    }

    /** @return list<string> Mã đơn theo thứ tự trên trang. */
    private function codes(string $html): array
    {
        preg_match_all('/aria-label="Xem đơn ([^"]+)"/u', $html, $found);

        return $found[1];
    }

    public function test_a_day_is_written_the_way_people_say_it(): void
    {
        $label = fn (string $at) => (new Order)->forceFill(['created_at' => $at])->placedLabel();

        $this->assertSame('Hôm nay, 00:05', $label('2026-12-25 00:05'));
        $this->assertSame('Hôm qua, 23:59', $label('2026-12-24 23:59'));
        $this->assertSame('23/12, 08:00', $label('2026-12-23 08:00'));
        $this->assertSame('31/12/2025, 08:00', $label('2025-12-31 08:00'));
    }

    public function test_items_the_shop_no_longer_sells_are_named_and_never_lead_the_page(): void
    {
        $tea = $this->product('Trà đào');
        $gone = $this->product('Trà hết', ['is_available' => false]);
        $this->order('CON-BAN', 'completed', '2026-12-20 09:00', ['Trà đã xóa', $tea]);
        $this->order('KHONG-BAN', 'completed', '2026-12-24 09:00', ['Trà đã xóa', $gone]);

        ['last' => $last, 'past' => $past] = $this->sections();

        // Lần gần nhất không còn món nào đang bán thì lùi về lần còn đặt lại được.
        $this->assertStringContainsString(route('orders.reorder', 'CON-BAN'), $last);
        $this->assertStringContainsString('Đã ngừng bán', $last);
        $this->assertLessThan(strpos($last, 'Trà đã xóa'), strpos($last, 'Trà đào'));
        $this->assertStringNotContainsString('disabled', $last);

        $this->assertSame(['KHONG-BAN'], $this->codes($past));
        $this->assertStringContainsString('Đã ngừng bán', $past);
        $this->assertStringContainsString('Đang tạm hết', $past);
        $this->assertMatchesRegularExpression('/aria-label="Đặt lại đơn KHONG-BAN" disabled/u', $past);
        $this->get('/don-hang/KHONG-BAN')->assertOk()->assertSee('Quán đang không bán món nào trong đơn này.');

        Category::query()->update(['is_active' => false]);
        $this->assertSame('', $this->sections()['last']);
    }

    public function test_long_orders_are_cut_to_three_items(): void
    {
        $products = array_map(fn (int $i) => $this->product("Món số $i"), range(1, 5));
        $this->order('A', 'completed', '2026-12-24 09:00', $products);
        $this->order('B', 'completed', '2026-12-23 09:00', $products);

        foreach (['last', 'past'] as $section) {
            $html = $this->sections()[$section];
            $this->assertStringContainsString('Món số 3', $html);
            $this->assertStringNotContainsString('Món số 4', $html);
            $this->assertStringContainsString('và 2 món khác', $html);
        }
    }

    public function test_payment_is_mentioned_on_past_orders_only_when_it_is_odd(): void
    {
        $tea = $this->product('Trà đào');
        $this->order('DAU', 'completed', '2026-12-25 09:00', [$tea]);
        $past = function (string $status, bool $paid) use ($tea) {
            Order::where('order_code', 'X')->delete();
            $this->order('X', $status, '2026-12-20 09:00', [$tea], ['paid_at' => $paid ? now() : null]);

            return $this->sections()['past'];
        };

        $this->assertStringContainsString('Tổng đơn', $past('completed', true));
        $this->assertStringContainsString('Chưa thanh toán', $past('completed', false));
        $this->assertStringContainsString('Tổng đơn', $past('cancelled', false));
        $this->assertStringContainsString('Đã thanh toán', $past('cancelled', true));
    }

    public function test_pages_hold_every_past_order_once(): void
    {
        $tea = $this->product('Trà đào');
        // Cùng một phút, để chắc thứ tự không phụ thuộc cơ sở dữ liệu trả dòng nào trước.
        foreach (range(1, 15) as $i) {
            $this->order("DON-$i", $i % 4 ? 'completed' : 'cancelled', '2026-12-20 09:00', [$tea]);
        }
        $this->order('DANG-LAM', 'pending', '2026-12-25 14:00', [$tea]);

        $first = $this->sections();
        $second = $this->sections('/don-hang?page=2');

        $this->assertSame(['DON-15'], $this->codes($first['last']));
        $this->assertSame(['DANG-LAM'], $this->codes($first['open']));
        $this->assertCount(12, $this->codes($first['past']));
        $this->assertSame(array_map(fn (int $i) => "DON-$i", range(14, 1)), [...$this->codes($first['past']), ...$this->codes($second['past'])]);
        $this->assertSame(['', ''], [$second['open'], $second['last']]);

        $this->get('/don-hang?page=9')->assertOk()->assertSee('Trang này không có đơn nào.')->assertDontSee('Bạn chưa đặt đơn nào');
    }

    public function test_a_new_customer_sees_something_to_order(): void
    {
        $this->product('Trà ẩn', ['is_available' => false, 'is_featured' => true]);
        $this->product('Trà thường');
        $this->product('Trà nổi bật', ['is_featured' => true]);

        $this->get('/don-hang')->assertOk()->assertSee('Bạn chưa đặt đơn nào')
            ->assertSeeInOrder(['Trà nổi bật', 'Trà thường'])->assertDontSee('Trà ẩn')->assertDontSee('Gọi lại như lần trước');

        Product::query()->delete();
        $this->get('/don-hang')->assertOk()->assertSee('Chọn món');
    }

    public function test_more_orders_cost_no_more_queries_or_disk_checks(): void
    {
        $products = array_map(fn (int $i) => $this->product("Món số $i", ['image' => "products/$i.webp"]), range(1, 3));
        $checked = [];
        $disk = $this->mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnUsing(function (string $path) use (&$checked) {
            $checked[] = $path;

            return true;
        });
        $disk->shouldReceive('url')->andReturnUsing(fn (string $path) => "/storage/$path");
        Storage::set('public', $disk);
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/don-hang')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->order('MO-1', 'pending', '2026-12-25 14:00', $products);
        $this->order('XONG-1', 'completed', '2026-12-24 14:00', $products);
        $this->order('XONG-2', 'completed', '2026-12-23 14:00', $products);
        $queries(); // lần đầu có thêm truy vấn nạp cài đặt quán
        $few = $queries();
        foreach (range(3, 12) as $i) {
            $this->order("XONG-$i", 'completed', '2026-12-22 14:00', [...$products, 'Trà đã xóa']);
            $this->order("MO-$i", 'preparing', '2026-12-25 14:00', $products);
        }
        $checked = [];

        $this->assertSame($few, $queries());
        $this->assertSame(['products/1.webp', 'products/2.webp', 'products/3.webp'], $checked);
    }
}
