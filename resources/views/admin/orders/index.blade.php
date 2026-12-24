@extends('layouts.admin')

@section('title', 'Đơn hàng')
@section('heading', $list ? 'Danh sách đơn' : 'Bàn đơn')

@section('actions')
    <a href="{{ $list ? route('admin.orders.index') : route('admin.orders.index', ['view' => 'list']) }}" class="btn btn-line">{{ $list ? 'Bàn đơn' : 'Danh sách đơn' }}</a>
    <button type="button" id="bell-toggle" class="btn btn-line"><x-icon name="bell" /><span><span class="sm:hidden" aria-hidden="true">Bật chuông</span><span class="max-sm:sr-only">Bật chuông thông báo</span></span></button>
@endsection

@section('content')
<div id="order-desk" data-version="{{ $version }}" data-latest-id="{{ $latestId }}" data-check-url="{{ route('admin.orders.check') }}">
    @if($list)
        <form action="{{ route('admin.orders.index') }}" method="GET" class="mb-4 grid grid-cols-1 items-end gap-2 sm:grid-cols-2 md:grid-cols-[minmax(0,1fr)_13rem_11rem_auto]">
            <input type="hidden" name="view" value="list">
            <label><span class="block text-sm font-medium">Mã đơn, tên hoặc số điện thoại</span><input type="search" name="q" value="{{ request('q') }}" class="field"></label>
            <label><span class="block text-sm font-medium">Trạng thái</span><select name="status" class="field"><option value="">Tất cả</option>@foreach($statuses as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label><span class="block text-sm font-medium">Ngày đặt</span><input type="date" name="date" value="{{ request('date') }}" class="field"></label>
            <button class="btn btn-ink">Lọc</button>
        </form>
    @endif
    <div id="orders-board">@include('admin.orders._board')</div>
</div>
@endsection
