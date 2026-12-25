{{-- `look`: kiểu nút. Cần nạp sẵn `items.product.category`. --}}
<form method="POST" action="{{ route('orders.reorder', $order->order_code) }}">
    @csrf
    <button class="btn {{ $look ?? 'btn-go' }}" aria-label="Đặt lại đơn {{ $order->order_code }}" @disabled(! $order->canReorder())><x-icon name="repeat" />Đặt lại</button>
</form>
