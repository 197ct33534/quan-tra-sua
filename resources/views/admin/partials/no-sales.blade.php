<section class="panel card no-sales">
    <span class="figure-icon"><x-icon name="chart" class="size-6" /></span>
    <div>
        <h2 class="card-title">{{ $title }}</h2>
        <p class="card-note">Đơn được cộng vào doanh thu khi bạn chuyển sang Hoàn thành. Lúc đó biểu đồ và món bán chạy sẽ hiện ở đây.</p>
    </div>
    <a href="{{ route('admin.orders.index') }}" class="btn btn-line">Mở bàn đơn</a>
</section>
