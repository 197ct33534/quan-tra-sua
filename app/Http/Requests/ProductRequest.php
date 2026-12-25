<?php

namespace App\Http\Requests;

use App\Models\OptionGroup;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    use ChecksOptionGroups;

    public const GROUP_GONE = 'Có nhóm lựa chọn vừa bị xóa. Bạn xem lại các nhóm đang chọn nhé.';

    private function product(): ?Product
    {
        return $this->route('product');
    }

    private function formPage(): string
    {
        return $this->product() ? route('admin.products.edit', $this->product()) : route('admin.products.create');
    }

    private function subject(): string
    {
        return 'Món này';
    }

    protected function prepareForValidation(): void
    {
        $this->assertComplete();
        if ($this->product()) {
            $this->assertFresh($this->product()->formVersion());
        }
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
            'image_style' => ['required', Rule::in(array_keys(Product::IMAGE_STYLES))],
            'is_featured' => 'boolean',
            'is_available' => 'boolean',
            'groups' => 'nullable|array',
            'groups.*' => 'array',
            'groups.*.on' => 'boolean',
            'groups.*.sort_order' => 'nullable|integer|min:0|max:4294967295',
            'own' => 'nullable|array',
            'own.*' => 'array',
            'own.*.id' => 'nullable|integer',
        ] + $this->groupRules('own.*.');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $groups = array_filter($this->rows('groups'), fn ($row) => (bool) ($row['on'] ?? false));
            $own = $this->rows('own');
            if (count($groups) + count($own) > OptionGroup::MAX_PER_PRODUCT) {
                $validator->errors()->add('groups', 'Mỗi món có tối đa '.OptionGroup::MAX_PER_PRODUCT.' nhóm lựa chọn.');
            }
            if (OptionGroup::shared()->whereKey(array_keys($groups))->count() !== count($groups)) {
                $validator->errors()->add('groups', self::GROUP_GONE);
            }

            $current = $this->product()?->ownGroups()->keyBy('id') ?? collect();
            foreach ($own as $key => $row) {
                $group = is_scalar($row['id'] ?? null) ? $current->pull((int) $row['id']) : null;
                if (isset($row['id']) && ! $group) {
                    $validator->errors()->add("own.$key.name", 'Nhóm này không thuộc món đang sửa. Bạn tải lại trang nhé.');
                }
                $this->checkGroup($validator, "own.$key.", $row, $group);
            }
        }];
    }

    /** @return array<int|string, array> */
    private function rows(string $field): array
    {
        return array_filter(is_array($this->input($field)) ? $this->input($field) : [], 'is_array');
    }

    public function messages(): array
    {
        return $this->groupMessages('own.*.');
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
            'image_style' => 'kiểu ảnh',
            'is_featured' => 'nổi bật',
            'is_available' => 'còn hàng',
            'groups' => 'nhóm lựa chọn',
            'groups.*.on' => 'nhóm lựa chọn',
            'groups.*.sort_order' => 'thứ tự nhóm',
            'own' => 'nhóm riêng',
            'own.*.id' => 'nhóm riêng',
        ] + $this->groupAttributes('own.*.');
    }
}
