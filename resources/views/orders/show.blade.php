@extends('layouts.app')

@section('title', 'Đơn '.$order->order_code)

@php
    use App\Models\OrderItem;

    $done = in_array($order->status, ['completed', 'cancelled'], true);
    $times = $order->logs->keyBy('to_status');
    $steps = ['pending', 'confirmed', 'preparing', 'delivering', 'completed'];
    $current = array_search($order->status, $steps, true);
    $headline = match ($order->status) {
        'pending' => 'Quán đang xem đơn',
        'confirmed' => 'Quán đã nhận đơn',
        'preparing' => 'Đang làm món cho bạn',
        'delivering' => $order->fulfillment === 'takeaway' ? 'Món đã sẵn sàng, mời bạn ghé lấy' : 'Món đang trên đường giao',
        'completed' => 'Đơn đã hoàn thành',
        'cancelled' => 'Đơn đã hủy',
    };
    $total = $order->items->sum('quantity');
    $guest = ! empty($tracking) || ! empty($placed);
@endphp

@section('content')
<section class="border-b-(length:--stroke) border-edge {{ $order->status === 'cancelled' ? 'bg-[#ffe1d9] text-[#3b1109]' : 'bg-taro' }}" @if(! $done) data-order="{{ $order->order_code }}" data-status="{{ $order->status }}" data-paid="{{ (int) (bool) $order->paid_at }}" @endif>
    <div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
        <p class="font-semibold">Đơn {{ $order->order_code }}, đặt lúc {{ $order->created_at->format('H:i d/m/Y') }}</p>
        <h1 class="mt-2 text-4xl lg:text-6xl">{{ $headline }}</h1>
        @if($order->cancel_reason)<p class="mt-3 text-lg">Lý do: {{ $order->cancel_reason }}</p>@endif
        @if($order->status !== 'cancelled')
            <ol class="mt-8 grid gap-3 sm:grid-cols-5">
                @foreach($steps as $i => $step)
                    @php($reached = $i <= $current)
                    <li class="flex items-center gap-3 border-ink sm:block sm:border-t-[6px] sm:pt-3 {{ $reached ? '' : 'sm:border-ink/25' }}" @if($i === $current) aria-current="step" @endif>
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full border-(length:--stroke) border-ink sm:hidden {{ $reached ? 'bg-ink text-paper' : '' }}">@if($reached)<x-icon name="check" />@endif</span>
                        <span><b class="{{ $i === $current ? 'font-bold' : 'font-medium' }}">{{ $order->labelFor($step) }}</b>
                            <span class="money block text-sm">{{ $reached ? $times->get($step)?->created_at->format('H:i') : '' }}</span></span>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>

<div class="mx-auto grid max-w-7xl grid-cols-1 items-start gap-8 px-4 py-8 lg:grid-cols-[minmax(0,1fr)_24rem] lg:px-8 lg:py-12">
    <div>
        <h2 class="text-2xl">{{ $total }} phần trong đơn</h2>
        <ul class="mt-4 grid gap-5 sm:grid-cols-2">
            @foreach($order->items as $item)
                <li><x-tem heading="h3" class="h-full" :name="$item->product_name" :line="OrderItem::customerLine($item)" :tone="$item->product?->category?->tone ?? 'taro'" :top="$order->order_code" :corner="'× '.$item->quantity" :price="$item->line_total">@if($item->note)<p class="mt-1 text-sm font-medium">Ghi chú: {{ $item->note }}</p>@endif</x-tem></li>
            @endforeach
        </ul>
    </div>
    <aside class="space-y-5">
        @if(! $done && $order->payment_method === 'vietqr' && ! $order->paid_at)
            @include('partials.vietqr')
        @endif
        <div class="rounded-xl border-(length:--stroke) border-edge bg-paper p-5">
            <dl class="space-y-2">
                <div class="flex justify-between"><dt>Tiền món</dt><dd class="money">@vnd($order->subtotal)</dd></div>
                @if($order->discount > 0)<div class="flex justify-between"><dt>Mã {{ $order->coupon_code }}</dt><dd class="money">-@vnd($order->discount)</dd></div>@endif
                <div class="flex justify-between"><dt>Phí giao</dt><dd class="money">@vnd($order->shipping_fee)</dd></div>
                <div class="flex flex-wrap justify-between gap-x-2 text-lg font-bold min-[375px]:text-xl sm:text-2xl"><dt>Tổng cộng</dt><dd class="money ml-auto">@vnd($order->total)</dd></div>
            </dl>
            <p class="mt-3 flex items-center gap-2 border-t border-line pt-3 font-semibold"><x-icon :name="$order->payment_method === 'vietqr' ? 'qr' : 'cash'" />{{ $order->payment_method === 'vietqr' ? 'Chuyển khoản' : 'Tiền mặt' }}, {{ mb_strtolower($order->payment_label) }}</p>
        </div>
        <div class="space-y-2 rounded-xl border-(length:--stroke) border-edge bg-paper p-5">
            <p class="flex gap-2"><x-icon name="user" class="mt-0.5 size-5 shrink-0" />{{ $order->customer_name }}, {{ $order->phone }}</p>
            <p class="flex gap-2"><x-icon :name="$order->fulfillment === 'takeaway' ? 'store' : 'pin'" class="mt-0.5 size-5 shrink-0" />{{ $order->fulfillment === 'takeaway' ? 'Nhận tại quán'.($settings->all()['address'] ? ', '.$settings->all()['address'] : '') : $order->address }}</p>
            @if($order->note)<p class="flex gap-2"><x-icon name="note" class="mt-0.5 size-5 shrink-0" />{{ $order->note }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @if(auth()->check() && auth()->id() === $order->user_id)
                @include('partials.reorder')
            @endif
            @if($order->canBeCancelled() && ($guest || auth()->id() === $order->user_id))
                <form action="{{ $guest ? route('track.cancel') : route('orders.cancel', $order->order_code) }}" method="POST" data-confirm="Hủy đơn {{ $order->order_code }}?">
                    @csrf
                    <input type="hidden" name="expected_status" value="{{ $order->status }}">
                    @if($guest)
                        <input type="hidden" name="order_code" value="{{ $order->order_code }}">
                        <input type="hidden" name="phone" value="{{ $order->phone }}">
                    @endif
                    <button class="link py-2">Hủy đơn</button>
                </form>
            @endif
        </div>
        @if(! empty($placed) && ! auth()->check())
            <p class="hint">Lưu lại mã <b>{{ $order->order_code }}</b>. Bạn xem lại đơn ở trang <a class="link" href="{{ route('track.form') }}">Tra cứu đơn</a> bằng mã này và số điện thoại.</p>
        @endif
    </aside>
</div>
@endsection
