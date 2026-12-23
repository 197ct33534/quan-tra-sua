<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrderStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => 'required|in:confirmed,preparing,delivering,completed,cancelled',
            'cancel_reason' => 'required_if:status,cancelled|nullable|string|max:255',
            'expected_status' => 'nullable|string',
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'trạng thái',
            'cancel_reason' => 'lý do hủy',
            'expected_status' => 'trạng thái trước',
        ];
    }
}
