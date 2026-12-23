<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrackOrderRequest;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TrackOrderController extends Controller
{
    public function create(): View
    {
        return view('orders.track');
    }

    public function store(TrackOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $order = $this->findOrder($data['order_code'], $data['phone']);

        if (! $order) {
            return back()->withInput()->with('error', 'Không tìm thấy đơn hàng khớp mã và số điện thoại.');
        }

        session(['tracked_order' => [
            'code' => $order->order_code,
            'phone' => $order->phone,
        ]]);

        return redirect()->route('track.result');
    }

    public function result(): View|JsonResponse|RedirectResponse
    {
        $order = $this->orderFromSession();
        if (! $order) {
            abort_if(request()->expectsJson(), 404);

            return redirect()->route('track.form')->with('error', 'Vui lòng nhập mã đơn và số điện thoại.');
        }

        if (request()->expectsJson()) {
            return $this->orderStatus($order);
        }

        return view('orders.show', [
            'order' => $order->load('items.product.category', 'logs'),
            'tracking' => true,
        ]);
    }

    public function cancel(TrackOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $order = $this->findOrder($data['order_code'], $data['phone']);

        if (! $order) {
            return redirect()->route('track.form')->with('error', 'Không tìm thấy đơn hàng khớp mã và số điện thoại.');
        }

        session(['tracked_order' => ['code' => $order->order_code, 'phone' => $order->phone]]);
        if (! app(OrderStatusService::class)->transition($order, 'cancelled', $request->expected_status, 'Khách hủy đơn')) {
            return redirect()->route('track.result')->with('error', 'Đơn đã thay đổi. Chỉ hủy được khi đang chờ xác nhận hoặc đã xác nhận.');
        }

        return redirect()->route('track.result')->with('success', 'Đã hủy đơn hàng.');
    }

    protected function findOrder(string $code, string $phone): ?Order
    {
        $order = Order::where('order_code', strtoupper($code))->first();

        return $order && TrackOrderRequest::normalizePhone($order->phone) === TrackOrderRequest::normalizePhone($phone) ? $order : null;
    }

    protected function orderFromSession(): ?Order
    {
        $tracked = session('tracked_order');
        if (! is_array($tracked)) {
            return null;
        }

        return $this->findOrder((string) ($tracked['code'] ?? ''), (string) ($tracked['phone'] ?? ''));
    }
}
