@extends('layouts.app')

@section('title', 'Giỏ hàng')

@section('content')
@php($shop = $settings->all())
@php($gap = max(0, $shop['free_shipping_from'] - $subtotal))
<div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
    <h1 class="text-4xl lg:text-6xl">Giỏ hàng</h1>

    @if(empty($items))
        <div class="mt-8 rounded-xl bg-taro px-6 py-16 text-center">
            <p class="text-xl font-semibold">Giỏ của bạn chưa có món nào.</p>
            <a href="{{ route('menu') }}" class="btn btn-go mt-5">Chọn món</a>
        </div>
    @else
        <div class="mt-8 grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <ul class="space-y-5">
                @foreach($items as $rowId => $item)
                    @php($product = $products->get($item['product_id']))
                    @php($tone = $product?->category->tone ?? 'taro')
                    <li>
                        <x-tem :name="$item['name']" heading="h2" :line="\App\Models\OrderItem::variantLine($item)" :tone="$tone" :top="$product?->category->name ?? 'Món đã ngừng bán'" :corner="'× '.$item['quantity']">
                            @if(! $product)<p class="field-error">Món này quán vừa ngừng bán, bạn xóa khỏi giỏ để đặt tiếp nhé.</p>@endif
                            <form action="{{ route('cart.note') }}" method="POST" class="mt-3 flex gap-2" data-note>
                                @csrf
                                <input type="hidden" name="row_id" value="{{ $rowId }}">
                                <label class="sr-only" for="note-{{ $rowId }}">Ghi chú cho {{ $item['name'] }}</label>
                                <input type="text" name="note" id="note-{{ $rowId }}" value="{{ $item['note'] ?? '' }}" maxlength="200" autocomplete="off" placeholder="Ghi chú cho món" class="field">
                                <button class="btn btn-line shrink-0">Lưu</button>
                            </form>
                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 max-sm:grid max-sm:grid-cols-[1fr_auto]">
                                <form action="{{ route('cart.update') }}" method="POST" class="flex items-center gap-1">
                                    @csrf
                                    <input type="hidden" name="row_id" value="{{ $rowId }}">
                                    <button name="quantity" value="{{ $item['quantity'] - 1 }}" class="btn btn-line w-11 px-0" aria-label="Bớt một {{ $item['name'] }}" @disabled($item['quantity'] <= 1)><x-icon name="minus" /></button>
                                    <span class="money w-9 text-center text-lg font-bold">{{ $item['quantity'] }}</span>
                                    <button name="quantity" value="{{ $item['quantity'] + 1 }}" class="btn btn-line w-11 px-0" aria-label="Thêm một {{ $item['name'] }}" @disabled($item['quantity'] >= 50)><x-icon name="plus" /></button>
                                </form>
                                @if($product)
                                    <a href="{{ route('products.show', [$product->slug, 'edit' => $rowId]) }}" class="link inline-flex min-h-11 items-center justify-self-end">Sửa món</a>
                                @endif
                                <form action="{{ route('cart.remove') }}" method="POST" class="max-sm:col-start-2 max-sm:row-start-2 max-sm:justify-self-end">
                                    @csrf
                                    <input type="hidden" name="row_id" value="{{ $rowId }}">
                                    <button class="link min-h-11 min-w-11 text-right" aria-label="Xóa {{ $item['name'] }}">Xóa</button>
                                </form>
                                <p class="money text-xl font-bold max-sm:col-start-1 max-sm:row-start-2 sm:ml-auto">@vnd($item['line_total'])</p>
                            </div>
                        </x-tem>
                    </li>
                @endforeach
                <li><a href="{{ route('menu') }}" class="link inline-flex min-h-11 items-center">Chọn thêm món</a></li>
            </ul>

            <aside class="space-y-5 rounded-xl border-(length:--stroke) border-edge bg-paper p-5 lg:sticky lg:top-22">
                <div>
                    <p class="font-semibold">{{ $gap > 0 ? 'Thêm '.number_format($gap, 0, ',', '.').'đ để được giao miễn phí' : 'Đơn này được giao miễn phí' }}</p>
                    <div class="mt-2 h-3 overflow-hidden rounded-full border-(length:--stroke) border-edge" role="progressbar" aria-label="Tiến độ miễn phí giao hàng" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress = $shop['free_shipping_from'] > 0 ? min(100, intdiv($subtotal * 100, $shop['free_shipping_from'])) : 100 }}">
                        <div class="h-full bg-matcha" style="width: {{ $progress }}%"></div>
                    </div>
                </div>

                <div class="border-t border-line pt-5">
                    @if($couponCode)
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-semibold">Mã {{ $couponCode }}</p>
                            <form action="{{ route('cart.coupon.remove') }}" method="POST">@csrf @method('DELETE')<button class="link py-2">Gỡ mã</button></form>
                        </div>
                        @if($couponNotice)<p class="field-error">{{ $couponNotice }}</p>@endif
                    @else
                        <form action="{{ route('cart.coupon.apply') }}" method="POST">
                            @csrf
                            <label class="label" for="code">Mã giảm giá</label>
                            <div class="flex gap-2"><input type="text" name="code" id="code" maxlength="50" autocapitalize="characters" class="field uppercase"><button class="btn btn-line shrink-0 whitespace-nowrap">Áp dụng</button></div>
                        </form>
                        @if($coupons->isNotEmpty())
                            <ul class="mt-3 space-y-2">
                                @foreach($coupons as $coupon)
                                    @php($short = $coupon->min_order_value - $subtotal)
                                    <li class="flex items-center justify-between gap-3 rounded-lg bg-mist px-3 py-2">
                                        <div class="min-w-0"><p class="font-bold">{{ $coupon->code }}</p>
                                            <p class="text-sm">{{ $coupon->description ?: 'Giảm '.($coupon->type === 'percent' ? $coupon->value.'%' : number_format($coupon->value, 0, ',', '.').'đ') }}@if($coupon->min_order_value > 0), đơn từ @vnd($coupon->min_order_value)@endif</p></div>
                                        @if($short > 0)
                                            <span class="shrink-0 text-right text-sm text-ink-soft">Còn thiếu<br><span class="money">@vnd($short)</span></span>
                                        @else
                                            <form method="POST" action="{{ route('cart.coupon.apply') }}">@csrf<button name="code" value="{{ $coupon->code }}" class="link py-2" aria-label="Dùng mã {{ $coupon->code }}">Dùng</button></form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>

                <dl class="space-y-2 border-t border-line pt-5">
                    <div class="flex justify-between"><dt>Tiền món</dt><dd class="money">@vnd($subtotal)</dd></div>
                    @if($discount > 0)<div class="flex justify-between"><dt>Giảm giá</dt><dd class="money">-@vnd($discount)</dd></div>@endif
                    <div class="flex flex-wrap justify-between gap-x-2 text-xl font-bold"><dt>Chưa gồm phí giao</dt><dd class="money ml-auto">@vnd($subtotal - $discount)</dd></div>
                </dl>
                @if($settings->isOpen())
                    <a href="{{ route('checkout.index') }}" class="btn btn-go w-full py-3 text-lg">Đặt hàng</a>
                @else
                    <p class="notice bg-yolk">{{ $settings->closedMessage() }}</p>
                @endif
            </aside>
        </div>
    @endif
</div>
@endsection
