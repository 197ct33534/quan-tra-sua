<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderFilterRequest;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\TrackOrderRequest;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Services\OrderStatusService;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(OrderFilterRequest $request): View
    {
        $list = $request->query('view') === 'list' || $request->anyFilled(['status', 'q', 'date']);
        $statuses = Order::STATUSES;
        $statuses['delivering'] = 'Đang giao / Sẵn sàng lấy';
        $columns = array_slice($statuses, 0, 4, true);
        $latestId = (int) Order::max('id');
        $version = $this->version($latestId);
        $query = Order::with('items');
        if ($list) {
            $orders = $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->date))
                ->when($request->filled('q'), function ($query) use ($request) {
                    $term = Like::contains(trim($request->q));
                    $phone = TrackOrderRequest::normalizePhone($request->q);
                    $query->where(function ($q) use ($term, $phone) {
                        $q->whereRaw(Like::sql('order_code'), [$term])->orWhereRaw(Like::sql('customer_name'), [$term]);
                        if ($phone !== '' && ctype_digit($phone)) {
                            $q->orWhereRaw("replace(replace(replace(phone,' ',''),'.',''),'-','') like ?", ['%'.$phone.'%']);
                        }
                    });
                })->latest()->orderByDesc('id')->paginate(15)->appends($request->except('partial'));
        } else {
            $orders = $query->whereIn('status', array_keys($columns))->oldest()->orderBy('id')->get()->groupBy('status');
        }
        $deskCounts = Order::selectRaw('status, count(*) as qty')->groupBy('status')->pluck('qty', 'status')->all() + array_fill_keys(array_keys($columns), 0);
        $deskCounts['completed_today'] = Order::where('status', 'completed')->whereDate('completed_at', today())->count();

        $refunds = $list ? collect() : Order::where('status', 'cancelled')->whereNotNull('paid_at')->oldest()->get();

        return view($request->boolean('partial') ? 'admin.orders._board' : 'admin.orders.index',
            compact('list', 'orders', 'columns', 'statuses', 'version', 'latestId', 'deskCounts', 'refunds'));
    }

    private function version(int $latestId): string
    {
        return implode(':', [OrderStatusLog::max('id'), $latestId, Order::whereNotNull('paid_at')->count(), today()->toDateString()]);
    }

    public function checkNew(Request $request): JsonResponse
    {
        $latestId = (int) Order::max('id');

        return response()->json([
            'pending_count' => Order::where('status', 'pending')->count(),
            'latest_id' => $latestId,
            'new_count' => Order::where('id', '>', $request->integer('after_id'))->count(),
            'version' => $this->version($latestId),
        ]);
    }

    public function labels(Order $order): View
    {
        $order->load('items');

        return view('admin.orders.labels', compact('order'));
    }

    public function payment(PaymentRequest $request, Order $order): RedirectResponse
    {
        if ($order->payment_method !== 'vietqr') {
            return back()->with('error', 'Đơn tiền mặt được ghi nhận khi hoàn thành.');
        }
        if ($order->status === 'cancelled' && $request->boolean('paid')) {
            return back()->with('error', 'Đơn đã hủy, không ghi nhận thêm tiền.');
        }
        $order->update(['paid_at' => $request->boolean('paid') ? ($order->paid_at ?? now()) : null]);

        return back()->with('success', 'Đã cập nhật thanh toán.');
    }

    public function show(Order $order): View
    {
        $order->load('items', 'user', 'logs.user');

        return view('admin.orders.show', [
            'order' => $order,
            'statuses' => Order::STATUSES,
        ]);
    }

    public function update(OrderStatusRequest $request, Order $order, OrderStatusService $service): RedirectResponse
    {
        if (! $service->transition($order, $request->status, $request->expected_status, $request->cancel_reason)) {
            return back()->with('error', 'Đơn đã thay đổi hoặc bước xử lý không hợp lệ. Vui lòng kiểm tra lại.');
        }

        return back()->with('success', 'Đã cập nhật trạng thái đơn hàng.');
    }

    public function print(Order $order): View
    {
        $order->load('items');

        return view('admin.orders.print', compact('order'));
    }
}
