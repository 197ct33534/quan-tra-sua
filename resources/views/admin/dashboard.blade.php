@extends('layouts.admin')

@section('title', 'Tổng quan')
@section('heading', 'Tổng quan')

@section('actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-ink"><x-icon name="receipt" />{{ $openCount }} đơn cần xử lý</a>
@endsection

@section('content')
@php
    $money = fn (int $value) => number_format($value, 0, ',', '.').'đ';
    $clock = now()->format('H:i');
    $dots = fn (array $line) => implode(' ', array_map(fn ($point) => $point[0].','.$point[1], $line));
@endphp
@if($menuEmpty)
    <section class="panel mb-5 flex flex-wrap items-center gap-x-6 gap-y-3 p-5">
        <div class="min-w-0 grow basis-64"><h2 class="text-lg">Quán chưa có món nào</h2><p class="mt-1">Bạn chọn ngành, xem trước rồi sửa giá. Danh mục, món và lựa chọn được tạo một lần.</p></div>
        <a href="{{ route('admin.menu-templates.index') }}" class="btn btn-go">Dùng mẫu theo ngành</a>
    </section>
@endif
<div @class(['summary', 'is-short' => ! $pace])>
    <section class="hero">
        <h2>Doanh thu hôm nay <small>tính đến {{ $clock }}</small></h2>
        <p class="hero-figure">{{ $money($today['revenue']) }}</p>
        <p class="hero-note">
            @include('admin.partials.delta', ['now' => $today['revenue'], 'before' => $yesterday['revenue'], 'past' => 'Giờ này hôm qua'])
            @if($yesterday['revenue'])<span>so với {{ $money($yesterday['revenue']) }} cùng giờ hôm qua</span>@endif
        </p>
        @if($pace)
            <figure class="pace">
                <div class="pace-plot" role="img" aria-label="Doanh thu cộng dồn trong ngày. Hôm nay {{ $money($today['revenue']) }} lúc {{ $clock }}. Hôm qua cả ngày {{ $money($pace['yesterday_total']) }}.">
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        <defs><linearGradient id="pace-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b4efda" stop-opacity=".38" /><stop offset="1" stop-color="#b4efda" stop-opacity=".02" /></linearGradient></defs>
                        <polyline class="pace-yesterday" points="{{ $dots($pace['yesterday']) }}" />
                        <polygon class="pace-area" points="{{ $dots($pace['today']) }} {{ end($pace['today'])[0] }},100" />
                        <polyline class="pace-today" points="{{ $dots($pace['today']) }}" />
                    </svg>
                    <i style="left: {{ end($pace['today'])[0] }}%; top: {{ end($pace['today'])[1] }}%"></i>
                </div>
                <div class="pace-hours" aria-hidden="true"><span>{{ $pace['from'] }}h</span><span>{{ $pace['to'] }}h</span></div>
                <figcaption><span class="is-today">Hôm nay</span><span class="is-yesterday">Hôm qua, cả ngày {{ $money($pace['yesterday_total']) }}</span></figcaption>
            </figure>
        @endif
    </section>
    @include('admin.partials.figures', ['against' => 'cùng giờ hôm qua', 'figures' => [
        ['icon' => 'receipt', 'label' => 'Đơn khách đặt', 'value' => $placedToday, 'now' => $placedToday, 'before' => $placedYesterday, 'note' => 'Hôm qua chưa có'],
        ['icon' => 'check', 'label' => 'Đơn hoàn thành', 'value' => $today['count'], 'now' => $today['count'], 'before' => $yesterday['count'], 'note' => 'Hôm qua chưa có'],
        ['icon' => 'cash', 'label' => 'Trung bình mỗi đơn', 'value' => $money($today['average']), 'now' => $today['average'], 'before' => $yesterday['average'], 'note' => 'Hôm qua chưa có'],
    ]])
</div>

@if($revenue > 0)
    <div class="cards cards-week">
        <section class="panel card">@include('admin.partials.chart', ['id' => 'cot-tuan', 'title' => 'Doanh thu 7 ngày', 'note' => 'Tổng '.$money($revenue).'. Cao nhất: '.$chart['peak']['name']])</section>
        <section class="panel card">@include('admin.partials.top', ['title' => 'Món bán chạy 7 ngày', 'limit' => 5])</section>
    </div>
@else
    @include('admin.partials.no-sales', ['title' => 'Chưa ghi nhận doanh thu trong 7 ngày qua'])
@endif

<section class="panel card open-orders">
    <div class="open-orders-head">
        <h2 class="card-title">{{ $openCount }} đơn cần xử lý</h2>
        <a href="{{ route('admin.orders.index') }}" class="link">Mở bàn đơn</a>
    </div>
    @if($recentOrders->isEmpty())
        <p class="card-note">Không còn đơn nào chờ.</p>
    @else
        <ul>
            @foreach($recentOrders as $order)
                <li>
                    <a href="{{ route('admin.orders.show', $order) }}">
                        <span class="open-orders-who"><b>{{ $order->customer_name }}</b> <small>{{ $order->created_at->format($order->created_at->isToday() ? 'H:i' : 'H:i d/m') }}</small></span>
                        <span class="open-orders-state">@include('admin.partials.status-pill')</span>
                        <span class="open-orders-code">{{ $order->order_code }}</span>
                        <b class="money">{{ $money($order->total) }}</b>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
