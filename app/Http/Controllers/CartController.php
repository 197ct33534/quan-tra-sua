<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplyCouponRequest;
use App\Http\Requests\CartItemRequest;
use App\Http\Requests\CartRowRequest;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\CartService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class CartController extends Controller
{
    public function __construct(
        protected CartService $cart,
        protected PricingService $pricing,
    ) {}

    public function index(): View
    {
        $items = $this->cart->items();
        if (empty($items)) {
            return view('cart.index', ['items' => [], 'subtotal' => 0]);
        }

        $quote = $this->pricing->quote($this->cart->subtotal());
        $couponCode = session(PricingService::SESSION_KEY);
        $now = now();
        $coupons = $couponCode ? collect() : Coupon::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->withCount('uses')->orderBy('min_order_value')->get()->filter->isCurrentlyValid();

        return view('cart.index', [
            'items' => $items,
            'subtotal' => $quote['subtotal'],
            'discount' => $quote['discount'],
            'couponCode' => $couponCode,
            'coupons' => $coupons,
            'products' => Product::available()->with('category:id,name,tone')->whereIn('id', array_unique(array_column($items, 'product_id')))
                ->get(['id', 'category_id', 'slug'])->keyBy('id'),
            'couponNotice' => $quote['notice'],
        ]);
    }

    public function applyCoupon(ApplyCouponRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $code = strtoupper(trim($data['code']));
        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon || ! $coupon->isCurrentlyValid()) {
            return back()->with('error', 'Mã giảm giá không tồn tại hoặc đã hết hạn.');
        }

        if ($this->cart->subtotal() < $coupon->min_order_value) {
            return back()->with('error', 'Đơn chưa đạt giá trị tối thiểu của mã giảm giá.');
        }

        $this->pricing->rememberCoupon($coupon->code);

        return back()->with('success', 'Đã áp dụng mã '.$coupon->code.'.');
    }

    public function removeCoupon(): RedirectResponse
    {
        $this->pricing->forgetCoupon();

        return back()->with('success', 'Đã gỡ mã giảm giá.');
    }

    public function add(CartItemRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $product = Product::available()->findOrFail($data['product_id']);

        try {
            $this->cart->add(
                $product,
                (int) $data['quantity'],
                $data['size'] ?? null,
                $data['toppings'] ?? [],
                [
                    'sugar' => $data['sugar'] ?? null,
                    'ice' => $data['ice'] ?? null,
                    'spice' => $data['spice'] ?? null,
                ], $data['row_id'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['count' => $this->cart->count(), 'subtotal' => $this->cart->subtotal(), 'message' => 'Đã thêm '.$product->name.' vào giỏ.']);
        }
        if (isset($data['row_id'])) {
            return redirect()->route('cart.index')->with('success', 'Đã sửa món trong giỏ.');
        }

        return redirect()->route('cart.index')->with('success', 'Đã thêm "'.$product->name.'" vào giỏ hàng.');
    }

    public function update(CartRowRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->cart->update($data['row_id'], (int) $data['quantity']);

        return redirect()->route('cart.index')->with('success', 'Đã cập nhật giỏ hàng.');
    }

    public function updateNote(CartRowRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $this->cart->updateNote($data['row_id'], $data['note'] ?? null);
        $message = 'Đã lưu ghi chú cho món.';

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route('cart.index')->with('success', $message);
    }

    public function remove(CartRowRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->cart->remove($data['row_id']);

        return redirect()->route('cart.index')->with('success', 'Đã xóa sản phẩm khỏi giỏ.');
    }
}
