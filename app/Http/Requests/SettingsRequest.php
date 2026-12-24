<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        $theme = ['required', 'string', Rule::in(array_keys(config('themes')))];
        if ($this->routeIs('admin.settings.theme')) {
            return ['theme' => $theme];
        }

        return [
            'theme' => ['sometimes', ...$theme],
            'name' => 'required|string|max:255',
            'phone' => 'required|string|regex:/^0[0-9]{9}$/D',
            'address' => 'nullable|string|max:255',
            'slogan' => 'nullable|string|max:255',
            'opens_at' => 'required|date_format:H:i',
            'closes_at' => 'required|date_format:H:i|different:opens_at',
            'mode' => 'required|in:auto,always,paused',
            'shipping_fee' => 'required|integer|min:0|max:9999999999',
            'free_shipping_from' => 'required|integer|min:0|max:9999999999',
            'bank_id' => 'nullable|alpha_dash:ascii|max:30',
            'account_no' => 'nullable|alpha_num:ascii|max:50',
            'account_name' => 'nullable|string|max:255',
            'facebook' => 'nullable|url:http,https|max:500',
            'instagram' => 'nullable|url:http,https|max:500',
            'zalo' => 'nullable|url:http,https|max:500',
        ];
    }

    public function attributes(): array
    {
        return [
            'theme' => 'giao diện',
            'name' => 'tên quán',
            'phone' => 'số điện thoại',
            'address' => 'địa chỉ',
            'slogan' => 'khẩu hiệu',
            'opens_at' => 'giờ mở cửa',
            'closes_at' => 'giờ đóng cửa',
            'mode' => 'nhận đơn',
            'shipping_fee' => 'phí giao hàng',
            'free_shipping_from' => 'ngưỡng miễn phí giao hàng',
            'bank_id' => 'mã ngân hàng',
            'account_no' => 'số tài khoản',
            'account_name' => 'chủ tài khoản',
            'facebook' => 'Facebook',
            'instagram' => 'Instagram',
            'zalo' => 'Zalo',
        ];
    }
}
