<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AvailabilityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'active' => [Rule::requiredIf($this->routeIs('admin.toppings.availability')), 'boolean'],
            'available' => [Rule::requiredIf($this->routeIs('admin.products.availability')), 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'active' => 'trạng thái topping',
            'available' => 'trạng thái sản phẩm',
        ];
    }
}
