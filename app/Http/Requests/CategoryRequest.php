<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:2147483647',
            'tone' => ['sometimes', 'required', Rule::in(array_keys(Category::TONES))],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'tên danh mục',
            'description' => 'mô tả',
            'sort_order' => 'thứ tự',
            'tone' => 'màu nền',
        ];
    }
}
