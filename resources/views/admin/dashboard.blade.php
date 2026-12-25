@extends('layouts.admin')

@section('title', 'Tổng quan')
@section('heading', 'Tổng quan')

@section('actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-ink"><x-icon name="receipt" />{{ $openCount }} đơn cần xử lý</a>
@endsection

@section('content')
@php
    $delta = function (int $now, int $before): string {
        if ($before === 0) {
            return $now === 0 ? 'Hôm qua cũng chưa có' : 'Hôm qua giờ này chưa có';
        }
        $percent = (int) round(($now - $before) * 100 / $before);

        return $percent === 0 ? 'Bằng hôm qua cùng giờ' : ($percent > 0 ? 'Tăng ' : 'Giảm ').abs($percent).'% so với hôm qua cùng giờ';
    };
@endphp
@if($menuEmpty)
    <section class="panel mb-5 flex flex-wrap items-center gap-x-6 gap-y-3 p-5">
        <div class="min-w-0 grow basis-64"><h2 class="text-lg">Quán chưa có món nào</h2><p class="mt-1">Bạn chọn ngành, xem trước rồi sửa giá. Danh mục, món và lựa chọn được tạo một lần.</p></div>
        <a href="{{ route('admin.menu-templates.index') }}" class="btn btn-go">Dùng mẫu theo ngành</a>
    </section>
@endif
<section class="daily-summary @container rounded-xl bg-taro p-5 lg:p-7">
    <p class="font-semibold">Doanh thu hôm nay, tính đến {{ now()->format('H:i') }}</p>
    <p class="revenue mt-1 font-display font-extrabold tracking-tight">@vnd($today['revenue'])</p>
    <p class="mt-2">{{ $delta($today['revenue'], $yesterday['revenue']) }}</p>
    <dl class="mt-6 grid gap-x-8 gap-y-4 border-t-[1.5px] border-dashed border-ink pt-5 sm:grid-cols-3">
        @foreach([['Đơn khách đặt', $placedToday, $placedYesterday, false], ['Đơn hoàn thành', $today['count'], $yesterday['count'], false], ['Trung bình mỗi đơn', $today['average'], $yesterday['average'], true]] as [$label, $value, $before, $isMoney])
            <div><dt class="font-medium">{{ $label }}</dt><dd class="money text-3xl font-bold">@if($isMoney)@vnd($value)@else{{ $value }}@endif</dd><dd class="text-sm">{{ $delta($value, $before) }}</dd></div>
        @endforeach
    </dl>
</section>

<div class="mt-5 grid gap-5 xl:grid-cols-[1.6fr_1fr]">
    <section class="panel p-5">@include('admin.partials.chart', ['title' => 'Doanh thu 7 ngày', 'data' => $daily, 'unit' => 'Ngày', 'label' => fn ($day) => \Illuminate\Support\Carbon::parse($day)->format('d/m')])</section>
    <section class="panel p-5">@include('admin.partials.top', ['limit' => 6])</section>
</div>

<section class="panel mt-5">
    <div class="flex flex-wrap items-center justify-between gap-3 p-5 pb-2">
        <h2 class="font-display text-lg font-bold tracking-normal">{{ $openCount }} đơn cần xử lý</h2>
        <a href="{{ route('admin.orders.index') }}" class="link py-2">Mở bàn đơn</a>
    </div>
    <ul class="px-5 pb-3">
        @forelse($recentOrders as $order)
            <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line py-3">
                <a href="{{ route('admin.orders.show', $order) }}" class="link inline-flex min-h-11 items-center">{{ $order->order_code }}</a>
                <span>{{ $order->customer_name }}</span>
                @include('admin.partials.status-pill')
                <span class="text-ink-soft">{{ $order->created_at->format('H:i d/m') }}</span>
                <b class="money ml-auto">@vnd($order->total)</b>
            </li>
        @empty
            <li class="border-t border-line py-6">Không còn đơn nào chờ.</li>
        @endforelse
    </ul>
</section>
@endsection
