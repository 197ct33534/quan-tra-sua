<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CouponRequest;
use App\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', ['coupons' => Coupon::withCount('uses')->latest('id')->paginate(20)]);
    }

    public function create(): View
    {
        return $this->edit(new Coupon(['is_active' => true, 'min_order_value' => 0]));
    }

    public function edit(Coupon $coupon): View
    {
        return view('admin.coupons.form', compact('coupon'));
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        return $this->update($request, new Coupon);
    }

    public function update(CouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $coupon->fill($request->validated());
        $coupon->is_active = $request->boolean('is_active');
        $coupon->save();

        return redirect()->route('admin.coupons.index')->with('success', 'Đã lưu mã giảm giá.');
    }

    public function toggle(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with('success', 'Đã đổi trạng thái mã.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', 'Đã xóa mã giảm giá.');
    }
}
