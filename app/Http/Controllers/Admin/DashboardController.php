<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\SalesReport;
use App\Services\ShopSettings;
use App\Support\SalesChart;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(SalesReport $report, ShopSettings $settings): View|RedirectResponse
    {
        // Nhân viên không xem doanh thu: vào thẳng bàn đơn.
        if (! auth()->user()->isAdmin()) {
            return redirect()->route('admin.orders.index');
        }

        $now = now();
        $today = $report->totals(today(), $now);
        $yesterday = $report->totals(today()->subDay(), $now->copy()->subDay());
        $placedToday = Order::whereBetween('created_at', [today(), $now])->count();
        $placedYesterday = Order::whereBetween('created_at', [today()->subDay(), $now->copy()->subDay()])->count();
        $open = Order::whereIn('status', Order::OPEN_STATUSES);
        $recentOrders = (clone $open)->oldest()->limit(8)
            ->get(['id', 'order_code', 'customer_name', 'status', 'fulfillment', 'created_at', 'total']);
        $openCount = $recentOrders->count() < 8 ? $recentOrders->count() : $open->count();
        $menuEmpty = Product::doesntExist();

        $week = $report->breakdown(today()->subDays(6), $now);
        $chart = SalesChart::days($week['daily'], today()->toDateString());
        $shop = $settings->all();
        $pace = SalesChart::pace($week['slots'], $now, $shop['opens_at'], $shop['closes_at']);

        return view('admin.dashboard', compact('today', 'yesterday', 'placedToday', 'placedYesterday', 'recentOrders', 'openCount', 'chart', 'pace', 'menuEmpty') + $week);
    }
}
