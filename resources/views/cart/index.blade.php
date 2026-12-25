@extends('layouts.app')

@section('title', 'Giỏ hàng')

@section('content')
@if(empty($items))
    <div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
        <div class="cart-panel cart-empty tone-taro">
            <svg class="cart-empty-art" viewBox="0 0 200 180" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle class="cart-empty-sun" cx="100" cy="92" r="82" stroke="none" />
                <path d="M106 50 118 12h16" />
                <path class="cart-empty-cup" d="M62 62h76l-9 98a8 8 0 0 1-8 7H79a8 8 0 0 1-8-7z" />
                <path class="cart-empty-cup" d="M66 62a34 26 0 0 1 68 0zM56 62h88" />
                <path d="M84 100v6M116 100v6M91 118q9 8 18 0" />
                <g class="cart-empty-pearls" stroke="none"><circle cx="34" cy="160" r="8" /><circle cx="50" cy="164" r="5" /><circle cx="164" cy="158" r="9" /></g>
                <path d="M22 169h156" />
            </svg>
            <div>
                <h1 class="text-3xl lg:text-5xl">Giỏ hàng đang trống</h1>
                <p class="mt-3 text-lg">Xem thực đơn rồi thêm món bạn thích vào đây nhé.</p>
                <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 max-sm:justify-center">
                    <a href="{{ route('menu') }}" class="btn btn-go px-7 py-3 text-lg">Chọn món</a>
                    @auth
                        <a href="{{ route('orders.index') }}" class="link inline-flex min-h-11 items-center">Đặt lại đơn cũ</a>
                    @else
                        <a href="{{ route('track.form') }}" class="link inline-flex min-h-11 items-center">Tra cứu đơn đã đặt</a>
                    @endauth
                </div>
            </div>
        </div>
    </div>
@else
@php
    $shop = $settings->all();
    $gap = max(0, $shop['free_shipping_from'] - $subtotal);
    // Phí giao của quán bằng 0 thì không có mốc nào để khách phải mua thêm.
    $freeShip = $gap === 0 || $shop['shipping_fee'] <= 0;
    $progress = $freeShip ? 100 : intdiv($subtotal * 100, $shop['free_shipping_from']);
    $total = $subtotal - $discount;
    $open = $settings->isOpen();
    $worth = fn ($coupon) => match (true) {
        $coupon->type === 'percent' => $coupon->value.'%',
        $coupon->value % 1000 === 0 => number_format(intdiv($coupon->value, 1000), 0, ',', '.').'K',
        default => number_format($coupon->value, 0, ',', '.').'đ',
    };
@endphp
<div class="mx-auto max-w-7xl px-4 pb-8 pt-6 lg:px-8 lg:pb-12 lg:pt-8" data-cart>
    <h1 class="text-3xl sm:text-4xl lg:text-5xl">Giỏ hàng <span class="cart-count">{{ $cartCount }} phần</span></h1>

    <div class="mt-5 grid grid-cols-1 items-start gap-5 lg:mt-6 lg:grid-cols-[minmax(0,1fr)_25rem] lg:gap-8">
        <div class="cart-panel">
            <ul class="cart-list">
                @foreach($items as $rowId => $item)
                    @php
                        $product = $products->get($item['product_id']);
                        $line = \App\Services\CartService::rowLine($item);
                        $note = $item['note'] ?? null;
                        $error = $rowErrors[$rowId] ?? null;
                        $edit = $product ? route('products.show', [$product->slug, 'edit' => $rowId]) : null;
                    @endphp
                    <li>
                        <div id="mon-{{ $rowId }}" @class(['cart-row', 'tone-'.($product?->category->tone ?? 'taro'), 'is-bad' => $error, 'is-gone' => ! $product])>
                            @if($error)
                                <div class="notice notice-bad cart-alert">
                                    <x-icon name="alert" class="size-6 shrink-0" />
                                    <p class="field-error">{{ $error }}</p>
                                    @if(! $product)
                                        <form action="{{ route('cart.remove') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="row_id" value="{{ $rowId }}">
                                            <button class="btn">Xóa món<span class="sr-only"> {{ $item['name'] }}</span></button>
                                        </form>
                                    @elseif($item['quantity'] > 50)
                                        <form action="{{ route('cart.update') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="row_id" value="{{ $rowId }}">
                                            <button name="quantity" value="50" class="btn">Giảm còn 50</button>
                                        </form>
                                    @else
                                        <a href="{{ $edit }}" class="btn">Chọn lại<span class="sr-only"> {{ $item['name'] }}</span></a>
                                    @endif
                                </div>
                            @endif
                            <{{ $edit ? 'a' : 'div' }} @if($edit) href="{{ $edit }}" tabindex="-1" @endif aria-hidden="true" @class(['cart-pic', 'is-cutout' => $product?->hasCutout()])>
                                <img src="{{ $product?->image_url ?: (($item['image_url'] ?? null) ?: asset('images/product-default.svg')) }}" alt="" width="240" height="240" loading="lazy">
                            </{{ $edit ? 'a' : 'div' }}>
                            <div class="cart-info">
                                <div class="cart-title">
                                    <h2 class="cart-name">{{ $item['name'] }}</h2>
                                    <p class="cart-price money">@vnd($item['line_total'])@if($item['quantity'] > 1)<small>{{ $item['quantity'] }} × @vnd($item['unit_price'])</small>@endif</p>
                                </div>
                                @if(filled($line))<p class="cart-line">{!! collect(explode(' | ', $line))->map(fn ($part) => '<span>'.e($part).'</span>')->implode('<i class="sr-only"> | </i>') !!}</p>@endif
                                <p class="cart-note" @if(! $note) hidden @endif><x-icon name="note" class="size-4 shrink-0" /><span data-note-text>{{ $note }}</span></p>
                            </div>
                            @if($product)
                                <div class="cart-acts">
                                    <a href="{{ $edit }}" class="cart-act">Sửa món<span class="sr-only"> {{ $item['name'] }}</span></a>
                                    {{-- Ô nhập nằm ngoài details để mở ra được cả bề ngang của món, CSS ẩn nó khi details đóng. --}}
                                    <details class="cart-note-toggle" data-note-toggle><summary class="cart-act">Ghi chú<span class="sr-only"> cho {{ $item['name'] }}</span></summary></details>
                                    <form action="{{ route('cart.note') }}" method="POST" class="cart-note-form" data-note>
                                        @csrf
                                        <input type="hidden" name="row_id" value="{{ $rowId }}">
                                        <label class="sr-only" for="note-{{ $rowId }}">Ghi chú cho {{ $item['name'] }}</label>
                                        <input type="text" name="note" id="note-{{ $rowId }}" value="{{ $note }}" maxlength="200" autocomplete="off" placeholder="Ví dụ: để riêng đá" class="field">
                                        <button class="btn btn-line shrink-0">Lưu</button>
                                    </form>
                                    <form action="{{ route('cart.remove') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="row_id" value="{{ $rowId }}">
                                        <button class="cart-act cart-bin" aria-label="Xóa {{ $item['name'] }}" title="Xóa món"><x-icon name="trash" /></button>
                                    </form>
                                    <form action="{{ route('cart.update') }}" method="POST" class="cart-step">
                                        @csrf
                                        <input type="hidden" name="row_id" value="{{ $rowId }}">
                                        <button name="quantity" value="{{ $item['quantity'] - 1 }}" aria-label="Bớt một {{ $item['name'] }}" @disabled($item['quantity'] <= 1 || $item['quantity'] > 51)><x-icon name="minus" /></button>
                                        <span class="money">{{ $item['quantity'] }}</span>
                                        <button name="quantity" value="{{ $item['quantity'] + 1 }}" aria-label="Thêm một {{ $item['name'] }}" @disabled($item['quantity'] >= 50)><x-icon name="plus" /></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('menu') }}" class="cart-more"><x-icon name="plus" />Chọn thêm món</a>
        </div>

        <aside id="tom-tat" class="cart-panel cart-sum lg:sticky lg:top-22" aria-label="Tóm tắt giỏ hàng">
            <div @class(['cart-ship', 'is-free' => $freeShip])>
                @if($freeShip)
                    <p><b>Đơn này được giao miễn phí</b></p>
                @else
                    <p>Thêm <b class="money">@vnd($gap)</b> để được giao miễn phí</p>
                @endif
                <div class="cart-road" role="progressbar" aria-label="Tiến độ miễn phí giao hàng" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}" style="--go: {{ $progress / 100 }}">
                    <span class="cart-truck"><x-icon name="truck" /></span>
                    <span class="cart-goal"><x-icon :name="$freeShip ? 'check' : 'home'" /></span>
                </div>
            </div>

            <div class="cart-codes">
                @if($couponCode)
                    <div @class(['cart-coupon', 'is-on' => ! $couponNotice, 'is-off' => $couponNotice])>
                        <span class="cart-coupon-worth"><x-icon :name="$couponNotice ? 'alert' : 'check'" class="size-7" /></span>
                        <div class="cart-coupon-text">
                            <p class="font-bold">Mã {{ $couponCode }}</p>
                            @if($couponNotice)<p class="cart-coupon-notice">{{ $couponNotice }}</p>@else<p>Đang giảm <span class="money">@vnd($discount)</span></p>@endif
                        </div>
                        <form action="{{ route('cart.coupon.remove') }}" method="POST">@csrf @method('DELETE')<button class="cart-coupon-use">Gỡ mã</button></form>
                    </div>
                @else
                    <form action="{{ route('cart.coupon.apply') }}" method="POST">
                        @csrf
                        <label class="label" for="code">Mã giảm giá</label>
                        <div class="flex gap-2"><input type="text" name="code" id="code" maxlength="50" autocapitalize="characters" autocomplete="off" placeholder="Nhập mã" class="field uppercase placeholder:normal-case"><button class="btn btn-line shrink-0 whitespace-nowrap">Áp dụng</button></div>
                    </form>
                    {{-- Nhiều mã thì chỉ bày ba mã dễ dùng nhất, để tổng tiền và nút đặt không bị đẩy đi xa. --}}
                    @php($shown = $coupons->count() > 4 ? 3 : 4)
                    @foreach(array_filter([$coupons->take($shown), $coupons->skip($shown)], fn ($batch) => $batch->isNotEmpty()) as $batch)
                        @if(! $loop->first)<details class="cart-codes-more"><summary class="cart-act">Xem thêm {{ $batch->count() }} mã</summary>@endif
                        <ul class="cart-coupons">
                            @foreach($batch as $coupon)
                                @php($short = $coupon->min_order_value - $subtotal)
                                <li @class(['cart-coupon', 'is-off' => $short > 0])>
                                    <span class="cart-coupon-worth"><small>Giảm</small>{{ $worth($coupon) }}</span>
                                    <div class="cart-coupon-text">
                                        <p class="font-bold">{{ $coupon->code }}</p>
                                        @if($coupon->description)<p class="line-clamp-2">{{ $coupon->description }}</p>@endif
                                        @if($coupon->min_order_value > 0 || ! $coupon->description)<p>{{ $coupon->min_order_value > 0 ? 'Đơn từ '.number_format($coupon->min_order_value, 0, ',', '.').'đ' : 'Dùng cho mọi đơn' }}</p>@endif
                                    </div>
                                    @if($short > 0)
                                        <p class="cart-coupon-short">Còn thiếu<b class="money">@vnd($short)</b></p>
                                    @else
                                        <form method="POST" action="{{ route('cart.coupon.apply') }}">@csrf<button name="code" value="{{ $coupon->code }}" class="cart-coupon-use" aria-label="Dùng mã {{ $coupon->code }}">Dùng</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if(! $loop->first)</details>@endif
                    @endforeach
                @endif
            </div>

            <div class="cart-total">
                <dl>
                    <div><dt>Tiền món</dt><dd class="money">@vnd($subtotal)</dd></div>
                    @if($discount > 0)<div><dt>Giảm giá</dt><dd class="money">-@vnd($discount)</dd></div>@endif
                    <div class="cart-grand"><dt>Tạm tính</dt><dd class="money">@vnd($total)</dd></div>
                </dl>
                <p class="hint">
                    @if($freeShip)
                        Đơn này không mất phí giao.
                    @else
                        Chưa gồm phí giao @vnd($shop['shipping_fee']), tính ở bước sau. Nhận tại quán thì không mất phí này.
                    @endif
                </p>
                <div class="max-lg:hidden">
                    @if($open)
                        <a href="{{ route('checkout.index') }}" class="btn btn-go mt-4 w-full py-3.5 text-lg">Đặt hàng</a>
                    @else
                        <p class="notice mt-4 bg-yolk"><x-icon name="clock" class="mt-0.5 size-5 shrink-0" />{{ $settings->closedMessage() }}</p>
                    @endif
                </div>
            </div>
        </aside>
    </div>
</div>

{{-- Điện thoại và máy tính bảng: tổng tiền và nút đặt luôn ở đáy màn hình, hết trang thì nằm lại trên chân trang. --}}
<div class="cart-bar">
    @if($rowErrors)
        <a href="#mon-{{ array_key_first($rowErrors) }}" class="notice-bad cart-bar-alert"><x-icon name="alert" />{{ count($rowErrors) }} món cần sửa trước khi đặt<span>Xem</span></a>
    @endif
    <div class="cart-bar-main">
        <p><small>Tạm tính</small><b class="money">@vnd($total)</b></p>
        @if($open)
            <a href="{{ route('checkout.index') }}" class="btn btn-go">Đặt hàng</a>
        @else
            <p class="cart-bar-closed">{{ $settings->closedMessage() }}</p>
        @endif
    </div>
</div>
@endif
@endsection
