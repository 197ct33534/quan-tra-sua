<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Topping;
use App\Services\CartService;
use App\Services\OrderStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function index(): View
    {
        $orders = Auth::user()->orders()->with('items:id,order_id,quantity,product_name')->paginate(10);

        return view('orders.index', compact('orders'));
    }

    public function show(string $code): View|JsonResponse
    {
        $order = Order::where('order_code', $code)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if (request()->expectsJson()) {
            return $this->orderStatus($order);
        }
        $order->load('items.product.category', 'logs');

        return view('orders.show', compact('order'));
    }

    public function reorder(string $code, CartService $cart): RedirectResponse
    {
        $order = Auth::user()->orders()->where('order_code', $code)->with('items')->firstOrFail();
        $products = Product::available()->with('sizes')->whereIn('id', $order->items->pluck('product_id'))->get()->keyBy('id');
        $ids = $order->items->pluck('toppings')->flatten(1)->pluck('id')->filter()->unique();
        $toppings = $ids->isEmpty() ? collect() : Topping::active()->whereIn('id', $ids)->get();
        $skipped = [];
        $changes = [];
        $added = 0;
        foreach ($order->items as $item) {
            $product = $products->get($item->product_id);
            $ids = array_column($item->toppings ?? [], 'id');
            if (! $product || $product->has_options !== ($item->size !== null) || count($ids) !== count($item->toppings ?? [])) {
                $skipped[] = $item->product_name;

                continue;
            }
            try {
                $changes[] = $cart->add($product, $item->quantity, $item->size, $ids, $item->only('sugar', 'ice', 'spice'), null, $toppings);
                $added += $item->quantity;
            } catch (InvalidArgumentException $e) {
                $skipped[] = $item->product_name.' ('.$e->getMessage().')';
            }
        }
        $response = redirect()->route('cart.index');
        if ($added) {
            $response->with('success', CartService::withChanges("Đã thêm $added phần theo giá hiện tại.", array_filter($changes)));
        }

        return $skipped ? $response->with('error', 'Không thể thêm '.implode(', ', $skipped)) : $response;
    }

    public function cancel(string $code): RedirectResponse
    {
        $order = Order::where('order_code', $code)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if (! app(OrderStatusService::class)->transition($order, 'cancelled', request()->string('expected_status', $order->status)->toString(), 'Khách hủy đơn')) {
            return back()->with('error', 'Chỉ hủy được đơn khi đang chờ xác nhận hoặc đã xác nhận.');
        }

        return back()->with('success', 'Đã hủy đơn hàng.');
    }
}
