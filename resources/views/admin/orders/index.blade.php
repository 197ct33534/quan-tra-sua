@extends('layouts.admin')

@section('title', 'Đơn hàng')
@section('heading', $list ? 'Danh sách đơn' : 'Bàn đơn')

@section('actions')
    <a href="{{ $list ? route('admin.orders.index') : route('admin.orders.index', ['view' => 'list']) }}" class="btn btn-line">{{ $list ? 'Bàn đơn' : 'Danh sách đơn' }}</a>
    <button type="button" id="bell-toggle" aria-pressed="false" class="btn btn-line"><x-icon name="bell" /><span><span class="sm:hidden" aria-hidden="true">Bật chuông</span><span class="max-sm:sr-only">Bật chuông thông báo</span></span></button>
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
        @if(request()->anyFilled(['q','date','status']))
            <a href="{{ route('admin.orders.index', ['view'=>'list']) }}" class="link inline-block mb-4">Xóa bộ lọc</a>
        @endif
    @else
        <div class="desk-tools" hidden>
            <input type="search" class="field" aria-label="Tìm đơn đang xử lý" placeholder="Tìm theo mã đơn, tên, điện thoại…" data-find-order>
            <select class="field" aria-label="Cách nhận món" data-method>
                <option value="">Mọi cách nhận</option>
                <option value="takeaway">Nhận tại quán</option>
                <option value="delivery">Giao hàng</option>
            </select>
            <select class="field" aria-label="Lọc bước xử lý" data-stage>
                <option value="">Mọi trạng thái</option>
                @foreach($columns as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
            <button class="btn btn-line" type="button" data-reset-desk disabled>Xóa lọc</button>
        </div>
        <p data-results role="status" class="text-sm mb-3" hidden></p>
    @endif
    <p id="desk-warning" class="notice notice-bad mb-3" role="alert" hidden>Chưa cập nhật được đơn mới. Đang thử lại. <a class="link" href="{{ request()->fullUrl() }}">Tải lại</a></p>
    <div id="orders-board">@include('admin.orders._board')</div>
</div>
@endsection
