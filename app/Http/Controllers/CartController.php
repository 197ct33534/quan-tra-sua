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
        if ($this->cart->isEmpty()) {
            return view('cart.index', ['items' => [], 'subtotal' => 0]);
        }

        ['changes' => $changes, 'errors' => $rowErrors, 'products' => $products] = $this->cart->refresh();
        if ($changes) {
            session()->now('error', CartService::withChanges(session('error', ''), $changes));
        }
        $quote = $this->pricing->quote($this->cart->subtotal());
        $couponCode = session(PricingService::SESSION_KEY);
        $now = now();
        $coupons = $couponCode ? collect() : Coupon::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->withCount('uses')->orderBy('min_order_value')->get()->filter->isCurrentlyValid();

        return view('cart.index', [
            'items' => $this->cart->items(),
            'subtotal' => $quote['subtotal'],
            'discount' => $quote['discount'],
            'couponCode' => $couponCode,
            'coupons' => $coupons,
            'rowErrors' => $rowErrors,
            'products' => $products->load('category:id,name,tone'),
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
        $product = Product::available()->with('optionGroups.options')->findOrFail($data['product_id']);
        $optionIds = $data['options'] ?? [];

        if (isset($data['defaults'])) {
            // Thêm nhanh: chỉ lấy mặc định khi nó đúng là thứ khách đang thấy trên thực đơn.
            if (! hash_equals((string) $product->quickAddDigest(), $data['defaults'])) {
                $message = 'Giá hoặc lựa chọn của món này vừa đổi, bạn xem lại giúp quán nhé.';
                $url = route('products.show', $product->slug);

                return $request->expectsJson() ? response()->json(compact('message', 'url'), 422) : redirect($url)->with('error', $message);
            }
            $optionIds = array_column($product->defaultSelection(), 'id');
        }

        try {
            $changes = $this->cart->add($product, (int) $data['quantity'], $optionIds, $data['row_id'] ?? null);
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['count' => $this->cart->count(), 'subtotal' => $this->cart->subtotal(), 'message' => CartService::withChanges('Đã thêm '.$product->name.' vào giỏ.', $changes)]);
        }
        $message = isset($data['row_id']) ? 'Đã sửa món trong giỏ.' : 'Đã thêm "'.$product->name.'" vào giỏ hàng.';

        $response = redirect()->route('cart.index')->with('success', CartService::withChanges($message, $changes));

        // Trang món mở từ trước có thể còn tên và giá cũ. Vẫn thêm món, nhưng nói để khách xem lại.
        return isset($data['menu']) && ! hash_equals($product->pageDigest(), $data['menu'])
            ? $response->with('error', 'Thực đơn vừa thay đổi lúc bạn đang chọn. Bạn xem lại món trong giỏ trước khi đặt nhé.')
            : $response;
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
