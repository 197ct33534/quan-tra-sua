<?php

namespace App\Http\Requests;

use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\OptionGroupWriter;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class OptionGroupRequest extends FormRequest
{
    use ChecksOptionGroups;

    private function group(): ?OptionGroup
    {
        return $this->route('option_group');
    }

    private function formPage(): string
    {
        return $this->group() ? route('admin.option-groups.edit', $this->group()) : route('admin.option-groups.create');
    }

    private function subject(): string
    {
        return 'Nhóm này';
    }

    protected function prepareForValidation(): void
    {
        $this->assertComplete();
        if ($this->group()) {
            abort_if($this->group()->product_id !== null, 404);
            $this->assertFresh(OptionGroupWriter::version($this->group()));
        }
    }

    public function rules(): array
    {
        return $this->groupRules() + ['products' => 'nullable|array', 'products.*' => 'integer'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $this->checkGroup($validator, '', $this->all(), $this->group());

            if ($validator->errors()->has('products*')) {
                return;
            }
            $ids = array_unique($this->input('products') ?? []);
            if (Product::whereKey($ids)->count() !== count($ids)) {
                $validator->errors()->add('products', 'Có món vừa bị xóa. Bạn xem lại danh sách món nhé.');
            }
            if ($error = $this->limitError()) {
                $validator->errors()->add('products', $error);
            }
        }];
    }

    /** Món được chọn đã đủ nhóm. Gọi lại trong transaction sau khi khóa món, vì người khác có thể vừa gắn thêm. */
    public function limitError(): ?string
    {
        $full = Product::whereKey($this->input('products') ?? [])->has('optionGroups', '>=', OptionGroup::MAX_PER_PRODUCT)
            ->whereDoesntHave('optionGroups', fn ($query) => $query->whereKey($this->group()?->id ?? 0))->pluck('name');

        return $full->isEmpty() ? null : 'Mỗi món có tối đa '.OptionGroup::MAX_PER_PRODUCT.' nhóm. Đã đủ: '.$full->join(', ').'.';
    }

    public function messages(): array
    {
        return $this->groupMessages();
    }

    public function attributes(): array
    {
        return $this->groupAttributes() + ['products' => 'danh sách món', 'products.*' => 'món'];
    }
}
