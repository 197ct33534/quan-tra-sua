<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaymentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'paid' => 'required|boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'paid' => 'đã thanh toán',
        ];
    }
}
