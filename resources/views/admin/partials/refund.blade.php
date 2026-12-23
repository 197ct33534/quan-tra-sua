@if($order->status === 'cancelled' && $order->paid_at)
    <div class="flex flex-wrap items-center gap-2">
        <span class="rounded bg-sate px-2 py-0.5 text-sm font-semibold text-white">Cần hoàn tiền</span>
        <form method="POST" action="{{ route('admin.orders.payment', $order) }}" data-confirm="Đã trả lại {{ number_format($order->total, 0, ',', '.') }}đ cho {{ $order->customer_name }}?">
            @csrf @method('PUT')
            <button name="paid" value="0" class="btn btn-line">Đã hoàn tiền</button>
        </form>
    </div>
@endif
