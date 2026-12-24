@extends('layouts.admin')

@section('title', 'Mã giảm giá')
@section('heading', 'Mã giảm giá')

@section('actions')
    <a href="{{ route('admin.coupons.create') }}" class="btn btn-ink"><x-icon name="plus" />Tạo mã</a>
@endsection

@section('content')
<ul class="grid gap-4 lg:grid-cols-2">
    @forelse($coupons as $coupon)
        @php($state = match (true) {
            ! $coupon->is_active => 'Đang tắt',
            $coupon->starts_at?->isFuture() => 'Chưa tới ngày',
            $coupon->expires_at?->isPast() => 'Đã hết hạn',
            $coupon->usage_limit !== null && $coupon->uses_count >= $coupon->usage_limit => 'Đã hết lượt',
            default => 'Đang chạy',
        })
        <li class="panel flex flex-col p-5">
            <div class="flex flex-wrap items-center gap-3"><h2 class="text-2xl">{{ $coupon->code }}</h2><span class="rounded px-2 py-0.5 text-sm font-semibold {{ $state === 'Đang chạy' ? 'bg-matcha' : 'bg-line' }}">{{ $state }}</span></div>
            @if($coupon->description)<p class="mt-1">{{ $coupon->description }}</p>@endif
            <p class="mt-2">Giảm <b>@if($coupon->type === 'percent'){{ $coupon->value }}%@else @vnd($coupon->value)@endif</b>{{ $coupon->min_order_value > 0 ? ' cho đơn từ '.number_format($coupon->min_order_value, 0, ',', '.').'đ' : ' cho mọi đơn' }}</p>
            <p class="text-ink-soft">{{ $coupon->starts_at ? 'Từ '.$coupon->starts_at->format('H:i d/m/Y') : 'Áp dụng ngay' }}, {{ $coupon->expires_at ? 'đến '.$coupon->expires_at->format('H:i d/m/Y') : 'không hết hạn' }}</p>
            <p class="text-ink-soft">Đã dùng {{ $coupon->uses_count }}{{ $coupon->usage_limit ? '/'.$coupon->usage_limit : '' }} lượt</p>
            <div class="entry-actions mt-auto flex flex-wrap gap-x-5 pt-3">
                <a href="{{ route('admin.coupons.edit', $coupon) }}" class="link py-2" aria-label="Sửa mã {{ $coupon->code }}">Sửa</a>
                <form action="{{ route('admin.coupons.toggle', $coupon) }}" method="POST">@csrf<button class="link py-2" aria-label="{{ $coupon->is_active ? 'Tắt' : 'Bật' }} mã {{ $coupon->code }}">{{ $coupon->is_active ? 'Tắt' : 'Bật' }}</button></form>
                <form action="{{ route('admin.coupons.destroy', $coupon) }}" method="POST" data-confirm="Xóa mã {{ $coupon->code }}?">@csrf @method('DELETE')<button class="link py-2" aria-label="Xóa mã {{ $coupon->code }}">Xóa</button></form>
            </div>
        </li>
    @empty
        <li class="panel p-8 text-center lg:col-span-2">Chưa có mã nào.</li>
    @endforelse
</ul>
<div class="mt-4">{{ $coupons->links() }}</div>
@endsection
