@extends('layouts.admin')

@section('title', 'Cài đặt quán')
@section('heading', 'Cài đặt quán')

@section('content')
<nav class="settings-jump" aria-label="Mục cài đặt">
    <a href="#receiving">Nhận đơn</a><a href="#store-info">Thông tin quán</a>
    <a href="#payment">VietQR</a><a href="#design">Giao diện</a>
</nav>

<form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-4xl space-y-5">
    @csrf @method('PUT')
    <section class="panel space-y-5 p-5">
        <h2 class="text-xl" id="receiving">Nhận đơn</h2>
        <p class="text-sm text-ink-soft" id="mode-help" aria-live="polite"></p>
        <div class="grid gap-5 sm:grid-cols-3">
            <div><label class="label" for="mode">Trạng thái</label><select name="mode" id="mode" aria-describedby="mode-help" class="field">@foreach(['auto' => 'Theo giờ mở cửa', 'always' => 'Luôn nhận đơn', 'paused' => 'Tạm ngưng'] as $value => $label)<option value="{{ $value }}" @selected(old('mode', $shop['mode']) === $value)>{{ $label }}</option>@endforeach</select>@error('mode')<p class="field-error">{{ $message }}</p>@enderror</div>
            <x-input name="opens_at" label="Mở cửa" type="time" :value="$shop['opens_at']" required />
            <x-input name="closes_at" label="Đóng cửa" type="time" :value="$shop['closes_at']" required />
            <x-input name="shipping_fee" label="Phí giao (đ)" type="number" min="0" step="1000" :value="$shop['shipping_fee']" required />
            <x-input name="free_shipping_from" label="Miễn phí giao từ (đ)" type="number" min="0" step="1000" :value="$shop['free_shipping_from']" required />
        </div>
    </section>
    <section class="panel space-y-5 p-5">
        <h2 class="text-xl" id="store-info">Thông tin quán</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-input name="name" label="Tên quán" :value="$shop['name']" required />
            <x-input name="slogan" label="Câu giới thiệu" :value="$shop['slogan']" />
            <x-input name="phone" label="Số điện thoại" type="tel" :value="$shop['phone']" required />
            <x-input name="address" label="Địa chỉ" :value="$shop['address']" />
            <x-input name="facebook" label="Link Facebook" type="url" :value="$shop['facebook']" placeholder="https://" />
            <x-input name="instagram" label="Link Instagram" type="url" :value="$shop['instagram']" placeholder="https://" />
            <x-input name="zalo" label="Link Zalo" type="url" :value="$shop['zalo']" placeholder="https://" />
        </div>
    </section>
    <section class="panel space-y-5 p-5">
        <h2 class="text-xl" id="payment">Tài khoản nhận chuyển khoản</h2>
        <p>Dùng để tạo mã VietQR cho từng đơn. Để trống cả ba ô nếu quán chưa nhận chuyển khoản.</p>
        <div class="grid gap-5 sm:grid-cols-3">
            <x-input name="bank_id" label="Ngân hàng" :value="$shop['bank_id']" list="banks" hint="Chọn trong danh sách hoặc nhập mã BIN." />
            <x-input name="account_no" label="Số tài khoản" :value="$shop['account_no']" inputmode="numeric" />
            <x-input name="account_name" label="Tên chủ tài khoản" :value="$shop['account_name']" />
        </div>
        <datalist id="banks">@foreach(['970436' => 'Vietcombank', '970415' => 'VietinBank', '970418' => 'BIDV', '970405' => 'Agribank', '970407' => 'Techcombank', '970422' => 'MB Bank', '970416' => 'ACB', '970432' => 'VPBank', '970423' => 'TPBank', '970403' => 'Sacombank', '970441' => 'VIB'] as $bin => $bank)<option value="{{ $bin }}">{{ $bank }}</option>@endforeach</datalist>
    </section>
    <div class="save-actions"><button class="btn btn-go">Lưu cài đặt</button></div>
</form>
<form method="POST" action="{{ route('admin.settings.theme') }}" id="design" class="mt-6 max-w-4xl" @if(session('theme_published')) data-theme-published @endif>
    @csrf @method('PUT')
    <section class="panel space-y-5 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-3"><h2 class="text-xl">Giao diện trang bán hàng</h2><a href="{{ route('themes.index') }}" class="link">Xem thử từng giao diện</a></div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(config('themes') as $key => $theme)
                <label class="flex cursor-pointer gap-3 rounded-lg border-[1.5px] border-line p-3 has-checked:border-ink has-checked:bg-mist">
                    <input type="radio" name="theme" value="{{ $key }}" class="mt-1 size-4 shrink-0 accent-ink" @checked(old('theme', $shop['theme']) === $key)>
                    <span class="min-w-0"><b class="block">{{ $theme['name'] }}</b><span class="my-1.5 flex gap-1" aria-hidden="true">@foreach($theme['swatches'] as $color)<i class="size-5 rounded border border-line" style="background: {{ $color }}"></i>@endforeach</span><span class="block text-sm text-ink-soft">{{ $theme['summary'] }}</span></span>
                </label>
            @endforeach
        </div>
        @error('theme')<p class="field-error">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p>Khách đang thấy <strong>{{ config('themes')[$shop['theme']]['name'] ?? config('themes.tem.name') }}</strong>.</p>
            <button class="btn btn-go">Áp dụng giao diện</button>
        </div>
    </section>
</form>
@endsection
