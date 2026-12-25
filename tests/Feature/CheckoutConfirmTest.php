<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Option;
use App\Models\Order;
use App\Models\Product;
use App\Services\CartService;
use App\Services\PricingService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class CheckoutConfirmTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private const CUSTOMER = ['customer_name' => 'Hà', 'phone' => '0900000002', 'address' => '12 Lê Lợi', 'note' => 'Gọi trước', 'payment_method' => 'cod'];

    private Product $product;

    private Option $topping;

    /** Giỏ có 2 ly size M có Kem, đơn giá 35.000đ, tạm tính 70.000đ. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->product = $this->asDrink(Category::create(['name' => 'Trà', 'slug' => 'tra'])->products()
            ->create(['name' => 'Trà đào', 'slug' => 'tra-dao', 'price' => 25000, 'is_available' => true]), ['Kem' => 5000]);
        $this->topping = Option::where('name', 'Kem')->sole();
        app(CartService::class)->add($this->product->fresh(), 2, $this->pick($this->product, ['Size M', 'Kem']));
    }

    private function useCoupon(int $value = 10000, int $minimum = 0): Coupon
    {
        $coupon = Coupon::create(['code' => 'GIAM', 'type' => 'fixed', 'value' => $value, 'min_order_value' => $minimum, 'is_active' => true]);
        $this->post(route('cart.coupon.apply'), ['code' => 'GIAM'])->assertSessionHas('success');

        return $coupon;
    }

    /** Đọc hai mã trong trang như trình duyệt của khách, chưa bấm đặt. */
    private function openCheckout(): array
    {
        return $this->readSeen($this->get('/thanh-toan')->assertOk());
    }

    private function readSeen(TestResponse $page): array
    {
        $seen = [];
        foreach (['delivery', 'takeaway'] as $fulfillment) {
            $this->assertSame(1, preg_match('/<input type="hidden" name="seen\['.$fulfillment.'\]" value="([0-9a-f]{64})"/', $page->getContent(), $match), "Trang chưa có input seen[$fulfillment]");
            $seen[$fulfillment] = $match[1];
        }

        return $seen;
    }

    private function order(mixed $seen, string $fulfillment = 'delivery'): TestResponse
    {
        return $this->from('/thanh-toan')->post('/thanh-toan', compact('seen', 'fulfillment') + self::CUSTOMER);
    }

    private function assertAskedAgain(TestResponse $response, string $total, string $fulfillment = 'delivery'): TestResponse
    {
        $response->assertRedirect('/thanh-toan')
            ->assertSessionHas('error', fn ($error) => str_contains($error, "Tổng tiền là $total.") && str_contains($error, 'bấm Đặt hàng lần nữa'));
        foreach (compact('fulfillment') + self::CUSTOMER as $field => $value) {
            $response->assertSessionHasInput($field, $value);
        }
        $this->assertArrayNotHasKey('seen', session()->getOldInput());
        $this->assertDatabaseCount('orders', 0);
        $this->assertNotEmpty(app(CartService::class)->items());

        return $response;
    }

    public static function changes(): array
    {
        return [
            'tăng giá món' => ['price up', '85.000đ', 85000, 'Trà đào: 35.000đ nay là 40.000đ'],
            'giảm giá món' => ['price down', '55.000đ', 55000, 'Trà đào: 35.000đ nay là 25.000đ'],
            'đổi phụ thu size' => ['size', '79.000đ', 79000, 'Trà đào: 35.000đ nay là 37.000đ'],
            'đổi giá topping' => ['topping', '81.000đ', 81000, 'Trà đào: 35.000đ nay là 38.000đ'],
            'đổi phí giao' => ['shipping', '80.000đ', 80000, 'Thông tin đơn vừa được cập nhật.'],
            'đổi giá trị mã giảm giá' => ['coupon', '82.000đ', 82000, 'Thông tin đơn vừa được cập nhật.'],
        ];
    }

    #[DataProvider('changes')]
    public function test_changed_total_needs_a_second_confirmation(string $change, string $shown, int $total, string $reason): void
    {
        // 70.000 - 10.000 + 15.000 = 75.000đ trước khi quán đổi.
        $coupon = $this->useCoupon();
        $seen = $this->openCheckout();
        match ($change) {
            'price up' => $this->product->update(['price' => 30000]),
            'price down' => $this->product->update(['price' => 15000]),
            'size' => Option::where('label', 'Size M')->update(['price' => 7000]),
            'topping' => $this->topping->update(['price' => 8000]),
            'shipping' => app(ShopSettings::class)->save(['shipping_fee' => 20000]),
            'coupon' => $coupon->update(['value' => 3000]),
        };

        $this->assertAskedAgain($this->order($seen), $shown)
            ->assertSessionHas('error', fn ($error) => str_contains($error, $reason));

        $page = $this->get('/thanh-toan')->assertOk()->assertSee($shown)->assertSee('value="Hà"', false)->assertSee('value="12 Lê Lợi"', false);
        $this->order($this->readSeen($page))->assertRedirect(route('checkout.success'));
        $this->assertSame($total, Order::sole()->total);
    }

    public function test_other_tab_changing_the_cart_needs_confirmation(): void
    {
        $seen = $this->openCheckout();
        $snack = $this->asSnack($this->product->category->products()->create(['name' => 'Bánh tráng', 'slug' => 'banh', 'price' => 20000]));
        $this->post('/gio-hang/them', $this->itemForm($snack));
        $this->product->update(['price' => 27000]);
        $this->get('/gio-hang')->assertSee('nay là');

        // 2 × 37.000 + 20.000 + 15.000.
        $this->assertAskedAgain($this->order($seen), '109.000đ');
    }

    public function test_missing_or_malformed_digest_never_creates_an_order(): void
    {
        $seen = $this->openCheckout();

        $this->assertAskedAgain($this->from('/thanh-toan')->post('/thanh-toan', ['fulfillment' => 'takeaway'] + self::CUSTOMER), '70.000đ', 'takeaway');
        foreach (['abc', [], ['takeaway' => [$seen['takeaway']]], ['takeaway' => ''], ['delivery' => $seen['delivery']]] as $bad) {
            $this->assertAskedAgain($this->order($bad, 'takeaway'), '70.000đ', 'takeaway');
        }
    }

    public function test_switching_to_pickup_orders_at_once(): void
    {
        $this->order($this->openCheckout(), 'takeaway')->assertRedirect(route('checkout.success'));

        $order = Order::sole();
        $this->assertSame(['takeaway', 0, 70000], [$order->fulfillment, $order->shipping_fee, $order->total]);
    }

    public function test_shipping_fee_change_does_not_bother_pickup_customers(): void
    {
        $seen = $this->openCheckout();
        app(ShopSettings::class)->save(['shipping_fee' => 20000]);

        $this->order($seen, 'takeaway')->assertRedirect(route('checkout.success'));
        $this->assertSame(70000, Order::sole()->total);
    }

    public function test_price_drop_below_coupon_minimum_blocks_with_the_coupon_reason(): void
    {
        $this->useCoupon(minimum: 50000);
        $seen = $this->openCheckout();
        $this->product->update(['price' => 10000]);

        $this->order($seen)->assertRedirect('/thanh-toan')
            ->assertSessionHas('error', 'Đơn chưa đạt giá trị tối thiểu của mã giảm giá. Giá vừa thay đổi. Trà đào: 35.000đ nay là 20.000đ.')
            ->assertSessionHasInput('address', '12 Lê Lợi');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('GIAM', session(PricingService::SESSION_KEY));

        // Đọc lại mã xác nhận mới cũng không đặt được khi mã giảm giá còn trong giỏ.
        $this->order($this->openCheckout())->assertSessionHas('error', 'Đơn chưa đạt giá trị tối thiểu của mã giảm giá.');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_price_rise_is_reported_when_the_coupon_is_switched_off(): void
    {
        $coupon = $this->useCoupon();
        $seen = $this->openCheckout();
        $coupon->update(['is_active' => false]);
        $this->product->update(['price' => 30000]);

        $this->order($seen)->assertRedirect('/thanh-toan')
            ->assertSessionHas('error', 'Mã giảm giá không còn hiệu lực. Giá vừa thay đổi. Trà đào: 35.000đ nay là 40.000đ.');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_price_rise_is_reported_when_the_order_exceeds_the_money_limit(): void
    {
        $seen = $this->openCheckout();
        $this->product->update(['price' => 5000000000]);

        $this->order($seen)->assertRedirect(route('cart.index'))
            ->assertSessionHas('error', 'Đơn vượt giới hạn thanh toán. Vui lòng chia thành nhiều đơn. Giá vừa thay đổi. Trà đào: 35.000đ nay là 5.000.010.000đ.');
        $this->assertDatabaseCount('orders', 0);
    }

    public static function pageTotals(): array
    {
        return [
            'có phí giao' => [0, 'Giao tận nơi: 85.000đ. Nhận tại quán: 70.000đ.'],
            'có mã giảm giá' => [10000, 'Giao tận nơi: 75.000đ. Nhận tại quán: 60.000đ.'],
            // Ngưỡng tính trước mã giảm giá: 70.000đ đạt ngưỡng dù chỉ còn trả 60.000đ.
            'miễn phí giao và mã giảm giá' => [10000, 'Giao tận nơi: 60.000đ. Nhận tại quán: 60.000đ.', 70000],
        ];
    }

    #[DataProvider('pageTotals')]
    public function test_page_shows_both_totals_before_any_script_runs(int $discount, string $line, ?int $freeFrom = null): void
    {
        if ($discount) {
            $this->useCoupon($discount);
        }
        if ($freeFrom) {
            app(ShopSettings::class)->save(['free_shipping_from' => $freeFrom]);
        }

        foreach (['delivery', 'takeaway'] as $fulfillment) {
            $page = $this->withSession(['_old_input' => compact('fulfillment')])->get('/thanh-toan')->assertOk()
                ->assertViewHas('fulfillment', $fulfillment)
                ->assertSee('id="both-totals"', false)->assertSee($line)->assertDontSee('<noscript', false);
            $this->assertDoesNotMatchRegularExpression('/id="both-totals"[^>]*\shidden/', $page->getContent());
        }
    }

    public function test_back_button_after_change_asks_again(): void
    {
        $seen = $this->openCheckout();
        $this->product->update(['price' => 30000]);

        foreach ([1, 2] as $_) {
            $this->assertAskedAgain($this->order($seen), '95.000đ');
        }
    }

    /** @return array<string, array{callable(self): void, string}> */
    public static function sameTotalChanges(): array
    {
        return [
            'đổi tên topping' => [fn (self $t) => $t->topping->update(['name' => 'Pudding']), 'Kem nay là Pudding'],
            'đổi tên món' => [fn (self $t) => $t->product->update(['name' => 'Trà vải']), 'Trà đào nay là Trà vải'],
            'đổi tên rồi giỏ đã cập nhật ở tab khác' => [function (self $t) {
                $t->topping->update(['name' => 'Pudding']);
                $t->get('/gio-hang')->assertSee('Kem nay là Pudding');
            }, 'Thông tin đơn vừa được cập nhật'],
            'sửa ghi chú ở tab khác' => [fn (self $t) => $t->post('/gio-hang/ghi-chu', ['row_id' => array_key_first(session('cart')), 'note' => 'Không lấy đá']), 'Thông tin đơn vừa được cập nhật'],
        ];
    }

    #[DataProvider('sameTotalChanges')]
    public function test_different_item_at_the_same_total_needs_confirmation(callable $change, string $notice): void
    {
        $seen = $this->openCheckout();
        $change($this);

        $response = $this->order($seen);
        $this->assertSame(0, Order::count());
        $response->assertRedirect('/thanh-toan')
            ->assertSessionHas('error', fn ($error) => str_contains($error, $notice) && str_contains($error, 'bấm Đặt hàng lần nữa'));

        $this->order($this->openCheckout())->assertSessionHas('success');
        $this->assertSame(1, Order::count());
    }

    public function test_notice_states_shipping_and_discount_when_several_things_change(): void
    {
        $this->useCoupon();
        $seen = $this->openCheckout();
        $this->product->update(['price' => 26000]);
        app(ShopSettings::class)->save(['shipping_fee' => 20000]);

        $this->order($seen)->assertSessionHas('error', fn ($error) => str_contains($error, '35.000đ nay là 36.000đ')
            && str_contains($error, 'Tổng tiền là 82.000đ. Trong đó phí giao 20.000đ, đã giảm 10.000đ.'));
    }
}
