<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['has_options' => (int) $this->boolean('has_options')]);
    }

    public function rules(): array
    {
        return [
            'category_id' => 'required|integer|exists:categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'price' => 'required|integer|min:0|max:9999999999',
            'sort_order' => 'nullable|integer|min:0|max:2147483647',
            'image' => 'nullable|image|max:2048',
            'is_featured' => 'boolean',
            'is_available' => 'boolean',
            'has_options' => 'boolean',
            'sizes' => 'exclude_unless:has_options,1|required|array|min:1',
            'sizes.*.code' => 'required|string|alpha_dash:ascii|max:8|distinct:ignore_case',
            'sizes.*.label' => 'required|string|max:255',
            'sizes.*.price' => 'required|integer|min:0|max:9999999999',
            'sizes.*.sort_order' => 'required|integer|min:0|max:4294967295',
        ];
    }

    public function attributes(): array
    {
        return [
            'category_id' => 'danh mục',
            'name' => 'tên sản phẩm',
            'description' => 'mô tả',
            'price' => 'giá',
            'sort_order' => 'thứ tự',
            'image' => 'ảnh',
            'is_featured' => 'nổi bật',
            'is_available' => 'còn hàng',
            'has_options' => 'cho chọn kích cỡ',
            'sizes' => 'kích cỡ',
            'sizes.*.code' => 'mã kích cỡ',
            'sizes.*.label' => 'tên kích cỡ',
            'sizes.*.price' => 'phụ thu',
            'sizes.*.sort_order' => 'thứ tự kích cỡ',
        ];
    }
}
