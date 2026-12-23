<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrderFilterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => 'nullable|in:pending,confirmed,preparing,delivering,completed,cancelled',
            'q' => 'nullable|string|max:255',
            'date' => 'nullable|date_format:Y-m-d',
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'trạng thái',
            'q' => 'từ khóa',
            'date' => 'ngày đặt',
        ];
    }
}
