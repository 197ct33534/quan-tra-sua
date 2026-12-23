<div class="panel">
    <ul class="divide-y divide-line">
        @forelse($orders as $order)
            <li class="grid gap-x-5 gap-y-2 p-4 md:grid-cols-[13rem_1fr_9rem_11rem] md:items-start">
                <div>
                    <a href="{{ route('admin.orders.show', $order) }}" class="link inline-flex min-h-11 items-center">{{ $order->order_code }}</a>
                    <p class="text-sm text-ink-soft">{{ $order->created_at->format('H:i d/m/Y') }}</p>
                    <p class="mt-1">@include('admin.partials.status-pill')</p>
                </div>
                <div class="min-w-0">
                    <p class="font-semibold">{{ $order->customer_name }}, {{ $order->phone }}</p>
                    <p>{{ $order->items->map(fn ($item) => $item->quantity.' '.$item->product_name.($item->size ? ' '.$item->size : ''))->join(', ') }}</p>
                    <p class="text-sm text-ink-soft">{{ $order->fulfillment === 'takeaway' ? 'Nhận tại quán' : 'Giao hàng' }}</p>
                </div>
                <div class="md:text-right"><b class="money text-lg">@vnd($order->total)</b><p class="text-sm">{{ $order->payment_method === 'vietqr' ? 'VietQR' : 'Tiền mặt' }}<br>{{ $order->payment_label }}</p></div>
                <div class="space-y-2">@include('admin.orders.advance')@include('admin.partials.refund')</div>
            </li>
        @empty
            <li class="p-8 text-center">Không có đơn nào khớp.</li>
        @endforelse
    </ul>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
