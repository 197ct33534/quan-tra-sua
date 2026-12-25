<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Topping;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartPriceTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Topping $topping;

    private CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->product = Category::create(['name' => 'Trà', 'slug' => 'tra'])->products()
            ->create(['name' => 'Trà đào', 'slug' => 'tra-dao', 'price' => 25000, 'has_options' => true, 'is_available' => true]);
        $this->topping = Topping::create(['name' => 'Kem', 'price' => 5000, 'is_active' => true]);
        $this->cart = app(CartService::class);
    }

    /** 2 ly size M có Kem, đơn giá 25.000 + 5.000 + 5.000 = 35.000đ. */
    private function addDrinks(): void
    {
        $this->cart->add($this->product, 2, 'M', [$this->topping->id], ['sugar' => 50, 'ice' => 0]);
    }

    private function row(): array
    {
        $this->assertCount(1, $this->cart->items());

        return array_values($this->cart->items())[0];
    }

    public function test_opening_cart_updates_prices_and_names_the_change(): void
    {
        $this->addDrinks();
        $key = array_key_first($this->cart->items());
        $this->cart->updateNote($key, 'Ít ngọt');
        $this->product->update(['price' => 27000]);
        $this->product->sizes()->where('code', 'M')->update(['price' => 6000, 'label' => 'Vừa mới']);
        $this->topping->update(['price' => 7000, 'name' => 'Kem sữa']);

        $this->get('/gio-hang')->assertOk()
            ->assertSee('Giá vừa thay đổi. Trà đào: 35.000đ nay là 40.000đ.')
            ->assertViewHas('subtotal', 80000);

        $row = $this->row();
        $this->assertSame($key, array_key_first($this->cart->items()));
        $this->assertSame([27000, 13000, 40000, 2, 80000], [$row['base_price'], $row['options_fee'], $row['unit_price'], $row['quantity'], $row['line_total']]);
        $this->assertSame([['id' => $this->topping->id, 'name' => 'Kem sữa', 'price' => 7000]], $row['toppings']);
        $this->assertSame('Vừa mới +6.000đ', $row['size_label']);
        $this->assertSame([50, 0, 'Ít ngọt'], [$row['sugar'], $row['ice'], $row['note']]);

        $this->get('/gio-hang')->assertOk()->assertDontSee('nay là');
    }

    public function test_price_drop_is_reported_too(): void
    {
        $this->addDrinks();
        $this->product->update(['price' => 20000]);

        $this->get('/gio-hang')->assertSee('35.000đ nay là 30.000đ');
        $this->assertSame(60000, $this->cart->subtotal());
    }

    public function test_renamed_product_and_topping_are_reported_once(): void
    {
        $this->addDrinks();
        $this->product->update(['name' => 'Trà đào cam sả']);
        $this->topping->update(['name' => 'Pudding']);

        $this->get('/gio-hang')->assertSee('Trà đào nay là Trà đào cam sả; Kem nay là Pudding')->assertDontSee('Giá vừa thay đổi');
        $this->get('/gio-hang')->assertSee('Trà đào cam sả')->assertDontSee('nay là');
        $this->assertSame('Trà đào cam sả', $this->row()['name']);
    }

    public function test_adding_same_item_again_reports_a_renamed_topping(): void
    {
        $this->addDrinks();
        $this->topping->update(['name' => 'Pudding']);

        $this->postJson('/gio-hang/them', [
            'product_id' => $this->product->id, 'quantity' => 1, 'size' => 'M', 'sugar' => 50, 'ice' => 0, 'toppings' => [$this->topping->id],
        ])->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'Kem nay là Pudding'));
        $this->assertCount(1, session('cart'));
    }

    public function test_adding_same_item_again_reprices_the_whole_line(): void
    {
        $this->addDrinks();
        $this->product->update(['price' => 27000]);

        $this->postJson('/gio-hang/them', [
            'product_id' => $this->product->id, 'quantity' => 1, 'size' => 'M', 'sugar' => 50, 'ice' => 0, 'toppings' => [$this->topping->id],
        ])->assertOk()
            ->assertJson(['count' => 3, 'subtotal' => 3 * 37000])
            ->assertJsonPath('message', fn ($message) => str_contains($message, '35.000đ nay là 37.000đ'));

        $this->assertSame([3, 3 * 37000], [$this->row()['quantity'], $this->row()['line_total']]);
    }

    public function test_editing_a_row_in_place_reports_its_new_price(): void
    {
        $this->addDrinks();
        $this->product->update(['price' => 27000]);

        $this->post('/gio-hang/them', [
            'row_id' => array_key_first($this->cart->items()),
            'product_id' => $this->product->id, 'quantity' => 1, 'size' => 'M', 'sugar' => 50, 'ice' => 0, 'toppings' => [$this->topping->id],
        ])->assertSessionHas('success', fn ($message) => str_contains($message, '35.000đ nay là 37.000đ'));

        $this->assertSame([1, 37000], [$this->row()['quantity'], $this->row()['line_total']]);
    }

    public function test_reorder_reports_a_repriced_line(): void
    {
        $this->actingAs($user = User::factory()->create());
        $order = Order::create(['order_code' => 'CU', 'user_id' => $user->id, 'customer_name' => 'Hà', 'phone' => '0900000002', 'status' => 'completed']);
        $order->items()->create(['product_id' => $this->product->id, 'product_name' => 'Trà đào', 'size' => 'M', 'sugar' => 50, 'ice' => 0,
            'toppings' => [['id' => $this->topping->id, 'name' => 'Kem', 'price' => 5000]], 'quantity' => 1, 'unit_price' => 35000, 'line_total' => 35000]);
        $this->addDrinks();
        $this->product->update(['price' => 27000]);

        $this->post('/don-hang/CU/dat-lai')->assertRedirect(route('cart.index'))
            ->assertSessionHas('success', fn ($message) => str_contains($message, '35.000đ nay là 37.000đ'));
        $this->assertSame(3 * 37000, $this->row()['line_total']);
    }

    public function test_unsellable_row_keeps_its_snapshot(): void
    {
        $this->addDrinks();
        $before = $this->cart->items();
        $this->product->update(['is_available' => false, 'price' => 99000, 'name' => 'Khác']);

        $this->get('/gio-hang')->assertOk()->assertSee('Trà đào')->assertDontSee('nay là');
        $this->assertSame($before, $this->cart->items());
        $this->assertSame('Món Trà đào hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.', $this->cart->refresh()['error']);
        $this->assertSame($before, $this->cart->items());
    }

    public function test_checkout_page_shows_price_change(): void
    {
        $this->addDrinks();
        $this->product->update(['price' => 27000]);

        // 2 × 37.000 + phí giao 15.000.
        $this->get('/thanh-toan')->assertOk()->assertSee('35.000đ nay là 37.000đ')->assertSee('89.000đ');
        $this->get('/thanh-toan')->assertOk()->assertDontSee('nay là');
    }

    public function test_price_change_is_not_lost_next_to_another_error(): void
    {
        $this->addDrinks();
        $gone = Category::first()->products()->create(['name' => 'Bánh tráng', 'slug' => 'banh', 'price' => 20000, 'has_options' => false]);
        $this->cart->add($gone);
        $gone->update(['is_available' => false]);
        $this->product->update(['price' => 27000]);

        $this->get('/thanh-toan')->assertRedirect(route('cart.index'))
            ->assertSessionHas('error', 'Món Bánh tráng hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục. Giá vừa thay đổi. Trà đào: 35.000đ nay là 37.000đ.');

        $this->product->update(['price' => 28000]);
        $this->withSession(['error' => 'Không thể thêm Trà cam'])->get('/gio-hang')
            ->assertSee('Không thể thêm Trà cam. Giá vừa thay đổi. Trà đào: 37.000đ nay là 38.000đ.');
    }

    public function test_describe_changes_joins_lines_and_drops_repeats(): void
    {
        $peach = ['name' => 'Trà đào', 'old' => 30000, 'new' => 35000];

        $this->assertSame(
            'Trà đào: 30.000đ nay là 35.000đ; Trà vải: 28.000đ nay là 25.000đ',
            CartService::describeChanges([$peach, $peach, ['name' => 'Trà vải', 'old' => 28000, 'new' => 25000]])
        );
    }
}
