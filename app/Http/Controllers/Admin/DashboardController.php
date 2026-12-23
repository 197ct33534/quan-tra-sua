<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\SalesReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(SalesReport $report): View|RedirectResponse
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
        $recentOrders = Order::whereNotIn('status', ['completed', 'cancelled'])->oldest()->limit(8)->get();
        $openCount = Order::whereNotIn('status', ['completed', 'cancelled'])->count();

        return view('admin.dashboard', compact('today', 'yesterday', 'placedToday', 'placedYesterday', 'recentOrders', 'openCount') + $report->breakdown(today()->subDays(6), $now));
    }
}
