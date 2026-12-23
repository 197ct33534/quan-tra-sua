<form method="POST" action="{{ route('orders.reorder', $order->order_code) }}">
    @csrf
    <button class="btn btn-line"><x-icon name="repeat" />Đặt lại</button>
</form>
