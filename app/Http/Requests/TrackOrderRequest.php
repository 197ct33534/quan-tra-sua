<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TrackOrderRequest extends FormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            'order_code' => 'required|string|max:32',
            'phone' => 'required|string|regex:/^0[0-9]{9}$/D',
            'expected_status' => 'nullable|string',
        ];
    }

    public function attributes(): array
    {
        return [
            'order_code' => 'mã đơn hàng',
            'phone' => 'số điện thoại',
            'expected_status' => 'trạng thái trước',
        ];
    }
}
