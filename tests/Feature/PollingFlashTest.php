<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Yêu cầu tự hỏi lại (theo dõi đơn, bàn đơn) chen vào trước khi trang sau kịp hiện thông báo. */
class PollingFlashTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['customer_name' => 'An Thử', 'phone' => '0900123456', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];

    public function test_order_tracking_poll_keeps_the_price_notice_and_typed_details(): void
    {
        $product = Category::create(['name' => 'Món', 'slug' => 'mon'])->products()
            ->create(['name' => 'Flan', 'slug' => 'flan', 'price' => 10000, 'has_options' => false]);
        $add = fn () => $this->post('/gio-hang/them', ['product_id' => $product->id, 'quantity' => 1, 'spice' => 'none']);
        $add();
        $this->post('/thanh-toan', $this->form + $this->seen())->assertRedirect(route('checkout.success'));
        $add();
        $seen = $this->seen();
        $product->update(['price' => 15000]);

        $this->post('/thanh-toan', $this->form + $seen)->assertRedirect(route('checkout.index'));
        $this->getJson(route('checkout.success'))->assertOk();
        $this->get('/thanh-toan')->assertSee('10.000đ nay là 15.000đ')->assertSee('An Thử');

        // Thông báo chỉ hiện một lần, lần hỏi lại sau đó không làm nó sống lại.
        $this->getJson(route('checkout.success'))->assertOk();
        $this->get('/thanh-toan')->assertDontSee('nay là');
        $this->assertSame(1, Order::count());
    }

    public function test_order_desk_poll_keeps_the_staff_message(): void
    {
        $order = Order::create($this->form + ['order_code' => 'ORD-1', 'status' => 'pending', 'subtotal' => 10000, 'total' => 10000]);
        $this->actingAs(User::factory()->create(['role' => 'staff']));

        foreach (['/admin/orders/check-new?after_id=0', '/admin/orders?partial=1'] as $poll) {
            $this->put("/admin/orders/$order->id/payment", ['paid' => 1])->assertSessionHas('error');
            $this->get($poll)->assertOk();
            $this->get("/admin/orders/$order->id")->assertSee('Đơn tiền mặt được ghi nhận khi hoàn thành.');
        }
    }
}
