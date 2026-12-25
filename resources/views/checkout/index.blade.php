@extends('layouts.app')

@section('title', 'Đặt hàng')

@section('content')
@php($shop = $settings->all())
@php($qrReady = $shop['account_no'] && $shop['bank_id'] && $shop['account_name'])
<div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
    <h1 class="text-4xl lg:text-6xl">Đặt hàng</h1>
    @guest<p class="mt-3 text-lg">Không cần tài khoản. Quán gọi vào số bạn để lại khi cần xác nhận.</p>@endguest

    <form action="{{ route('checkout.store') }}" method="POST" id="checkout-form" class="mt-8 grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_26rem]">
        @csrf
        @foreach($seen as $way => $digest)
            <input type="hidden" name="seen[{{ $way }}]" value="{{ $digest }}" autocomplete="off">
        @endforeach
        <div class="space-y-9">
            <fieldset>
                <legend class="mb-3 font-display text-2xl font-extrabold">Bạn nhận món thế nào?</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="opt"><input type="radio" name="fulfillment" value="delivery" @checked($fulfillment === 'delivery')>
                        <span class="justify-start p-4 text-left"><x-icon name="truck" class="size-7 shrink-0" /><span><b class="block">Giao tận nơi</b><small class="text-sm">Phí @vnd($shop['shipping_fee']), miễn phí từ @vnd($shop['free_shipping_from'])</small></span></span></label>
                    <label class="opt"><input type="radio" name="fulfillment" value="takeaway" @checked($fulfillment === 'takeaway')>
                        <span class="justify-start p-4 text-left"><x-icon name="store" class="size-7 shrink-0" /><span><b class="block">Nhận tại quán</b><small class="text-sm">{{ $shop['address'] ?: 'Không mất phí giao' }}</small></span></span></label>
                </div>
            </fieldset>

            <div class="space-y-4">
                <h2 class="text-2xl">Thông tin người nhận</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="customer_name" label="Tên người nhận" :value="$user?->name" autocomplete="name" required />
                    <x-input name="phone" label="Số điện thoại" type="tel" :value="$user?->phone" autocomplete="tel" inputmode="tel" data-check-phone required />
                </div>
                <div id="address-field"><x-input name="address" label="Địa chỉ giao" :value="$user?->address" autocomplete="street-address" /></div>
                <div>
                    <label class="label" for="note">Ghi chú cho quán <span class="font-normal text-ink-soft">(không bắt buộc)</span></label>
                    <textarea name="note" id="note" rows="2" maxlength="500" class="field" placeholder="Ví dụ: gọi trước khi giao">{{ old('note') }}</textarea>
                </div>
            </div>

            <fieldset>
                <legend class="mb-3 font-display text-2xl font-extrabold">Thanh toán</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="opt"><input type="radio" name="payment_method" value="cod" @checked(! $qrReady || old('payment_method', 'cod') === 'cod')>
                        <span class="justify-start p-4 text-left"><x-icon name="cash" class="size-7 shrink-0" /><span><b class="block">Tiền mặt</b><small class="text-sm">Trả khi nhận món</small></span></span></label>
                    <label class="opt"><input type="radio" name="payment_method" value="vietqr" @checked($qrReady && old('payment_method') === 'vietqr') @disabled(! $qrReady)>
                        <span class="justify-start p-4 text-left"><x-icon name="qr" class="size-7 shrink-0" /><span><b class="block">Chuyển khoản VietQR</b><small class="text-sm">{{ $qrReady ? 'Quét mã sau khi đặt' : 'Quán chưa mở chuyển khoản' }}</small></span></span></label>
                </div>
            </fieldset>
        </div>

        <aside id="order-summary" class="rounded-xl border-(length:--stroke) border-edge bg-paper p-5 lg:sticky lg:top-22"
               data-subtotal="{{ $quote['subtotal'] }}" data-discount="{{ $quote['discount'] }}" data-free-from="{{ $shop['free_shipping_from'] }}" data-ship-fee="{{ $shop['shipping_fee'] }}">
            <h2 class="text-2xl">Đơn của bạn</h2>
            @if($quote['notice'])<p class="field-error">{{ $quote['notice'] }}</p>@endif
            <ul class="mt-3 divide-y divide-line">
                @foreach($items as $item)
                    <li class="flex justify-between gap-4 py-3">
                        <div><p class="font-semibold">{{ $item['quantity'] }} × {{ $item['name'] }}</p>@if(filled($line = \App\Models\OrderItem::customerLine($item)))<p class="text-sm text-ink-soft">{{ $line }}</p>@endif @if($item['note'] ?? null)<p class="text-sm font-medium">Ghi chú: {{ $item['note'] }}</p>@endif</div>
                        <span class="money">@vnd($item['line_total'])</span>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-2 border-t-(length:--stroke) border-dashed border-edge pt-4">
                <div class="flex justify-between"><dt>Tiền món</dt><dd class="money">@vnd($quote['subtotal'])</dd></div>
                @if($quote['discount'] > 0)<div class="flex justify-between"><dt>Mã {{ $quote['coupon']->code }}</dt><dd class="money">-@vnd($quote['discount'])</dd></div>@endif
                <div class="flex justify-between"><dt>Phí giao</dt><dd class="money" id="sum-shipping">@vnd($quote['shipping_fee'])</dd></div>
                <div class="flex flex-wrap justify-between gap-x-2 text-lg font-bold min-[375px]:text-xl sm:text-2xl"><dt>Tổng cộng</dt><dd class="money ml-auto" id="sum-total">@vnd($quote['total'])</dd></div>
            </dl>
            {{-- Script tự cập nhật tổng nên ẩn dòng này. Script không chạy thì khách vẫn thấy tổng của cả hai cách nhận. --}}
            <p id="both-totals" class="hint">Giao tận nơi: @vnd($totals['delivery']). Nhận tại quán: @vnd($totals['takeaway']).</p>
            <button class="btn btn-go mt-5 w-full py-3 text-lg">Đặt hàng</button>
        </aside>
    </form>
</div>
@endsection
