@extends('layouts.admin')

@section('title', 'Đơn '.$order->order_code)
@section('heading', $order->order_code)

@section('actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-line"><x-icon name="back" />Bàn đơn</a>
    <a href="{{ route('admin.orders.labels', $order) }}" target="_blank" class="btn btn-line"><x-icon name="print" />In tem</a>
    <a href="{{ route('admin.orders.print', $order) }}" target="_blank" class="btn btn-line"><x-icon name="print" />In bill</a>
@endsection

@section('content')
<div class="grid items-start gap-5 xl:grid-cols-[1fr_24rem]">
    <div class="space-y-5">
        <section class="panel p-5">
            <div class="flex flex-wrap items-center gap-3"><h2 class="text-xl">{{ $order->items->sum('quantity') }} phần</h2>@include('admin.partials.status-pill')</div>
            <ul class="mt-3">
                @foreach($order->items as $item)
                    <li class="flex justify-between gap-4 border-t border-line py-3">
                        <div><p class="font-semibold">{{ $item->quantity }} × {{ $item->product_name }}</p>@if(filled($line = \App\Models\OrderItem::customerLine($item)))<p>{{ $line }}</p>@endif @if($item->note)<p class="mt-1 rounded bg-yolk px-2 py-1 text-sm font-medium">{{ $item->note }}</p>@endif</div>
                        <div class="text-right"><b class="money">@vnd($item->line_total)</b>@if($item->quantity > 1)<p class="money text-sm text-ink-soft">@vnd($item->unit_price) một phần</p>@endif</div>
                    </li>
                @endforeach
            </ul>
            @if($order->note)<p class="rounded-lg bg-yolk px-3 py-2 font-medium">{{ $order->note }}</p>@endif
            <dl class="mt-3 space-y-1 border-t-[1.5px] border-dashed border-ink pt-3">
                <div class="flex justify-between"><dt>Tiền món</dt><dd class="money">@vnd($order->subtotal)</dd></div>
                @if($order->discount > 0)<div class="flex justify-between"><dt>Mã {{ $order->coupon_code }}</dt><dd class="money">-@vnd($order->discount)</dd></div>@endif
                <div class="flex justify-between"><dt>Phí giao</dt><dd class="money">@vnd($order->shipping_fee)</dd></div>
                <div class="flex justify-between text-2xl font-bold"><dt>Tổng cộng</dt><dd class="money">@vnd($order->total)</dd></div>
            </dl>
        </section>
    </div>

    <aside class="space-y-5 xl:row-span-2">
        <section class="panel space-y-4 p-5">
            <h2 class="text-xl">Xử lý đơn</h2>
            <p class="text-sm font-medium">{{ $order->fulfillment === 'takeaway' ? 'Nhận tại quán' : 'Giao hàng' }} · {{ $order->payment_method === 'vietqr' ? 'VietQR' : 'Tiền mặt' }} · {{ $order->payment_label }}</p>
            @include('admin.partials.refund')
            @if($order->cancel_reason)<p>Lý do hủy: {{ $order->cancel_reason }}</p>@endif
            @include('admin.orders.advance')
            @if($order->payment_method === 'vietqr' && $order->status !== 'cancelled')
                <form method="POST" action="{{ route('admin.orders.payment', $order) }}">
                    @csrf @method('PUT')
                    <button name="paid" value="{{ $order->paid_at ? 0 : 1 }}" class="btn btn-line w-full">{{ $order->paid_at ? 'Hoàn tác nhận tiền' : 'Đã nhận tiền' }}</button>
                </form>
            @endif
            @if($order->canBeCancelled())
                <details @if($errors->has('cancel_reason')) open @endif>
                    <summary class="link inline-flex min-h-11 items-center">Hủy đơn này</summary>
                    <form action="{{ route('admin.orders.update', $order) }}" method="POST" class="mt-2 space-y-3" data-confirm="Hủy đơn {{ $order->order_code }}? Khách sẽ thấy lý do hủy.">
                        @csrf @method('PUT')
                        <input type="hidden" name="expected_status" value="{{ $order->status }}">
                        <x-input name="cancel_reason" label="Lý do hủy, khách sẽ thấy" maxlength="255" required />
                        <button name="status" value="cancelled" class="btn btn-danger w-full">Hủy đơn</button>
                    </form>
                </details>
            @elseif(! $order->nextStatuses())
                <p>Đơn đã kết thúc.</p>
            @endif
        </section>
        <section class="panel p-5">
            <h2 class="text-xl">Khách</h2>
            <p class="mt-3 font-semibold">{{ $order->customer_name }}</p>
            <p><a class="link" href="tel:{{ $order->phone }}">{{ $order->phone }}</a></p>
            <p class="mt-2">{{ $order->fulfillment === 'takeaway' ? 'Nhận tại quán' : $order->address }}</p>
            @if($order->user)<p class="mt-2 break-all text-sm text-ink-soft">Tài khoản {{ $order->user->email }}</p>@endif
            <p class="mt-3 border-t border-line pt-3">{{ $order->payment_method === 'vietqr' ? 'Chuyển khoản VietQR' : 'Tiền mặt' }}, {{ mb_strtolower($order->payment_label) }}@if($order->paid_at) lúc {{ $order->paid_at->format('H:i d/m') }}@endif</p>
        </section>
    </aside>
    <section class="panel p-5 xl:col-start-1">
        <h2 class="text-xl">Lịch sử</h2>
        <ol class="mt-3">
            @foreach($order->logs as $log)
                <li class="flex flex-wrap gap-x-4 border-t border-line py-2.5"><time class="money w-24 text-ink-soft" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('H:i d/m') }}</time><b>{{ $order->labelFor($log->to_status) }}</b><span>{{ $log->user?->name ?? 'Khách' }}@if($log->note), {{ $log->note }}@endif</span></li>
            @endforeach
        </ol>
    </section>
</div>
@endsection
