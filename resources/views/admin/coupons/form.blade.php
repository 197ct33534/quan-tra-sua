@extends('layouts.admin')

@section('title', 'Mã giảm giá')
@section('heading', $coupon->exists ? 'Sửa mã '.$coupon->code : 'Tạo mã giảm giá')

@section('content')
@php
    $uses = (int) $coupon->uses_count;
    $minimum = (int) $coupon->min_order_value;
    $state = $coupon->state();
    $sample = max(100000, $minimum);
    // Đơn nhỏ nhất dùng được mã. Mã giảm hết tiền của đơn này thì phải báo cho chủ quán biết.
    $smallest = max(1, $minimum, $cheapest);
    $days = fn ($at) => $at->format('H:i d/m/Y');
@endphp
<noscript><style>[data-js]{{ $coupon->exists ? '' : ', .coupon-preview' }} { display: none !important }</style></noscript>
<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}"
    data-coupon-form data-now="{{ now()->format('Y-m-d\TH:i') }}" data-uses="{{ $uses }}" data-cheapest="{{ $cheapest }}" data-taken="{{ $taken }}">
    @csrf
    @if($coupon->exists) @method('PUT') @endif
    <div class="coupon-layout">
        <aside class="coupon-preview" aria-label="Xem trước" data-state="{{ $state }}">
            <h2 class="text-base">Khách thấy trong giỏ hàng</h2>
            <div class="coupon-paper">
                <div class="coupon-ticket">
                    @include('admin.coupons._stub')
                    <div class="coupon-body">
                        <p @class(['coupon-code', 'is-blank' => ! $coupon->code]) data-p-code>{{ $coupon->code ?: 'GIAM20' }}</p>
                        <p class="line-clamp-2" data-p-words @unless($coupon->description) hidden @endunless>{{ $coupon->description }}</p>
                        <p data-p-need @if($coupon->description && $minimum === 0) hidden @endif>{{ $minimum > 0 ? 'Đơn từ '.number_format($minimum, 0, ',', '.').'đ' : 'Dùng cho mọi đơn' }}</p>
                        <span class="coupon-use" aria-hidden="true">Dùng</span>
                    </div>
                </div>
            </div>
            <div class="coupon-sample">
                <p data-p-hint @if($coupon->value) hidden @endif>Nhập mức giảm để xem khách trả bao nhiêu.</p>
                <p class="coupon-sum" data-p-sum @unless($coupon->value) hidden @endunless>
                    <span>Đơn <b data-p-before>@vnd($sample)</b></span><x-icon name="arrow" />
                    <span>Khách trả <b data-p-after>@vnd($sample - $coupon->amountOff($sample))</b></span>
                </p>
                <p class="coupon-free" data-p-free @unless($coupon->value && $coupon->amountOff($smallest) >= $smallest) hidden @endunless><x-icon name="alert" class="size-4 shrink-0" /><span>{{ $coupon->type === 'percent' ? 'Khách được miễn phí hết tiền món.' : 'Đơn từ '.$coupon->amountLabel().' trở xuống được miễn phí hết tiền món.' }}</span></p>
            </div>
            <ul class="coupon-terms">
                <li><x-icon name="receipt" /><span data-p-min>{{ $minimum > 0 ? 'Đơn từ '.number_format($minimum, 0, ',', '.').'đ tiền món' : 'Dùng được cho mọi đơn' }}</span></li>
                <li><x-icon name="user" /><span data-p-limit>{{ $coupon->usage_limit ? 'Tối đa '.number_format($coupon->usage_limit, 0, ',', '.').' lượt' : 'Không giới hạn lượt dùng' }}{{ $uses ? ', đã dùng '.number_format($uses, 0, ',', '.') : '' }}</span></li>
                <li><x-icon name="clock" /><span data-p-when>{{ $coupon->starts_at ? 'Từ '.$days($coupon->starts_at) : 'Chạy ngay khi lưu' }}, {{ $coupon->expires_at ? 'đến '.$days($coupon->expires_at) : 'không hết hạn' }}</span></li>
            </ul>
            <div class="coupon-verdict">
                @foreach(['running' => 'Khách dùng được ngay khi bạn lưu.', 'upcoming' => 'Tới giờ bắt đầu khách mới thấy mã.', 'expired' => 'Đã qua ngày kết thúc, khách không thấy mã.', 'used_up' => 'Đã hết lượt, khách không thấy mã.', 'off' => 'Mã đang tắt, khách không thấy.'] as $key => $text)
                    <p data-verdict="{{ $key }}" @if($key !== $state) hidden @endif>{{ $text }}</p>
                @endforeach
            </div>
        </aside>

        <div class="space-y-4">
            <section class="panel space-y-5 p-5">
                <h2 class="text-lg">Mã và lời giới thiệu</h2>
                <div>
                    <label class="label" for="code">Mã khách nhập</label>
                    <div class="flex gap-2">
                        <input type="text" name="code" id="code" value="{{ old('code', $coupon->code) }}" maxlength="50" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="GIAM20" required
                            class="field coupon-code-field" aria-describedby="code-help" @error('code') aria-invalid="true" @enderror>
                        <button type="button" class="btn btn-line shrink-0" data-suggest data-js>Gợi ý mã</button>
                    </div>
                    <div id="code-help">
                        @error('code')<p class="field-error">{{ $message }}</p>@enderror
                        <p class="hint">Chữ không dấu và số, viết liền.@if($uses) Đã có {{ number_format($uses, 0, ',', '.') }} đơn dùng mã này, đổi tên mã thì lượt dùng đếm lại từ đầu.@endif</p>
                    </div>
                </div>
                <x-input name="description" label="Lời giới thiệu" :value="$coupon->description" maxlength="255" placeholder="Mời bạn ly đầu tuần" hint="Bỏ trống cũng được, khách vẫn thấy mức giảm và điều kiện." />
            </section>

            <section class="panel space-y-5 p-5">
                <h2 class="text-lg">Mức giảm</h2>
                <fieldset>
                    <legend class="sr-only">Kiểu giảm</legend>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach(['percent' => ['%', 'Phần trăm', 'Đơn càng lớn giảm càng nhiều'], 'fixed' => ['đ', 'Số tiền', 'Đơn nào cũng bớt như nhau']] as $type => [$sign, $name, $note])
                            <label class="coupon-type">
                                <input type="radio" name="type" value="{{ $type }}" class="sr-only" required @checked(old('type', $coupon->type ?? 'percent') === $type)>
                                <i aria-hidden="true">{{ $sign }}</i><span><b>{{ $name }}</b><small>{{ $note }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('type')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>
                <div>
                    <label class="label" for="value"><span data-if="percent">Giảm bao nhiêu phần trăm</span><span data-if="fixed">Giảm bao nhiêu tiền</span></label>
                    <div class="coupon-value">
                        <div class="coupon-amount">
                            <input type="number" inputmode="numeric" name="value" id="value" value="{{ old('value', $coupon->value) }}" min="1" class="field" aria-describedby="value-help" placeholder="20" required @error('value') aria-invalid="true" @enderror>
                            <span aria-hidden="true" data-if="percent">%</span><span aria-hidden="true" data-if="fixed">đ</span>
                        </div>
                        @foreach(['percent' => [10 => '10%', 15 => '15%', 20 => '20%', 50 => '50%'], 'fixed' => [10000 => '10.000đ', 20000 => '20.000đ', 30000 => '30.000đ']] as $type => $quick)
                            <div class="coupon-quick" role="group" aria-label="Chọn nhanh mức giảm" data-if="{{ $type }}" data-js>
                                @foreach($quick as $set => $text)<button type="button" data-set="{{ $set }}" data-for="value">{{ $text }}</button>@endforeach
                            </div>
                        @endforeach
                    </div>
                    <div id="value-help">@error('value')<p class="field-error">{{ $message }}</p>@enderror</div>
                </div>
            </section>

            <section class="panel space-y-5 p-5">
                <h2 class="text-lg">Điều kiện</h2>
                <div class="coupon-pair">
                    @include('admin.coupons._amount', ['name' => 'min_order_value', 'label' => 'Đơn tối thiểu', 'unit' => 'đ', 'value' => $minimum, 'min' => 0, 'step' => 1000, 'required' => true,
                        'hint' => 'Tính trên tiền món, chưa gồm phí giao.', 'quick' => [0 => 'Mọi đơn', 50000 => '50.000đ', 100000 => '100.000đ', 150000 => '150.000đ']])
                    @include('admin.coupons._amount', ['name' => 'usage_limit', 'label' => 'Số lượt dùng', 'unit' => 'lượt', 'value' => $coupon->usage_limit, 'min' => 1, 'placeholder' => 'Không giới hạn',
                        'hint' => 'Tính chung cho mọi khách.', 'quick' => [20 => '20', 50 => '50', 100 => '100', '' => 'Không giới hạn']])
                </div>
            </section>

            <section class="panel space-y-5 p-5">
                <h2 class="text-lg">Thời gian</h2>
                <div class="coupon-quick" role="group" aria-label="Chọn nhanh thời gian" data-js>
                    @foreach(['0' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày', '' => 'Không hết hạn'] as $until => $text)<button type="button" data-until="{{ $until }}">{{ $text }}</button>@endforeach
                </div>
                <div>
                    <div class="coupon-pair">
                        @foreach(['starts_at' => ['Bắt đầu', 'Chạy ngay khi lưu', 'Để trống để chạy ngay.'], 'expires_at' => ['Kết thúc', 'Không hết hạn', 'Để trống nếu không hết hạn.']] as $name => [$label, $blank, $hint])
                            <div>
                                <label class="label" for="{{ $name }}">{{ $label }}</label>
                                <div class="coupon-date">
                                    <input type="datetime-local" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $coupon->$name?->format('Y-m-d\TH:i')) }}" class="field" aria-describedby="{{ $name }}-help" @error($name) aria-invalid="true" @enderror>
                                    <span aria-hidden="true" data-js>{{ $blank }}</span>
                                </div>
                                <div id="{{ $name }}-help">
                                    @error($name)<p class="field-error">{{ $message }}</p>@enderror
                                    <p class="sr-only">{{ $hint }}</p>
                                    <noscript><p class="hint" aria-hidden="true">{{ $hint }}</p></noscript>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="coupon-when" data-js><x-icon name="clock" /><span data-p-when></span></p>
                </div>
            </section>

            <section class="panel px-5 py-3">
                @include('admin.partials.toggle', ['name' => 'is_active', 'label' => 'Bật mã này', 'checked' => $coupon->is_active ?? true])
                <p class="hint mt-0">Tắt thì khách không thấy và không dùng được, dù mã còn hạn.</p>
            </section>
        </div>
    </div>
    <div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">Lưu mã</button><a href="{{ route('admin.coupons.index') }}" class="btn btn-line">Hủy</a></div>
</form>
@endsection
