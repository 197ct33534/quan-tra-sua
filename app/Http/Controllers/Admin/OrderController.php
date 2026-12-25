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
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(OrderFilterRequest $request): View
    {
        $list = $request->query('view') === 'list' || $request->anyFilled(['status', 'q', 'date']);
        $statuses = Order::STATUSES;
        $statuses['delivering'] = 'Đang giao / Sẵn sàng lấy';
        $columns = array_intersect_key($statuses, array_flip(Order::OPEN_STATUSES));
        $partial = $request->boolean('partial');
        if ($partial) {
            $this->keepFlash();
        }
        $snapshot = $partial ? [] : $this->snapshot();
        $deskCounts = [];
        $refunds = collect();
        if ($list) {
            $orders = Order::with('items:id,order_id,product_name,quantity,options')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('date'), function ($q) use ($request) {
                    $start = $request->date('date', '!Y-m-d');
                    $q->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addDay());
                })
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
            $orders = Order::with('items')->whereIn('status', Order::OPEN_STATUSES)->oldest()->orderBy('id')->get()->groupBy('status');
            $deskCounts = $orders->map->count()->all() + array_fill_keys(Order::OPEN_STATUSES, 0);
            $start = today();
            $deskCounts['completed_today'] = Order::where('status', 'completed')
                ->where('completed_at', '>=', $start)->where('completed_at', '<', $start->copy()->addDay())->count();
            $refunds = Order::where('status', 'cancelled')->whereNotNull('paid_at')->oldest()->get(['id', 'order_code', 'total']);
        }

        return view($partial ? 'admin.orders._board' : 'admin.orders.index',
            compact('list', 'orders', 'columns', 'statuses', 'deskCounts', 'refunds') + $snapshot);
    }

    /** Đọc cùng một thời điểm, mỗi truy vấn con dùng chỉ mục riêng. */
    private function snapshot(?int $afterId = null): array
    {
        $query = DB::query()
            ->selectSub(Order::selectRaw('MAX(id)'), 'latest_id')
            ->selectSub(OrderStatusLog::selectRaw('MAX(id)'), 'log_id')
            ->selectSub(Order::whereNull('paid_at')->selectRaw('COUNT(*)'), 'unpaid');

        if ($afterId !== null) {
            $query->selectSub(Order::where('status', 'pending')->selectRaw('COUNT(*)'), 'pending_count')
                ->selectSub(Order::where('id', '>', $afterId)->selectRaw('COUNT(*)'), 'new_count');
        }

        $row = $query->first();
        $latestId = (int) $row->latest_id;
        $version = implode(':', [$row->log_id, $latestId, $row->unpaid, today()->toDateString()]);

        if ($afterId === null) {
            return compact('latestId', 'version');
        }

        return [
            'pending_count' => (int) $row->pending_count,
            'latest_id' => $latestId,
            'new_count' => (int) $row->new_count,
            'version' => $version,
        ];
    }

    public function checkNew(Request $request): JsonResponse
    {
        $this->keepFlash();

        return response()->json($this->snapshot($request->integer('after_id')));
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
