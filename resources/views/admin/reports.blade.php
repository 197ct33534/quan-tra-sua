@extends('layouts.admin')

@section('title', 'Báo cáo')
@section('heading', 'Báo cáo')

@section('content')
@php
    $money = fn (int $value) => number_format($value, 0, ',', '.').'đ';
    $span = fn ($a, $b) => $a->isSameDay($b) ? $a->format('d/m') : $a->format('d/m').' đến '.$b->format('d/m');
    $current = (string) request('range', request()->filled('from') ? 'custom' : 'today');
    $custom = $current === 'custom';
    $days = count($daily);
    $against = match (true) {
        ! $previous => null,
        $days > 1 => $days.' ngày trước đó',
        $from->isToday() => 'cùng giờ hôm qua',
        default => 'ngày '.$previous['from']->format('d/m'),
    };
    // Bảng món dài đứng cạnh biểu đồ giờ và phần tỉ lệ, bảng ngắn chỉ cao bằng riêng phần tỉ lệ.
    $longTop = $top->count() > 5;
@endphp
<div class="range-bar">
    <nav class="range-tabs" aria-label="Khoảng thời gian">
        @foreach(['today' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày'] as $key => $label)
            <a href="{{ route('admin.reports.index', ['range' => $key]) }}" @if($current === (string) $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        {{-- Màn hẹp ẩn hai ô ngày, nút này mở lại trang kèm hai ô đó. --}}
        <a href="{{ route('admin.reports.index', ['range' => 'custom', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" @if($custom) aria-current="page" @endif class="range-pick" aria-label="Chọn ngày"><x-icon name="calendar" /></a>
    </nav>
    <form method="GET" id="range-form" @class(['range-form', 'is-open' => $custom])>
        <input type="hidden" name="range" value="custom">
        <label><span>Từ <em>ngày</em></span><input type="date" name="from" value="{{ $from->toDateString() }}" required></label>
        <label><span>Đến <em>ngày</em></span><input type="date" name="to" value="{{ $to->toDateString() }}" required></label>
        <button class="btn btn-ink">Xem</button>
    </form>
    <button form="range-form" name="csv" value="1" class="btn btn-line range-csv"><x-icon name="download" /><span>Xuất CSV</span></button>
</div>

<div @class(['summary', 'is-short' => ! $previous || ! $previous['revenue']])>
    <section class="hero">
        <h2>Doanh thu <small>{{ $from->isSameDay($to) ? ($from->isToday() ? 'hôm nay, ' : 'ngày ').$from->format('d/m/Y') : $from->format('d/m').' đến '.$to->format('d/m/Y') }}</small></h2>
        <p class="hero-figure">{{ $money($revenue) }}</p>
        @if($previous)
            <p class="hero-note">
                @include('admin.partials.delta', ['now' => $revenue, 'before' => $previous['revenue'], 'past' => 'Kỳ trước'])
                @if($previous['revenue'])<span>so với {{ $against }}</span>@endif
            </p>
            @if($previous['revenue'])
                @php($most = max($revenue, $previous['revenue']))
                <dl class="versus">
                    @foreach([['Kỳ này', $span($from, $to), $revenue, 'is-now'], ['Kỳ trước', $span($previous['from'], $previous['to']).($previous['partial'] ? ', tới '.$previous['to']->format('H:i') : ''), $previous['revenue'], '']] as [$label, $when, $value, $class])
                        <div class="{{ $class }}"><dt>{{ $label }} <small>{{ $when }}</small></dt><dd>{{ $money($value) }}</dd><i style="width: {{ round($value * 100 / $most, 1) }}%" aria-hidden="true"></i></div>
                    @endforeach
                </dl>
            @endif
        @endif
    </section>
    @include('admin.partials.figures', ['against' => $previous && $previous['count'] ? $against : null, 'figures' => [
        ['icon' => 'check', 'label' => 'Đơn hoàn thành', 'value' => number_format($count, 0, ',', '.')] + ($previous ? ['now' => $count, 'before' => $previous['count']] : []),
        ['icon' => 'cash', 'label' => 'Trung bình mỗi đơn', 'value' => $money($average)] + ($previous ? ['now' => $average, 'before' => $previous['average']] : []),
        ['icon' => 'receipt', 'label' => 'Đơn khách đặt', 'value' => number_format($placed, 0, ',', '.'), 'note' => $ratios['Đã hủy'] ? $ratios['Đã hủy'].' đơn hủy, '.\App\Support\SalesChart::percent($ratios['Đã hủy'], $placed) : 'Không có đơn hủy'],
    ]])
</div>

@if($revenue > 0 && $days > 1)
    <section class="panel card">
        @include('admin.partials.chart', [
            'id' => 'cot-ngay', 'chart' => $dayChart,
            'title' => $dayChart['weekly'] ? 'Doanh thu từng tuần' : 'Doanh thu từng ngày',
            'note' => 'Cao nhất: '.($dayChart['weekly'] ? 'tuần ' : '').$dayChart['peak']['name'].', '.$money($dayChart['peak']['value']),
        ])
    </section>
@endif
@if($revenue > 0)
    <div class="cards">
        <div @class(['cards-column', 'is-wide' => ! $longTop])>
            <section class="panel card">
                @include('admin.partials.chart', [
                    'id' => 'cot-gio', 'chart' => $hourChart, 'title' => 'Doanh thu theo giờ hoàn thành đơn',
                    'note' => 'Bán nhiều nhất từ '.$hourChart['busy']['from'].'h đến '.$hourChart['busy']['to'].'h, chiếm '.$hourChart['busy']['share'].'% doanh thu',
                ])
            </section>
            @if($longTop)@include('admin.partials.placed')@endif
        </div>
        @unless($longTop)@include('admin.partials.placed')@endunless
        @if($top->isNotEmpty())<section class="panel card">@include('admin.partials.top')</section>@endif
    </div>
@else
    @include('admin.partials.no-sales', ['title' => 'Chưa ghi nhận doanh thu trong khoảng này'])
    @include('admin.partials.placed')
@endif
@endsection
