<?php

namespace App\Http\Requests;

use App\Models\OrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CartItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:50',
            'size' => 'nullable|string|max:8',
            'row_id' => 'nullable|string|size:32',
            'toppings' => 'nullable|array',
            'toppings.*' => 'integer|distinct',
            'sugar' => ['nullable', Rule::in(OrderItem::SUGAR_LEVELS)],
            'ice' => ['nullable', Rule::in(OrderItem::ICE_LEVELS)],
            'spice' => ['nullable', Rule::in(array_keys(OrderItem::SPICE_LEVELS))],
        ];
    }

    public function attributes(): array
    {
        return [
            'product_id' => 'món',
            'quantity' => 'số lượng',
            'size' => 'kích cỡ',
            'row_id' => 'dòng giỏ hàng',
            'toppings' => 'topping',
            'toppings.*' => 'topping',
            'sugar' => 'mức đường',
            'ice' => 'mức đá',
            'spice' => 'mức cay',
        ];
    }
}
