@foreach($order->nextStatuses() as $step => $label)
    @continue($step === 'cancelled')
    <form action="{{ route('admin.orders.update', $order) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="expected_status" value="{{ $order->status }}">
        <button class="btn btn-ink w-full" name="status" value="{{ $step }}">{{ ['confirmed' => 'Xác nhận', 'preparing' => 'Bắt đầu chuẩn bị', 'delivering' => $order->fulfillment === 'takeaway' ? 'Sẵn sàng lấy' : 'Bắt đầu giao', 'completed' => 'Hoàn thành'][$step] }}</button>
    </form>
@endforeach
