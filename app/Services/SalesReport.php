<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

class SalesReport
{
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $result = Order::where('status', 'completed')->whereBetween('completed_at', [$from, $to])
            ->selectRaw('COUNT(*) as qty, SUM(total) as revenue')->first();

        return $this->summary((int) $result->revenue, (int) $result->qty);
    }

    /**
     * Kỳ liền trước, dài bằng kỳ đang xem. Kỳ đang xem chưa hết thì kỳ trước cũng chỉ tính tới đúng giờ này,
     * nếu không thì sáng nào doanh thu cũng thành giảm.
     *
     * @return ?array{from: CarbonInterface, to: CarbonInterface, partial: bool, revenue: int, count: int, average: int}
     */
    public function previous(CarbonInterface $from, CarbonInterface $to): ?array
    {
        if ($from->isFuture()) {
            return null;
        }
        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $partial = $to->isFuture();
        $start = $from->copy()->subDays($days);
        $end = ($partial ? now() : $to->copy())->subDays($days);

        return ['from' => $start, 'to' => $end, 'partial' => $partial] + $this->totals($start, $end);
    }

    /** Phần trăm tăng giảm. Trước đó chưa có gì thì không so được. */
    public static function change(int $now, int $before): ?int
    {
        return $before > 0 ? (int) round(($now - $before) * 100 / $before) : null;
    }

    private function summary(int $revenue, int $count): array
    {
        return ['revenue' => $revenue, 'count' => $count, 'average' => $count ? intdiv($revenue, $count) : 0];
    }

    public function breakdown(CarbonInterface $from, CarbonInterface $to): array
    {
        $daily = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $daily[$day->format('Y-m-d')] = 0;
        }
        $hourly = array_fill(0, 24, 0);
        $slots = [];
        // DATETIME có cùng dạng YYYY-MM-DD HH:MM:SS trên SQLite và MySQL.
        $count = 0;
        $rows = Order::where('status', 'completed')->whereBetween('completed_at', [$from, $to])
            ->selectRaw('SUBSTR(completed_at,1,13) as slot, SUM(total) as revenue, COUNT(*) as qty')
            ->groupBy('slot')->toBase()->get();
        foreach ($rows as $row) {
            $count += (int) $row->qty;
            $daily[substr($row->slot, 0, 10)] += (int) $row->revenue;
            $hourly[(int) substr($row->slot, 11, 2)] += (int) $row->revenue;
            $slots[$row->slot] = (int) $row->revenue;
        }
        $top = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', 'completed')->whereBetween('orders.completed_at', [$from, $to])
            ->selectRaw('product_id, MAX(order_items.product_name) as product_name, SUM(quantity) as qty')
            ->with('product:id,slug,image,image_style')
            ->groupBy('product_id')->groupByRaw('CASE WHEN product_id IS NULL THEN order_items.product_name ELSE NULL END')
            ->orderByDesc('qty')->orderBy('product_name')->limit(10)->get();

        return compact('daily', 'hourly', 'slots', 'top') + $this->summary(array_sum($daily), $count);
    }

    public function ratios(CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = Order::whereBetween('created_at', [$from, $to])->selectRaw("COUNT(*) as qty,
            SUM(CASE WHEN fulfillment='delivery' THEN 1 ELSE 0 END) as delivery,
            SUM(CASE WHEN payment_method='cod' THEN 1 ELSE 0 END) as cod,
            SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as cancelled")->first();
        $placed = (int) $counts->qty;
        $ratios = ['Giao hàng' => (int) $counts->delivery, 'Tại quán' => $placed - $counts->delivery,
            'COD' => (int) $counts->cod, 'VietQR' => $placed - $counts->cod, 'Đã hủy' => (int) $counts->cancelled];

        return compact('placed', 'ratios');
    }
}
