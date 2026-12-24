@extends('layouts.admin')

@section('title', 'Mã giảm giá')
@section('heading', $coupon->exists ? 'Sửa mã '.$coupon->code : 'Tạo mã giảm giá')

@section('content')
<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}">
    @csrf
    @if($coupon->exists) @method('PUT') @endif
    <div class="panel max-w-3xl space-y-5 p-5">
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <x-input name="code" label="Mã khách nhập" :value="$coupon->code" maxlength="50" autocapitalize="characters" required />
            <x-input name="description" label="Mô tả cho khách" :value="$coupon->description" />
            <div><label class="label" for="type">Kiểu giảm</label><select name="type" id="type" data-coupon-type class="field"><option value="percent">Theo phần trăm</option><option value="fixed" @selected(old('type', $coupon->type) === 'fixed')>Số tiền cố định</option></select>@error('type')<p class="field-error">{{ $message }}</p>@enderror</div>
            <x-input name="value" label="Mức giảm" inputmode="numeric" type="number" min="1" :value="$coupon->value" hint="Phần trăm từ 1 đến 100, hoặc số tiền tính bằng đồng." required />
            <x-input name="min_order_value" label="Đơn tối thiểu (đ)" type="number" min="0" step="1000" :value="$coupon->min_order_value ?? 0" required />
            <x-input name="usage_limit" label="Số lượt dùng tối đa" type="number" min="1" :value="$coupon->usage_limit" hint="Để trống nếu không giới hạn." />
            <x-input name="starts_at" label="Bắt đầu" type="datetime-local" :value="$coupon->starts_at?->format('Y-m-d\TH:i')" hint="Để trống để chạy ngay." />
            <x-input name="expires_at" label="Kết thúc" type="datetime-local" :value="$coupon->expires_at?->format('Y-m-d\TH:i')" hint="Để trống nếu không hết hạn." />
        </div>
        @include('admin.partials.toggle', ['name' => 'is_active', 'label' => 'Bật mã này', 'checked' => $coupon->is_active ?? true])
    </div>
    <div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">Lưu mã</button><a href="{{ route('admin.coupons.index') }}" class="btn btn-line">Hủy</a></div>
</form>
@endsection
