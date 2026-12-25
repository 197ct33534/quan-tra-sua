<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class CartServiceTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    protected CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cart = app(CartService::class);
    }

    private function product(array $attrs = []): Product
    {
        $category = Category::create(['name' => 'Trà sữa', 'slug' => 'tra-sua-' . uniqid()]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Trà sữa truyền thống',
            'slug' => 'sp-' . uniqid(),
            'price' => 25000,
            'is_available' => true,
        ], $attrs));
    }

    public function test_quick_add_returns_cart_quantity_and_subtotal(): void
    {
        $product = $this->product();
        foreach ([1, 2] as $quantity) {
            $this->postJson(route('cart.add'), $this->quickForm($product))
                ->assertOk()->assertJson(['count' => $quantity, 'subtotal' => $quantity * 25000]);
        }
        $this->get(route('menu'))->assertOk()->assertSee('data-subtotal', false)->assertSee('50.000đ');
    }

    public function test_gio_hang_ban_dau_rong(): void
    {
        $this->assertTrue($this->cart->isEmpty());
        $this->assertSame(0, $this->cart->count());
        $this->assertSame(0, $this->cart->subtotal());
    }

    public function test_them_san_pham_khong_co_tuy_chon(): void
    {
        $product = $this->product(['price' => 25000]);

        $this->cart->add($product, 2);

        $items = array_values($this->cart->items());
        $this->assertCount(1, $items);
        $this->assertSame(25000, $items[0]['unit_price']);
        $this->assertSame(50000, $items[0]['line_total']);
        $this->assertSame(2, $this->cart->count());
        $this->assertSame(50000, $this->cart->subtotal());
    }

    public function test_phi_size_M_va_L(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]));

        $this->cart->add($product, 1, $this->pick($product, ['Size M']));
        $this->assertSame(30000, $this->cart->subtotal()); // 25000 + 5000

        $this->cart->clear();
        $this->cart->add($product, 1, $this->pick($product, ['Size L']));
        $this->assertSame(35000, $this->cart->subtotal()); // 25000 + 10000
    }

    public function test_size_cua_mon_khac_bi_tu_choi(): void
    {
        $tea = $this->asDrink($this->product(['price' => 25000]));
        $product = $this->product(['price' => 25000]);

        try {
            $this->cart->add($product, 1, $this->pick($tea, ['Size L'])); // size L nhưng SP không có option
            $this->fail('Phải từ chối lựa chọn không thuộc món.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame("Lựa chọn của món $product->name vừa thay đổi. Bạn chọn lại giúp quán nhé.", $e->getMessage());
        }
        $this->cart->add($product, 1);

        $items = array_values($this->cart->items());
        $this->assertSame([], $items[0]['options']);
        $this->assertSame(25000, $items[0]['unit_price']); // không cộng phí size
    }

    public function test_them_topping_cong_dung_gia(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]), ['Trân châu' => 5000, 'Pudding' => 7000]);

        $this->cart->add($product, 1, $this->pick($product, ['Size M', 'Trân châu', 'Pudding']));

        // 25000 + size M 5000 + topping 5000 + 7000 = 42000
        $this->assertSame(42000, $this->cart->subtotal());
        $items = array_values($this->cart->items());
        $this->assertCount(2, array_filter($items[0]['options'], fn ($option) => $option['group'] === 'Topping'));
    }

    public function test_them_cung_san_pham_size_topping_thi_gop_so_luong(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]));

        $this->cart->add($product, 1, $this->pick($product, ['Size M']));
        $this->cart->add($product, 2, $this->pick($product, ['Size M']));

        $this->assertCount(1, $this->cart->items());
        $this->assertSame(3, $this->cart->count());
    }

    public function test_khac_size_thi_tach_dong(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]));

        $this->cart->add($product, 1, $this->pick($product, ['Size M']));
        $this->cart->add($product, 1, $this->pick($product, ['Size L']));

        $this->assertCount(2, $this->cart->items());
    }

    public function test_phi_size_lay_tu_database(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]));
        Option::where('label', 'Size M')->update(['price' => 8000]);

        $this->cart->add($product, 1, $this->pick($product, ['Size M']));

        $this->assertSame(33000, $this->cart->subtotal());
    }

    public function test_khac_duong_hoac_da_thi_tach_dong(): void
    {
        $product = $this->asDrink($this->product(['price' => 25000]));

        $this->cart->add($product, 1, $this->pick($product, ['Size L', '100% Đường', '100% Đá']));
        $this->cart->add($product, 1, $this->pick($product, ['Size L', '30% Đường', 'Không đá']));

        $this->assertSame(['Size L | 100% Đường | 100% Đá', 'Size L | 30% Đường | Không đá'],
            array_values(array_map(OrderItem::variantLine(...), $this->cart->items())));
    }

    public function test_banh_trang_luu_muc_cay_khong_luu_duong_da(): void
    {
        $product = $this->asSnack($this->product(['price' => 20000]));

        $this->cart->add($product, 1, $this->pick($product, ['Cay nhiều']));

        $items = array_values($this->cart->items());
        $this->assertSame(['Độ cay' => 'Cay nhiều'], array_column($items[0]['options'], 'name', 'group'));
        $this->assertSame('Cay nhiều', OrderItem::variantLine($items[0]));
        $this->assertSame(20000, $items[0]['unit_price']);
    }

    public function test_cap_nhat_so_luong(): void
    {
        $product = $this->product(['price' => 25000]);
        $this->cart->add($product, 1);
        $rowId = array_key_first($this->cart->items());

        $this->cart->update($rowId, 4);
        $this->assertSame(4, $this->cart->count());
        $this->assertSame(100000, $this->cart->subtotal());
    }

    public function test_cap_nhat_so_luong_ve_0_thi_xoa_item(): void
    {
        $product = $this->product(['price' => 25000]);
        $this->cart->add($product, 2);
        $rowId = array_key_first($this->cart->items());

        $this->cart->update($rowId, 0);
        $this->assertTrue($this->cart->isEmpty());
    }

    public function test_xoa_va_clear(): void
    {
        $product = $this->product(['price' => 25000]);
        $this->cart->add($product, 1);
        $rowId = array_key_first($this->cart->items());

        $this->cart->remove($rowId);
        $this->assertTrue($this->cart->isEmpty());

        $this->cart->add($product, 1);
        $this->cart->clear();
        $this->assertTrue($this->cart->isEmpty());
    }
}
