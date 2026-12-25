<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CartService;
use App\Services\OptionSelection;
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

    public function reorder(string $code, CartService $cart, OptionSelection $selection): RedirectResponse
    {
        $order = Auth::user()->orders()->where('order_code', $code)->with('items')->firstOrFail();
        $products = Product::available()->with('optionGroups.options')->whereIn('id', $order->items->pluck('product_id'))->get()->keyBy('id');
        $skipped = [];
        $changes = [];
        $review = [];
        $added = 0;
        foreach ($order->items as $item) {
            $product = $products->get($item->product_id);
            $ids = array_map(fn ($option) => $option['id'] ?? null, $item->options ?? []);
            // Id null: lựa chọn này không còn trong thực đơn từ trước khi quán nâng cấp.
            if (! $product || in_array(null, $ids, true)) {
                $skipped[] = $item->product_name;

                continue;
            }
            // Đơn đặt trước khi có nhóm này thì lấy mặc định, và nhắc khách xem lại.
            ['ids' => $ids, 'filled' => $filled] = $selection->fillDefaults($product, $ids);
            try {
                array_push($changes, ...$cart->add($product, $item->quantity, $ids));
                $added += $item->quantity;
                array_push($changes, ...$this->renamed($item, $product));
                if ($filled) {
                    $review[] = $product->name;
                }
            } catch (InvalidArgumentException $e) {
                $skipped[] = $item->product_name.' ('.$e->getMessage().')';
            }
        }
        $response = redirect()->route('cart.index');
        if ($added) {
            $message = CartService::withChanges("Đã thêm $added phần theo giá hiện tại.", $changes);
            $response->with('success', $message.($review ? ' Bạn xem lại '.implode(', ', array_unique($review)).' trong giỏ, quán có thêm lựa chọn mới.' : ''));
        }

        return $skipped ? $response->with('error', 'Không thể thêm '.implode(', ', $skipped)) : $response;
    }

    /**
     * Món và lựa chọn đã đổi tên kể từ đơn cũ, để khách biết mình nhận gì.
     *
     * @return list<array{name: string, old: string, new: string}>
     */
    private function renamed(OrderItem $item, Product $product): array
    {
        $names = $product->optionGroups->flatMap->options->pluck('name', 'id');

        return collect($item->options ?? [])->map(fn ($option) => [$option['name'], $names[$option['id']]])
            ->prepend([$item->product_name, $product->name])
            ->filter(fn ($pair) => $pair[0] !== $pair[1])
            ->map(fn ($pair) => ['name' => $product->name, 'old' => $pair[0], 'new' => $pair[1]])->values()->all();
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
