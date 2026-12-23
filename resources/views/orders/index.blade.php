@extends('layouts.app')

@section('title', 'Đơn của tôi')

@section('content')
<div class="mx-auto max-w-5xl px-4 py-8 lg:px-8 lg:py-12">
    <h1 class="text-4xl lg:text-6xl">Đơn của tôi</h1>
    @if($orders->isEmpty())
        <div class="mt-8 rounded-xl bg-taro px-6 py-16 text-center">
            <p class="text-xl font-semibold">Bạn chưa đặt đơn nào.</p>
            <a href="{{ route('menu') }}" class="btn btn-go mt-5">Chọn món</a>
        </div>
    @else
        <ul class="mt-8 divide-y-(length:--stroke) divide-edge border-y-(length:--stroke) border-edge">
            @foreach($orders as $order)
                <li class="grid items-center gap-x-6 gap-y-3 py-5 sm:grid-cols-[1fr_auto_auto]">
                    <div>
                        <p class="text-lg font-bold">{{ $order->items->map(fn ($item) => $item->quantity.' '.$item->product_name)->join(', ') }}</p>
                        <p class="mt-1 text-ink-soft">{{ $order->created_at->format('H:i d/m/Y') }}, {{ $order->order_code }}</p>
                        <p class="mt-1 font-semibold">{{ $order->status_label }}, {{ mb_strtolower($order->payment_label) }}</p>
                    </div>
                    <p class="money text-xl font-bold">@vnd($order->total)</p>
                    <div class="flex items-center gap-4">
                        <a href="{{ route('orders.show', $order->order_code) }}" class="link py-2" aria-label="Xem đơn {{ $order->order_code }}">Xem đơn</a>
                        @include('partials.reorder')
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
</div>
@endsection
