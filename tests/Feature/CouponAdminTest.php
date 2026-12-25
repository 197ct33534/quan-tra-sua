<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CouponAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 14:48:30');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function coupon(string $code, array $extra = []): Coupon
    {
        return Coupon::create($extra + ['code' => $code, 'type' => 'percent', 'value' => 10, 'min_order_value' => 0, 'is_active' => true]);
    }

    private function used(string $code, int $times, array $extra = []): void
    {
        for ($i = 0; $i < $times; $i++) {
            Order::create($extra + [
                'order_code' => $code.'-'.uniqid(), 'customer_name' => 'Khách', 'phone' => '0900000000', 'fulfillment' => 'takeaway', 'payment_method' => 'cod',
                'coupon_code' => $code, 'subtotal' => 30000, 'discount' => 3000, 'shipping_fee' => 0, 'total' => 27000, 'status' => 'completed',
            ]);
        }
    }

    /** Mỗi trạng thái một mã, tạo theo thứ tự ngược với thứ tự hiển thị. */
    private function oneOfEach(): void
    {
        $this->coupon('DANGCHAY', ['usage_limit' => 5, 'expires_at' => now()->addDays(2)->addHour()]);
        $this->coupon('SAPCHAY', ['starts_at' => now()->addDays(4)]);
        $this->coupon('HETHAN', ['expires_at' => now()->subDays(3)]);
        $this->coupon('HETLUOT', ['usage_limit' => 2]);
        $this->coupon('DANGTAT', ['is_active' => false, 'starts_at' => now()->addDay()]);
        $this->used('DANGCHAY', 4);
        $this->used('DANGCHAY', 1, ['status' => 'cancelled']);
        $this->used('HETLUOT', 2);
    }

    public function test_preview_amounts_match_the_shared_cases(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/fixtures/coupon-amounts.json')), true) as $case) {
            $coupon = new Coupon(['type' => $case['type'], 'value' => $case['value'], 'min_order_value' => 0, 'is_active' => true]);
            $this->assertSame($case['off'], $coupon->amountOff($case['subtotal']));
            $this->assertSame($case['off'], $coupon->discountFor($case['subtotal']));
            $this->assertSame($case['short'], $coupon->amountShort());
        }
    }

    public function test_state_explains_why_a_coupon_does_not_run(): void
    {
        $this->oneOfEach();
        $coupons = Coupon::withCount('uses')->get()->keyBy('code');

        $this->assertSame(
            ['DANGCHAY' => 'running', 'SAPCHAY' => 'upcoming', 'HETHAN' => 'expired', 'HETLUOT' => 'used_up', 'DANGTAT' => 'off'],
            $coupons->map->state()->all(),
        );
        $this->assertSame(['DANGCHAY'], $coupons->filter->isCurrentlyValid()->keys()->all());
        $this->assertSame('used_up', Coupon::firstWhere('code', 'HETLUOT')->state(), 'Chưa đếm sẵn thì tự đếm lượt dùng');
        $this->assertSame('expired', $this->coupon('VUAHET', ['expires_at' => now()])->state(), 'Đúng giờ kết thúc là hết hạn');
    }

    public function test_list_puts_running_coupons_first_and_shows_what_is_left(): void
    {
        $this->oneOfEach();

        $this->get('/admin/coupons')->assertOk()
            ->assertSeeInOrder(['Đang chạy', 'DANGCHAY', 'còn 1 lượt', 'Đã giảm 12.000đ', 'Còn 2 ngày', 'Sắp chạy', 'SAPCHAY', 'Bắt đầu sau', '4 ngày', 'Đã nghỉ', 'DANGTAT', 'Đang tắt', 'HETLUOT', 'Đã hết lượt', 'HETHAN', 'Đã hết hạn', '3 ngày trước'])
            ->assertSee('data-confirm="Xóa mã HETHAN?"', false);
    }

    public function test_running_coupons_come_before_newer_ended_ones_on_the_first_page(): void
    {
        $this->coupon('CONCHAY');
        for ($i = 0; $i < 20; $i++) {
            $this->coupon("HET{$i}", ['expires_at' => now()->subDay()]);
        }

        $this->get('/admin/coupons')->assertSee('CONCHAY');
        $this->get('/admin/coupons?page=2')->assertDontSee('CONCHAY')->assertSee('HET0');
        $this->get('/admin/coupons?page=3')->assertSee('Về trang đầu')->assertDontSee('Tạo mã đầu tiên');
    }

    public function test_list_query_count_does_not_grow_with_coupons(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/admin/coupons')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->coupon('MOT', ['usage_limit' => 3]);
        $this->used('MOT', 1);
        $one = $count();
        for ($i = 0; $i < 12; $i++) {
            $this->coupon("THEM{$i}", ['usage_limit' => 3]);
            $this->used("THEM{$i}", 2);
        }

        $this->assertSame($one, $count());
    }

    public function test_empty_list_invites_the_first_coupon(): void
    {
        $this->get('/admin/coupons')->assertSee('Chưa có mã nào')->assertSee('Tạo mã đầu tiên');
    }

    public function test_edit_form_renders_the_ticket_from_saved_data(): void
    {
        $coupon = $this->coupon('MUNG', ['type' => 'fixed', 'value' => 20000, 'min_order_value' => 120000, 'usage_limit' => 50, 'description' => 'Mừng quán mới', 'expires_at' => now()->addDays(10)]);
        $this->coupon('KHAC');
        $this->used('MUNG', 3);

        $this->get("/admin/coupons/{$coupon->id}/edit")->assertOk()
            ->assertSeeInOrder(['MUNG', 'Mừng quán mới', 'Đơn từ 120.000đ', '120.000đ', 'Khách trả', '100.000đ', 'Tối đa 50 lượt, đã dùng 3', 'đến 14:48 04/01/2027'])
            ->assertSee('Đã có 3 đơn dùng mã này')
            ->assertSee('data-taken="[&quot;KHAC&quot;]"', false)
            ->assertSee('name="type" value="fixed" class="sr-only" required checked', false);
    }

    public function test_rejected_form_keeps_what_was_typed_and_marks_each_field(): void
    {
        $this->coupon('TRUNG');
        $this->from('/admin/coupons/create')->post('/admin/coupons', [
            'code' => 'trung', 'type' => 'fixed', 'value' => 0, 'min_order_value' => 50000, 'usage_limit' => 0, 'description' => 'Lời mời',
            'starts_at' => '2026-12-30T10:00', 'expires_at' => '2026-12-29T10:00', 'is_active' => 0,
        ])->assertRedirect('/admin/coupons/create')->assertSessionHasErrors(['code', 'value', 'usage_limit', 'expires_at']);

        $html = $this->get('/admin/coupons/create')->assertOk()
            ->assertSee('value="Lời mời"', false)->assertSee('value="50000"', false)->assertSee('value="2026-12-29T10:00"', false)
            ->assertSee('name="type" value="fixed" class="sr-only" required checked', false)->getContent();
        $this->assertSame(4, substr_count($html, 'aria-invalid="true"'));
        $this->assertSame(4, substr_count($html, 'class="field-error"'));
        $this->assertDoesNotMatchRegularExpression('/id="is_active"[^>]*checked/', $html);
    }
}
