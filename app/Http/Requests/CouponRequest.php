<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => strtoupper($this->code)]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:50', Rule::unique('coupons')->ignore($this->route('coupon'))],
            'type' => 'required|in:percent,fixed',
            'value' => ['required', 'integer', 'min:1', $this->type === 'percent' ? 'max:100' : 'max:9999999999'],
            'min_order_value' => 'required|integer|min:0|max:9999999999',
            'starts_at' => 'nullable|date',
            'expires_at' => ['nullable', 'date', Rule::when($this->filled('starts_at'), 'after:starts_at')],
            'usage_limit' => 'nullable|integer|min:1|max:4294967295',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'mã giảm giá',
            'type' => 'loại',
            'value' => 'giá trị',
            'min_order_value' => 'đơn tối thiểu',
            'starts_at' => 'ngày bắt đầu',
            'expires_at' => 'ngày hết hạn',
            'usage_limit' => 'giới hạn lượt dùng',
            'description' => 'mô tả',
            'is_active' => 'hoạt động',
        ];
    }
}
