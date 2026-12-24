@extends('layouts.admin')

@section('title', 'Báo cáo')
@section('heading', 'Báo cáo')

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <nav class="flex gap-1 max-sm:w-full max-sm:[&>.btn]:flex-1 max-sm:[&>.btn]:px-1" aria-label="Khoảng thời gian">
        @foreach(['today' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày'] as $key => $label)
            @php($on = (string) request('range', request()->filled('from') ? 'custom' : 'today') === (string) $key)
            <a href="{{ route('admin.reports.index', ['range' => $key]) }}" @if($on) aria-current="page" @endif class="btn {{ $on ? 'btn-ink' : 'btn-line' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <form method="GET" class="grid w-full grid-cols-2 items-end gap-2 sm:flex sm:w-auto sm:flex-wrap max-sm:[&_.field]:px-1 max-sm:[&_.btn]:px-1">
        <input type="hidden" name="range" value="custom">
        <label><span class="block text-sm font-medium">Từ ngày</span><input type="date" name="from" value="{{ $from->toDateString() }}" class="field" required></label>
        <label><span class="block text-sm font-medium">Đến ngày</span><input type="date" name="to" value="{{ $to->toDateString() }}" class="field" required></label>
        <button class="btn btn-ink">Xem</button>
        <button name="csv" value="1" class="btn btn-line"><x-icon name="download" />Xuất CSV</button>
    </form>
</div>

<section class="@container mt-5 rounded-xl bg-taro p-5 lg:p-7">
    <p class="font-semibold">Doanh thu {{ $from->isSameDay($to) ? 'ngày '.$from->format('d/m/Y') : 'từ '.$from->format('d/m').' đến '.$to->format('d/m/Y') }}</p>
    <p class="revenue mt-1 font-display font-extrabold tracking-tight">@vnd($revenue)</p>
    <p class="mt-2">{{ $count }} đơn hoàn thành, trung bình <span class="money">@vnd($average)</span> mỗi đơn</p>
</section>

<div class="mt-5 grid gap-5 xl:grid-cols-2">
    @if(count($daily) > 1)
        <section class="panel p-5">@include('admin.partials.chart', ['title' => 'Theo ngày', 'data' => $daily, 'unit' => 'Ngày', 'label' => fn ($day) => \Illuminate\Support\Carbon::parse($day)->format('d/m')])</section>
    @endif
    <section class="panel p-5">@include('admin.partials.chart', ['title' => 'Theo giờ hoàn thành', 'data' => $hourly, 'unit' => 'Giờ', 'label' => fn ($hour) => $hour.'h'])</section>
    <section class="panel p-5">@include('admin.partials.top')</section>
    <section class="panel p-5">
        <h2 class="font-display text-lg font-bold tracking-normal">{{ $placed }} đơn khách đặt trong kỳ</h2>
        <dl class="mt-3">
            @foreach($ratios as $label => $qty)
                <div class="flex items-baseline justify-between gap-3 border-t border-line py-3"><dt>{{ ['COD' => 'Tiền mặt', 'Tại quán' => 'Nhận tại quán'][$label] ?? $label }}</dt><dd class="money"><b>{{ $qty }}</b> đơn, {{ $placed ? round(100 * $qty / $placed, 2).'%' : '—' }}</dd></div>
            @endforeach
        </dl>
    </section>
</div>
@endsection
