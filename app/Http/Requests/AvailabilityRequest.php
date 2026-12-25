<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
{
    public function rules(): array
    {
        return ['available' => 'required|boolean'];
    }

    public function attributes(): array
    {
        return ['available' => 'trạng thái còn hàng'];
    }
}
