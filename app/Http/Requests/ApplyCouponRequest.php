<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApplyCouponRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => 'required|string|max:50',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'mã giảm giá',
        ];
    }
}
