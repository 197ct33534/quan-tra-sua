<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;

class CartItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // PHP cắt phần đuôi của form dài hơn max_input_vars mà không báo. `form_end` nằm cuối form trang món nên mất trước tiên.
        // Không giữ lại dữ liệu đã gửi: điền lại form bằng dữ liệu thiếu thì lần sau khách đặt thiếu lựa chọn mà không biết.
        if (! $this->filled('form_end') && ! $this->filled('defaults')) {
            $message = 'Trang chưa gửi đủ lựa chọn. Bạn tải lại trang rồi chọn lại giúp quán nhé.';

            throw new HttpResponseException($this->expectsJson() ? response()->json(compact('message'), 422) : back()->with('error', $message));
        }

        // Chọn một gửi options[nhóm], chọn nhiều gửi options[nhóm][]. Id lựa chọn là đủ, server tự biết nó thuộc nhóm nào.
        if (is_array($options = $this->input('options'))) {
            $this->merge(['options' => array_values(array_filter(Arr::flatten($options, 1), filled(...)))]);
        }
    }

    public function rules(): array
    {
        return [
            'product_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:50',
            'row_id' => 'nullable|string|size:32',
            'options' => 'nullable|array|max:1000',
            'options.*' => 'integer|distinct',
            'defaults' => 'nullable|string|size:64',
        ];
    }

    public function attributes(): array
    {
        return [
            'product_id' => 'món',
            'quantity' => 'số lượng',
            'row_id' => 'dòng giỏ hàng',
            'options' => 'lựa chọn',
            'options.*' => 'lựa chọn',
            'defaults' => 'lựa chọn mặc định',
        ];
    }
}
