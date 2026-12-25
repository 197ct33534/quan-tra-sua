<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\SalesReport;
use App\Services\ShopSettings;
use App\Support\SalesChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Số liệu và cách vẽ biểu đồ ở Tổng quan, Báo cáo. */
class SalesChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Thứ Sáu.
        $this->travelTo(Carbon::parse('2026-12-25 14:30:00'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function sale(string $completedAt, int $total, array $data = []): Order
    {
        $order = Order::create($data + [
            'order_code' => strtoupper(uniqid()), 'customer_name' => 'Hà', 'phone' => '0900000002', 'fulfillment' => 'takeaway',
            'payment_method' => 'cod', 'status' => 'completed', 'completed_at' => $completedAt, 'subtotal' => $total, 'total' => $total,
        ]);
        $order->forceFill(['created_at' => $completedAt])->save();

        return $order;
    }

    private function product(string $name): Product
    {
        return Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà'])->products()->create(['name' => $name, 'slug' => str($name)->slug(), 'price' => 25000]);
    }

    public function test_previous_period_has_the_same_length_and_stops_at_the_same_time(): void
    {
        $this->sale('2026-12-25 10:00:00', 120000);
        // 7 ngày trước đó: 12/12 đến 18/12, ngày cuối chỉ tính tới 14:30.
        $this->sale('2026-12-12 00:00:00', 40000);
        $this->sale('2026-12-18 14:30:00', 60000);
        $this->sale('2026-12-18 14:31:00', 999000);
        $this->sale('2026-12-11 23:59:59', 999000);

        $this->get('/admin/reports?range=7')->assertOk()
            ->assertViewHas('revenue', 120000)
            ->assertViewHas('previous', fn ($p) => $p['revenue'] === 100000 && $p['count'] === 2 && $p['average'] === 50000 && $p['partial'])
            ->assertSee('Tăng 20%')->assertSee('so với 7 ngày trước đó')->assertSee('12/12 đến 18/12, tới 14:30');
    }

    public function test_finished_period_is_compared_with_whole_days(): void
    {
        $this->sale('2026-12-24 09:00:00', 50000);
        $this->sale('2026-12-23 23:59:59', 100000);

        $this->get('/admin/reports?from=2026-12-24&to=2026-12-24')->assertOk()
            ->assertViewHas('previous', fn ($p) => $p['revenue'] === 100000 && ! $p['partial'])
            ->assertSee('Giảm 50%')->assertSee('so với ngày 23/12');
        // Kỳ trước trống thì nói rõ, không bịa ra phần trăm.
        $this->get('/admin/reports?from=2026-12-23&to=2026-12-23')->assertOk()
            ->assertSee('Kỳ trước chưa có doanh thu')->assertDontSee('Tăng ');
        // Kỳ chưa tới thì không có gì để so.
        $this->get('/admin/reports?from=2027-01-01&to=2027-01-02')->assertOk()->assertViewHas('previous', null);
    }

    public function test_change_is_null_without_a_base(): void
    {
        $this->assertNull(SalesReport::change(5, 0));
        $this->assertSame(-100, SalesReport::change(0, 5));
        $this->assertSame(0, SalesReport::change(1001, 1000));
        $this->assertSame(1150, SalesReport::change(125, 10));
    }

    public function test_dashboard_highlights_today_and_labels_days_in_vietnamese(): void
    {
        $this->sale('2026-12-25 09:15:00', 80000);
        $this->sale('2026-12-24 14:30:00', 50000);
        $this->sale('2026-12-24 20:00:00', 150000);

        $html = $this->get('/admin')->assertOk()
            ->assertViewHas('today', fn ($t) => $t['revenue'] === 80000)
            ->assertViewHas('yesterday', fn ($t) => $t['revenue'] === 50000)
            ->assertSee('Tăng 60%')->assertSee('so với 50.000đ cùng giờ hôm qua')->assertSee('Hôm qua, cả ngày 200.000đ')
            ->assertSee('aria-label="Hôm nay 25/12: 80.000đ"', false)
            ->assertSee('aria-label="Thứ Năm 24/12: 200.000đ"', false)
            ->assertSee('aria-label="Chủ nhật 20/12: 0đ"', false)
            ->assertViewHas('chart', fn ($c) => $c['points']['2026-12-25']['focus'] && ! $c['points']['2026-12-24']['focus'] && $c['points']['2026-12-24']['cap'] && $c['average'] === 40000)
            ->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b(Mon|Tue|Wednes|Thurs|Fri|Satur|Sun)(day)?\b/', strip_tags($html));
    }

    public function test_report_highlights_the_best_day(): void
    {
        $this->sale('2026-12-25 09:15:00', 80000);
        $this->sale('2026-12-21 20:00:00', 150000);

        $this->get('/admin/reports?range=7')->assertOk()->assertSee('Cao nhất: Thứ Hai 21/12, 150.000đ')
            ->assertViewHas('dayChart', fn ($c) => array_keys(array_filter($c['points'], fn ($p) => $p['focus'])) === ['2026-12-21']
                && array_sum(array_column($c['points'], 'value')) === 230000);
    }

    public function test_long_period_is_drawn_by_week_but_the_table_keeps_every_day(): void
    {
        $this->sale('2026-12-25 09:00:00', 70000);
        $this->sale('2026-12-21 09:00:00', 30000);
        $this->sale('2026-12-20 09:00:00', 45000);
        $this->sale('2026-10-01 09:00:00', 55000);

        $this->get('/admin/reports?from=2026-09-27&to=2026-12-25')->assertOk()->assertSee('Doanh thu từng tuần')
            ->assertSee('Cao nhất: tuần 21/12 đến 25/12, 100.000đ')
            ->assertViewHas('daily', fn ($d) => count($d) === 90)
            ->assertViewHas('dayChart', function ($c) {
                $weeks = array_column($c['points'], 'value', 'name');

                // 27/09 là Chủ nhật nên tuần đầu chỉ có một ngày.
                return count($c['rows']) === 90 && count($weeks) === 14 && $weeks['Ngày 27/09'] === 0
                    && $weeks['28/09 đến 04/10'] === 55000 && $weeks['14/12 đến 20/12'] === 45000 && $weeks['21/12 đến 25/12'] === 100000;
            });
        $this->assertFalse(SalesChart::days(array_fill_keys(array_map(fn ($i) => today()->subDays($i)->toDateString(), range(61, 0)), 1000))['weekly']);
    }

    public function test_average_ignores_days_that_have_not_come(): void
    {
        $chart = SalesChart::days(['2026-12-24' => 100000, '2026-12-25' => 50000, '2026-12-26' => 0, '2026-12-27' => 0]);

        $this->assertSame(75000, $chart['average']);
    }

    public function test_hour_chart_covers_opening_hours_and_sales_outside_them(): void
    {
        $hourly = array_replace(array_fill(0, 24, 0), [9 => 100, 12 => 500, 13 => 300, 23 => 50]);

        $this->assertSame([8, 23], SalesChart::window($hourly, '08:00', '22:00'));
        unset($hourly[23]);
        $hourly[23] = 0;
        $this->assertSame([8, 21], SalesChart::window($hourly, '08:00', '22:00'));
        $this->assertSame([8, 22], SalesChart::window($hourly, '08:30', '22:30'));
        // Hôm nay mới 14 giờ thì chưa vẽ buổi tối.
        $this->assertSame([8, 14], SalesChart::window($hourly, '08:00', '22:00', 14));
        // Quán mở xuyên đêm: chỉ theo giờ có doanh thu.
        $this->assertSame([9, 14], SalesChart::window($hourly, '18:00', '02:00'));
        $this->assertNull(SalesChart::window(array_fill(0, 24, 0), '08:00', '22:00'));

        $late = array_replace(array_fill(0, 24, 0), [23 => 100]);
        $this->assertSame([18, 23], SalesChart::window($late, '18:00', '02:00'));
    }

    public function test_busiest_hours(): void
    {
        $empty = array_fill(0, 24, 0);

        $this->assertSame(['from' => 12, 'to' => 14, 'value' => 800, 'share' => 80], SalesChart::busiest(array_replace($empty, [9 => 200, 12 => 500, 13 => 300])));
        $this->assertSame(['from' => 9, 'to' => 10, 'value' => 200, 'share' => 100], SalesChart::busiest(array_replace($empty, [9 => 200])));
        $this->assertSame(['from' => 23, 'to' => 24, 'value' => 200, 'share' => 100], SalesChart::busiest(array_replace($empty, [23 => 200])));
        $this->assertSame(['from' => 0, 'to' => 1, 'value' => 200, 'share' => 100], SalesChart::busiest(array_replace($empty, [0 => 200])));
        $this->assertNull(SalesChart::busiest($empty));
    }

    public function test_today_report_stops_at_the_current_hour(): void
    {
        app(ShopSettings::class)->save(['opens_at' => '07:00', 'closes_at' => '23:00']);
        $this->sale('2026-12-25 10:00:00', 40000);

        $this->get('/admin/reports')->assertOk()->assertSee('Bán nhiều nhất từ 10h đến 11h, chiếm 100% doanh thu')
            ->assertViewHas('hourly', fn ($h) => count($h) === 24)
            ->assertViewHas('hourChart', fn ($c) => array_keys($c['points']) === range(7, 14));
    }

    public function test_running_total_line_ends_at_the_current_time(): void
    {
        $slots = ['2026-12-25 09' => 100, '2026-12-25 14' => 100, '2026-12-24 10' => 100, '2026-12-24 20' => 300];
        $pace = SalesChart::pace($slots, now(), '08:00', '22:00');

        $this->assertSame(400, $pace['yesterday_total']);
        $this->assertSame([8, 22], [$pace['from'], $pace['to']]);
        // 14:30 nằm ở 6,5 trên 14 giờ, tổng 200 bằng nửa chiều cao.
        $this->assertEquals([46.43, 50], end($pace['today']));
        $this->assertEquals([100, 0], end($pace['yesterday']));
        $this->assertNull(SalesChart::pace(['2026-12-23 09' => 100], now(), '08:00', '22:00'));
    }

    public function test_money_and_percent_are_short_and_vietnamese(): void
    {
        $this->assertSame(['0', '500', '12,5k', '896k', '1,82 tr', '2 tr'], array_map(SalesChart::short(...), [0, 500, 12500, 895600, 1818750, 2000000]));
        $this->assertSame(['61,5%', '25%', '0%', '0%'], [SalesChart::percent(48, 78), SalesChart::percent(1, 4), SalesChart::percent(0, 4), SalesChart::percent(0, 0)]);
    }

    public function test_deleted_products_stay_in_the_ranking(): void
    {
        $order = $this->sale('2026-12-25 09:00:00', 90000);
        $sold = $this->product('Trà vải');
        $gone = $this->product('Trà đào cũ');
        foreach ([[$sold, 1], [$gone, 3]] as [$product, $quantity]) {
            $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $quantity, 'unit_price' => 20000, 'line_total' => 20000 * $quantity]);
        }
        $gone->delete();

        foreach (['/admin', '/admin/reports'] as $url) {
            $this->get($url)->assertOk()->assertSeeInOrder(['Trà đào cũ', 'Không còn trong thực đơn', 'Trà vải'])
                ->assertSee('images/product-default.svg');
        }
    }

    public function test_queries_do_not_grow_with_products_or_days(): void
    {
        $order = $this->sale('2026-12-25 09:00:00', 90000);
        $add = fn (int $i) => $order->items()->create(['product_id' => $this->product("Món $i")->id, 'product_name' => "Món $i", 'quantity' => $i, 'unit_price' => 1000, 'line_total' => 1000]);
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $add(1);
        $urls = ['/admin', '/admin/reports?range=7', '/admin/reports?from=2026-09-27&to=2026-12-25'];
        $before = array_map($count, $urls);
        foreach (range(2, 9) as $i) {
            $add($i);
            $this->sale(now()->subDays($i)->toDateTimeString(), 10000);
        }

        $this->assertSame($before, array_map($count, $urls));
        $this->assertSame($before[1], $before[2]);
    }

    public function test_period_without_revenue_shows_no_empty_chart(): void
    {
        $this->sale('2026-12-25 09:00:00', 50000, ['status' => 'pending', 'completed_at' => null]);

        foreach (['/admin', '/admin/reports', '/admin/reports?range=30'] as $url) {
            $this->get($url)->assertOk()->assertSee('Chưa ghi nhận doanh thu')->assertDontSee('chart-column')->assertDontSee('Xem bảng số')->assertDontSee('Món bán chạy');
        }
        // Đơn chưa xong vẫn được đếm ở phần đơn khách đặt.
        $this->get('/admin/reports')->assertSee('1 đơn khách đặt trong kỳ')->assertSee('Nhận tại quán');
    }

    public function test_csv_layout_is_unchanged(): void
    {
        $order = $this->sale('2026-12-25 09:00:00', 50000, ['fulfillment' => 'delivery']);
        $order->items()->create(['product_name' => 'Trà vải', 'quantity' => 2, 'unit_price' => 25000, 'line_total' => 50000]);
        $this->sale('2026-12-24 12:00:00', 30000, ['payment_method' => 'vietqr']);
        $this->sale('2026-12-24 12:00:00', 10000, ['status' => 'cancelled', 'completed_at' => null]);

        $hours = implode('', array_map(fn ($hour) => $hour.':00,'.([9 => 50000, 12 => 30000][$hour] ?? 0)."\r\n", range(0, 23)));
        $expected = "\xEF\xBB\xBF".'"Từ ngày",2026-12-24,"Đến ngày",2026-12-25'."\r\n"
            .'"Doanh thu",80000,"Đơn hoàn thành",2,"Trung bình",40000'."\r\n"
            .'Ngày,"Doanh thu"'."\r\n2026-12-24,30000\r\n2026-12-25,50000\r\n"
            .'Giờ,"Doanh thu"'."\r\n".$hours
            .'Món,"Số phần"'."\r\n".'"Trà vải",2'."\r\n"
            .'"Đơn đặt trong kỳ","Số đơn","Tỷ lệ"'."\r\n"
            .'"Giao hàng",1,33.33%'."\r\n".'"Tại quán",2,66.67%'."\r\nCOD,2,66.67%\r\nVietQR,1,33.33%\r\n".'"Đã hủy",1,33.33%'."\r\n";
        $csv = $this->get('/admin/reports?from=2026-12-24&to=2026-12-25&csv=1')->assertOk()->streamedContent();

        $this->assertSame($expected, $csv);
    }
}
