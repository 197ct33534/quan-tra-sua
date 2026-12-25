{{-- Cách nhận và cách trả tiền của các đơn khách đặt trong kỳ, kể cả đơn chưa xong hoặc đã hủy. --}}
@if($placed > 0)
    <section class="panel card placed">
        <h2 class="card-title">{{ number_format($placed, 0, ',', '.') }} đơn khách đặt trong kỳ</h2>
        <p class="card-note">Tính cả đơn chưa xong và đơn đã hủy</p>
        <div class="splits">
            @include('admin.partials.split', ['title' => 'Cách nhận món', 'icon' => 'truck', 'total' => $placed, 'parts' => ['Giao hàng' => $ratios['Giao hàng'], 'Nhận tại quán' => $ratios['Tại quán']]])
            @include('admin.partials.split', ['title' => 'Cách thanh toán', 'icon' => 'cash', 'total' => $placed, 'parts' => ['Tiền mặt' => $ratios['COD'], 'VietQR' => $ratios['VietQR']]])
        </div>
    </section>
@endif
