{{-- Cuống phiếu. `--len` là số ký tự của mức giảm, CSS dựa vào đó để chữ to hết cỡ mà không tràn. Chưa có mức giảm thì hiện số ví dụ, vẽ mờ. --}}
@php($label = $coupon->value ? $coupon->amountShort() : '20%')
<p @class(['coupon-stub', 'is-blank' => ! $coupon->value]) style="--len: {{ mb_strlen($label) }}" data-p-stub>
    <span>Giảm</span> <b><span data-p-number>{{ rtrim($label, '%đ') }}</span><small data-p-unit>{{ str_ends_with($label, 'K') ? '' : mb_substr($label, -1) }}</small></b>
</p>
