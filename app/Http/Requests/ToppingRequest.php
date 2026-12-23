<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ToppingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'price' => 'required|integer|min:0|max:9999999999',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'tên topping',
            'price' => 'giá',
        ];
    }
}
