<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Quán bán gì cũng dùng được: không tab trống, không chữ chỉ hợp với đồ uống. */
class AnyTradeTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $name, int $order = 0, array $attributes = []): Category
    {
        return Category::create($attributes + ['name' => $name, 'slug' => 'dm-'.$order, 'sort_order' => $order]);
    }

    private function product(Category $category, array $attributes = []): Product
    {
        $n = Product::count() + 1;

        return $category->products()->create($attributes + ['name' => "Món $n", 'slug' => "mon-$n", 'price' => 30000, 'is_available' => true]);
    }

    /** @return list<string> Tên các tab danh mục trên trang thực đơn, không kể "Tất cả". */
    private function tabs(string $url = '/menu'): array
    {
        preg_match('~<nav[^>]*data-tabs>(.*?)</nav>~s', $this->get($url)->assertOk()->getContent(), $nav);
        preg_match_all('~<a [^>]*>([^<]*)</a>~', $nav[1], $links);

        return array_slice($links[1], 1);
    }

    public function test_only_categories_with_something_on_sale_get_a_tab(): void
    {
        $this->product($this->category('Phở', 1));
        $soldOut = $this->product($this->category('Bún', 2), ['is_available' => false]);
        $this->category('Cơm', 3);
        $this->product($this->category('Chè', 4, ['is_active' => false]));

        $this->assertSame(['Phở'], $this->tabs());

        $soldOut->update(['is_available' => true]);
        $this->assertSame(['Phở', 'Bún'], $this->tabs());
    }

    public function test_searching_and_price_filtering_keep_every_tab(): void
    {
        $this->product($this->category('Phở', 1), ['name' => 'Phở bò']);
        $this->product($this->category('Bún', 2), ['name' => 'Bún riêu', 'price' => 90000]);

        foreach (['/menu?q=ph%E1%BB%9F', '/menu?q=khongco', '/menu?max_price=50', '/menu?min_price=999', '/menu?category=dm-1&q=khongco'] as $url) {
            $this->assertSame(['Phở', 'Bún'], $this->tabs($url), $url);
        }
    }

    public function test_address_of_an_empty_category_behaves_like_an_unknown_one(): void
    {
        config(['shop.indexable' => true]);
        app(ShopSettings::class)->save(['phone' => '0900000000', 'address' => 'Địa chỉ thử']);
        $this->product($this->category('Phở', 1), ['name' => 'Phở bò']);
        $this->category('Bún', 2);

        $this->get('/menu')->assertHeaderMissing('X-Robots-Tag');
        $this->get('/menu?category=dm-2')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('rel="canonical" href="'.url()->route('menu').'"', false)
            ->assertSee('<title>Thực đơn — ', false)
            ->assertSee('Phở bò');
    }

    public function test_unexplained_change_does_not_blame_the_price(): void
    {
        app(ShopSettings::class)->save(['shipping_fee' => 15000]);
        $product = $this->product($this->category('Phở', 1), ['price' => 25000]);
        app(CartService::class)->add($product, 1, []);
        $customer = ['customer_name' => 'Hà', 'phone' => '0900000002', 'address' => '12 Lê Lợi', 'payment_method' => 'cod'];

        // Không gửi mã xác nhận: trang không biết điều gì đã đổi.
        $this->post('/thanh-toan', $customer + ['fulfillment' => 'takeaway'])->assertSessionHas('error',
            'Thông tin đơn vừa được cập nhật. Tổng tiền là 25.000đ. Bạn xem lại rồi bấm Đặt hàng lần nữa.');
        $this->post('/thanh-toan', $customer + ['fulfillment' => 'delivery'])->assertSessionHas('error',
            'Thông tin đơn vừa được cập nhật. Tổng tiền là 40.000đ. Trong đó phí giao 15.000đ. Bạn xem lại rồi bấm Đặt hàng lần nữa.');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_preparing_reads_the_same_for_any_trade(): void
    {
        $customer = User::create(['name' => 'Khách', 'email' => 'khach@test.com', 'password' => 'x', 'role' => 'customer']);
        $staff = User::create(['name' => 'Nhân viên', 'email' => 'nv@test.com', 'password' => 'x', 'role' => 'staff']);
        $order = Order::create(['user_id' => $customer->id, 'order_code' => 'DH1', 'customer_name' => 'Khách', 'phone' => '0900000000',
            'fulfillment' => 'takeaway', 'subtotal' => 30000, 'total' => 30000, 'payment_method' => 'cod', 'status' => 'confirmed']);

        $this->actingAs($staff)->get(route('admin.orders.show', $order))->assertSee('Bắt đầu chuẩn bị');
        $this->put(route('admin.orders.update', $order), ['status' => 'preparing', 'expected_status' => 'confirmed']);
        $this->assertSame('preparing', $order->fresh()->status);
        $this->actingAs($customer)->get(route('orders.show', $order->order_code))->assertSee('Đang chuẩn bị');

        $this->actingAs($staff)->put(route('admin.orders.update', $order), ['status' => 'delivering', 'expected_status' => 'preparing']);
        $this->assertSame('delivering', $order->fresh()->status);
    }

    public function test_no_drink_only_wording_for_preparing_remains(): void
    {
        foreach ([app_path(), resource_path('views')] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $this->assertStringNotContainsStringIgnoringCase('pha chế', file_get_contents($file), $file->getPathname());
            }
        }
    }

    private function assertHead(TestResponse $page, string $title, string $description): void
    {
        $name = e(app(ShopSettings::class)->all()['name']);
        $full = e($title).' — '.$name;
        $page->assertSee("<title>$full</title>", false)
            ->assertSee('<meta property="og:title" content="'.$full.'">', false)
            ->assertSee('<meta name="description" content="'.e($description), false);
    }

    public function test_home_title_and_description_name_what_is_on_sale(): void
    {
        $shop = app(ShopSettings::class)->all()['name'];
        $this->assertHead($this->get('/'), 'Đặt món online', "Khám phá thực đơn tại $shop. Chọn món");

        // Danh mục không có món bán không lên tiêu đề, và không chiếm một trong ba chỗ.
        $this->category('Trống', 1);
        $this->product($this->category('Đang ẩn', 2, ['is_active' => false]));
        $this->product($this->category('Bún', 4));
        $this->product($this->category('Phở', 3));
        $this->assertHead($this->get('/'), 'Phở, Bún | Đặt món online', "Khám phá thực đơn Phở, Bún tại $shop. Chọn món");

        $this->product($this->category('Cơm "nhà" & Cháo', 5));
        $this->product($this->category('Chè', 6));
        $this->assertHead($this->get('/'), 'Phở, Bún, Cơm "nhà" & Cháo | Đặt món online', "Khám phá thực đơn Phở, Bún, Cơm \"nhà\" & Cháo tại $shop.");
    }

    public function test_home_title_reuses_the_categories_already_loaded(): void
    {
        $this->product($this->category('Phở', 1));
        DB::enableQueryLog();

        $this->get('/')->assertOk();

        // Câu đọc bảng categories là câu có FROM đầu tiên trỏ vào nó; điều kiện exists trong câu đọc món không tính.
        $this->assertCount(1, preg_grep('/^select (?:(?! from ).)* from .categories./', array_column(DB::getQueryLog(), 'query')));
    }

    /** @return list<string> Tên các mốc trong đường dẫn khai cho máy tìm kiếm. */
    private function breadcrumbs(string $url): array
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $this->get($url)->assertOk()->getContent(), $match);
        $graph = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];

        return array_column(collect($graph)->firstWhere('@type', 'BreadcrumbList')['itemListElement'], 'name');
    }

    public function test_breadcrumbs_match_the_page(): void
    {
        $this->product($this->category('Phở', 1), ['name' => 'Phở bò', 'slug' => 'pho-bo']);
        $this->product($this->category('Bún', 2));

        $this->assertSame(['Trang chủ', 'Thực đơn'], $this->breadcrumbs('/menu'));
        $this->assertSame(['Trang chủ', 'Thực đơn', 'Phở'], $this->breadcrumbs('/menu?category=dm-1'));
        $this->assertSame(['Trang chủ', 'Thực đơn'], $this->breadcrumbs('/menu?category=khong-co'));
        $this->assertSame(['Trang chủ', 'Thực đơn', 'Phở', 'Phở bò'], $this->breadcrumbs('/san-pham/pho-bo'));
    }
}
