@php($shop = $settings->all())
<div class="rounded-xl border-(length:--stroke) border-edge bg-paper p-5 text-center">
    <h2 class="text-2xl">Chuyển khoản</h2>
    @if($shop['bank_id'] && $shop['account_no'] && $shop['account_name'])
        <img src="https://img.vietqr.io/image/{{ $shop['bank_id'] }}-{{ $shop['account_no'] }}-compact2.png?amount={{ (int) $order->total }}&addInfo={{ urlencode($order->order_code) }}&accountName={{ urlencode($shop['account_name']) }}"
             alt="Mã VietQR chuyển {{ number_format($order->total, 0, ',', '.') }}đ cho {{ $shop['account_name'] }}, nội dung {{ $order->order_code }}" width="260" height="260" class="mx-auto mt-3 w-full max-w-[260px]">
    @else
        <p class="mt-2">Quán chưa cài tài khoản nhận tiền. Bạn gọi quán để lấy số tài khoản nhé.</p>
    @endif
    <div class="mt-4 grid grid-cols-2 gap-2">
        <button type="button" data-copy="{{ (int) $order->total }}" class="btn btn-line px-2 text-sm">Chép số tiền</button>
        <button type="button" data-copy="{{ $order->order_code }}" class="btn btn-line px-2 text-sm">Chép mã đơn</button>
    </div>
    <p class="hint">Nội dung chuyển khoản mặc định là mã đơn hàng. Quán kiểm tra và xác nhận khi nhận được tiền.</p>
</div>
