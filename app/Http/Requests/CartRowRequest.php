<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CartRowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'row_id' => 'required|string',
            'quantity' => [Rule::requiredIf($this->routeIs('cart.update')), 'integer', 'min:0', 'max:50'],
            'note' => 'nullable|string|max:200',
        ];
    }

    public function attributes(): array
    {
        return [
            'row_id' => 'dòng giỏ hàng',
            'quantity' => 'số lượng',
            'note' => 'ghi chú món',
        ];
    }
}
