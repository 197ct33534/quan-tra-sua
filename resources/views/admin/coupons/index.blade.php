@extends('layouts.admin')

@section('title', 'Mã giảm giá')
@section('heading', 'Mã giảm giá')

@if($coupons->total() > 0)
@section('actions')
    <a href="{{ route('admin.coupons.create') }}" class="btn btn-ink"><x-icon name="plus" />Tạo mã</a>
@endsection
@endif

@section('content')
@php
    $states = [
        'running' => ['Đang chạy', 'check'], 'upcoming' => ['Chưa tới ngày', 'clock'], 'expired' => ['Đã hết hạn', 'x'],
        'used_up' => ['Đã hết lượt', 'x'], 'off' => ['Đang tắt', 'power'],
    ];
    $count = fn ($number) => number_format((int) $number, 0, ',', '.');
    $away = fn ($at) => $at->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'skip' => ['year', 'month', 'week'], 'parts' => 1]);
    $groups = $coupons->groupBy(fn ($coupon) => match ($coupon->state()) {
        'running' => 'Đang chạy', 'upcoming' => 'Sắp chạy', default => 'Đã nghỉ',
    });
@endphp
@forelse($groups as $title => $items)
    <section class="coupon-group">
        <h2 class="text-lg">{{ $title }}</h2>
        <ul class="coupon-list">
            @foreach($items as $coupon)
                @php
                    $state = $coupon->state();
                    $left = $coupon->usage_limit ? max(0, $coupon->usage_limit - $coupon->uses_count) : null;
                    $scarce = $state === 'running' && $left !== null && $left <= max(1, $coupon->usage_limit * .2);
                    $soon = $state === 'running' && $coupon->expires_at?->lt(now()->addDays(3));
                @endphp
                <li class="coupon-paper" data-state="{{ $state }}">
                    <article class="coupon-ticket">
                        @include('admin.coupons._stub')
                        <div class="coupon-body">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <h3 class="coupon-code">{{ $coupon->code }}</h3>
                                <span class="coupon-state"><x-icon :name="$states[$state][1]" class="size-4 shrink-0" />{{ $states[$state][0] }}</span>
                            </div>
                            @if($coupon->description)<p class="line-clamp-3">{{ $coupon->description }}</p>@endif
                            <p class="text-ink-soft">{{ $coupon->min_order_value > 0 ? 'Đơn từ '.$count($coupon->min_order_value).'đ' : 'Mọi đơn' }}</p>
                            <dl class="coupon-facts">
                                <div>
                                    <dt>Lượt dùng</dt>
                                    <dd @class(['is-low' => $scarce])><b>{{ $count($coupon->uses_count) }}</b>{{ $coupon->usage_limit ? '/'.$count($coupon->usage_limit) : '' }}@if($scarce) <span>còn {{ $count($left) }} lượt</span>@endif</dd>
                                    @if($coupon->usage_limit)<dd class="coupon-meter" aria-hidden="true">@if($coupon->uses_count)<i style="width: {{ min(100, round($coupon->uses_count / $coupon->usage_limit * 100)) }}%"></i>@endif</dd>@endif
                                    <dd>{{ $coupon->uses_count ? 'Đã giảm '.$count($coupon->uses_sum_discount).'đ' : 'Chưa ai dùng' }}</dd>
                                </div>
                                <div>
                                    @if($state === 'upcoming')
                                        <dt>Bắt đầu sau</dt><dd><b>{{ $away($coupon->starts_at) }}</b></dd><dd>{{ $coupon->starts_at->format('H:i d/m/Y') }}</dd>
                                    @elseif(! $coupon->expires_at)
                                        <dt>Thời gian</dt><dd><b>Không hết hạn</b></dd>
                                    @elseif($coupon->expires_at->isFuture())
                                        <dt>Thời gian</dt><dd @class(['is-low' => $soon])><b>Còn {{ $away($coupon->expires_at) }}</b></dd><dd>{{ $coupon->expires_at->format('H:i d/m/Y') }}</dd>
                                    @else
                                        <dt>Đã kết thúc</dt><dd><b>{{ $away($coupon->expires_at) }} trước</b></dd><dd>{{ $coupon->expires_at->format('H:i d/m/Y') }}</dd>
                                    @endif
                                </div>
                            </dl>
                            <div class="coupon-actions">
                                <a href="{{ route('admin.coupons.edit', $coupon) }}" class="btn btn-line" aria-label="Sửa mã {{ $coupon->code }}"><x-icon name="edit" />Sửa</a>
                                <form action="{{ route('admin.coupons.toggle', $coupon) }}" method="POST">@csrf<button class="btn btn-line" aria-label="{{ $coupon->is_active ? 'Tắt' : 'Bật' }} mã {{ $coupon->code }}"><x-icon name="power" />{{ $coupon->is_active ? 'Tắt' : 'Bật' }}</button></form>
                                <form action="{{ route('admin.coupons.destroy', $coupon) }}" method="POST" data-confirm="Xóa mã {{ $coupon->code }}?">@csrf @method('DELETE')<button class="btn" aria-label="Xóa mã {{ $coupon->code }}"><x-icon name="trash" />Xóa</button></form>
                            </div>
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
    </section>
@empty
    @if($coupons->total() > 0)
        <p class="panel p-8 text-center">Trang này không còn mã nào. <a href="{{ route('admin.coupons.index') }}" class="link">Về trang đầu</a></p>
    @else
        <div class="coupon-empty">
            <div class="coupon-paper" aria-hidden="true"><div class="coupon-ticket"><p class="coupon-stub" style="--len: 3"><span>Giảm</span> <b>20<small>%</small></b></p><div class="coupon-body"><i></i><i></i></div></div></div>
            <h2 class="text-xl">Chưa có mã nào</h2>
            <p class="text-ink-soft">Tạo mã đầu tiên, khách sẽ thấy ngay trong giỏ hàng của họ.</p>
            <a href="{{ route('admin.coupons.create') }}" class="btn btn-go"><x-icon name="plus" />Tạo mã đầu tiên</a>
        </div>
    @endif
@endforelse
<div class="mt-4">{{ $coupons->links() }}</div>
@endsection
