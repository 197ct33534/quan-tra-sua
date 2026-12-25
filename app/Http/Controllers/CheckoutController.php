<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\CartService;
use App\Services\PricingService;
use App\Services\ShopSettings;
use App\Services\TelegramNotifier;
use App\Services\ZaloNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        protected CartService $cart,
        protected PricingService $pricing,
        protected ShopSettings $settings,
    ) {}

    public function index(): View|RedirectResponse
    {
        if (! $this->settings->isOpen()) {
            return redirect()->route('cart.index')->with('error', $this->settings->closedMessage());
        }
        if ($this->cart->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Giỏ hàng trống.');
        }

        ['changes' => $changes, 'error' => $error] = $this->cart->refresh();
        if ($error) {
            return redirect()->route('cart.index')->with('error', CartService::withChanges($error, $changes));
        }
        if ($changes) {
            session()->now('error', CartService::withChanges(session('error', ''), $changes));
        }

        $fulfillment = old('fulfillment', 'delivery');
        $quote = $this->pricing->quote($this->cart->subtotal(), $fulfillment);

        $items = $this->cart->items();

        return view('checkout.index', [
            'items' => $items,
            'quote' => $quote,
            'totals' => $this->pricing->totals($quote),
            'seen' => $this->pricing->digests($items, $quote),
            'fulfillment' => $fulfillment,
            'user' => Auth::user(),
        ]);
    }

    public function store(CheckoutRequest $request): RedirectResponse
    {
        if (! $this->settings->isOpen()) {
            return redirect()->route('cart.index')->with('error', $this->settings->closedMessage());
        }
        if ($this->cart->isEmpty()) {
            // Bấm đặt hai lần: lần sau đến khi giỏ đã thành đơn, đưa khách về đơn vừa đặt.
            return session()->has('recent_order')
                ? redirect()->route('checkout.success')
                : redirect()->route('cart.index')->with('error', 'Giỏ hàng trống.');
        }

        // Đọc giá trước transaction: đọc bên trong thì MySQL đếm lượt dùng mã theo bản chụp cũ, trước khi giữ được khóa.
        ['changes' => $changes, 'error' => $error] = $this->cart->refresh();
        if ($error) {
            return redirect()->route('cart.index')->with('error', CartService::withChanges($error, $changes));
        }

        $data = $request->validated();
        $subtotal = $this->cart->subtotal();
        $items = $this->cart->items();
        $address = $data['fulfillment'] === 'delivery' ? trim($data['address']) : null;

        $order = DB::transaction(function () use ($request, $data, $subtotal, $items, $address, $changes) {
            $quote = $this->pricing->quote($subtotal, $data['fulfillment'], true);
            if ($quote['notice']) {
                return back()->withInput($request->except('seen'))->with('error', CartService::withChanges($quote['notice'], $changes));
            }
            if (max($quote['subtotal'], $quote['total']) > 9999999999) {
                return redirect()->route('cart.index')->with('error', CartService::withChanges('Đơn vượt giới hạn thanh toán. Vui lòng chia thành nhiều đơn.', $changes));
            }

            // Chỉ tạo đơn khi khách đã thấy đúng các món, giá và tổng này.
            $seen = $request->input('seen.'.$data['fulfillment']);
            $current = $this->pricing->digests($items, $quote)[$data['fulfillment']];
            if (! is_string($seen) || ! hash_equals($current, $seen)) {
                $reason = $changes
                    ? CartService::withChanges('', $changes)
                    : 'Giỏ hàng, mã giảm giá hoặc phí giao vừa thay đổi.';
                $vnd = fn (int $amount) => number_format($amount, 0, ',', '.').'đ';
                $parts = implode(', ', array_filter([
                    $quote['shipping_fee'] > 0 ? 'phí giao '.$vnd($quote['shipping_fee']) : null,
                    $quote['discount'] > 0 ? 'đã giảm '.$vnd($quote['discount']) : null,
                ]));

                return redirect()->route('checkout.index')->withInput($request->except('seen'))
                    ->with('error', $reason.' Tổng mới là '.$vnd($quote['total']).'.'.($parts ? " Trong đó $parts." : '').' Bạn xem lại rồi bấm Đặt hàng lần nữa.');
            }

            $order = Order::create([
                'order_code' => $this->generateOrderCode(),
                'user_id' => Auth::id(),
                'customer_name' => trim($data['customer_name']),
                'phone' => trim($data['phone']),
                'address' => $address,
                'fulfillment' => $data['fulfillment'],
                'note' => $data['note'] ?? null,
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'coupon_code' => $quote['coupon']?->code,
                'shipping_fee' => $quote['shipping_fee'],
                'total' => $quote['total'],
                'payment_method' => $data['payment_method'],
                'status' => 'pending',
            ]);

            $order->logs()->create(['to_status' => 'pending', 'user_id' => Auth::id()]);

            // fillAndInsert giữ cách mã hóa topping và dấu thời gian của model.
            foreach (array_chunk($items, 50) as $batch) {
                OrderItem::query()->fillAndInsert(array_map(fn ($item) => [
                    'order_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['name'],
                    'unit_price' => $item['unit_price'],
                    'quantity' => $item['quantity'],
                    'size' => $item['size'],
                    'sugar' => $item['sugar'] ?? null,
                    'ice' => $item['ice'] ?? null,
                    'spice' => $item['spice'] ?? null,
                    'note' => $item['note'] ?? null,
                    'toppings' => $item['toppings'],
                    'options_fee' => $item['options_fee'],
                    'line_total' => $item['line_total'],
                ], $batch));
            }

            return $order;
        }, 3);
        if ($order instanceof RedirectResponse) {
            return $order;
        }

        $this->cart->clear();
        $this->pricing->forgetCoupon();
        // Gửi sau khi đã trả trang cho khách, Telegram hay Zalo chậm thì khách không phải chờ.
        defer(fn () => app(TelegramNotifier::class)->notifyNewOrder($order));
        defer(fn () => app(ZaloNotifier::class)->notifyNewOrder($order));
        session(['recent_order' => [
            'code' => $order->order_code,
            'phone' => $order->phone,
        ]]);

        $redirect = Auth::check()
            ? route('orders.show', $order->order_code)
            : route('checkout.success');

        return redirect($redirect)->with('success', 'Đặt hàng thành công! Mã đơn: '.$order->order_code);
    }

    public function success(): View|JsonResponse
    {
        $recent = session('recent_order');
        abort_unless(is_array($recent), 404);

        $order = Order::where('order_code', $recent['code'] ?? '')
            ->where('phone', $recent['phone'] ?? '')
            ->firstOrFail();

        if (request()->expectsJson()) {
            return $this->orderStatus($order);
        }

        return view('orders.show', [
            'order' => $order->load('items.product.category', 'logs'),
            'placed' => true,
        ]);
    }

    protected function generateOrderCode(): string
    {
        do {
            $code = 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
        } while (Order::where('order_code', $code)->exists());

        return $code;
    }
}
