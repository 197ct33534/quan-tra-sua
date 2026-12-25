<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Services\SalesReport;
use App\Services\ShopSettings;
use App\Support\SalesChart;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(ReportRequest $request, SalesReport $report, ShopSettings $settings): View|StreamedResponse
    {
        [$from,$to] = $request->dates();
        $data = $report->breakdown($from, $to) + $report->ratios($from, $to);
        if (! $request->boolean('csv')) {
            $shop = $settings->all();
            // Xem riêng hôm nay thì biểu đồ giờ dừng ở giờ hiện tại.
            $until = $from->isToday() && $to->isToday() ? now()->hour : null;
            $window = SalesChart::window($data['hourly'], $shop['opens_at'], $shop['closes_at'], $until);

            return view('admin.reports', compact('from', 'to') + $data + [
                'previous' => $report->previous($from, $to),
                'dayChart' => SalesChart::days($data['daily']),
                'hourChart' => $window ? SalesChart::hours($data['hourly'], $window) : null,
            ]);
        }

        return response()->streamDownload(function () use ($data, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write = function (...$cells) use ($out) {
                foreach ($cells as &$cell) {
                    if (is_string($cell) && preg_match('/^(?:[\t\r\n]|[\pZ\s\x{FEFF}]*[=+\-@])/u', $cell)) {
                        $cell = "'".$cell;
                    }
                }
                fputcsv($out, $cells, ',', '"', '', "\r\n");
            };
            $write('Từ ngày', $from->toDateString(), 'Đến ngày', $to->toDateString());
            $write('Doanh thu', $data['revenue'], 'Đơn hoàn thành', $data['count'], 'Trung bình', $data['average']);
            $write('Ngày', 'Doanh thu');
            foreach ($data['daily'] as $day => $sum) {
                $write($day, $sum);
            }
            $write('Giờ', 'Doanh thu');
            foreach ($data['hourly'] as $hour => $sum) {
                $write($hour.':00', $sum);
            }
            $write('Món', 'Số phần');
            foreach ($data['top'] as $item) {
                $write($item->product_name, $item->qty);
            }
            $write('Đơn đặt trong kỳ', 'Số đơn', 'Tỷ lệ');
            foreach ($data['ratios'] as $label => $qty) {
                $write($label, $qty, $data['placed'] ? round(100 * $qty / $data['placed'], 2).'%' : '—');
            }
            fclose($out);
        }, 'bao-cao-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
