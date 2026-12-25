<?php

namespace App\Http\Requests;

use App\Services\OwnOptions;
use Illuminate\Foundation\Http\FormRequest;

class OwnOptionRequest extends FormRequest
{
    use RefusesStaleForms;

    /** Danh sách đang xem, giữ bộ lọc. Không món nào còn lựa chọn này thì về trang tổng, vì danh sách đó đã thành 404. */
    public function formPage(): string
    {
        [$group, $option] = [$this->input('group'), $this->input('option')];
        if (! is_string($group) || ! is_string($option) || app(OwnOptions::class)->find($group, $option)->isEmpty()) {
            return route('admin.option-groups.index');
        }

        return route('admin.own-options.show', ['nhom' => $group, 'lua_chon' => $option, 'danh_muc' => $this->category()]);
    }

    public function category(): ?int
    {
        return $this->integer('danh_muc') ?: null;
    }

    public function refuseStale(): never
    {
        $this->refuse('Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.');
    }

    protected function getRedirectUrl(): string
    {
        return $this->formPage();
    }

    protected function prepareForValidation(): void
    {
        $this->assertComplete();
    }

    public function rules(): array
    {
        return [
            'group' => 'required|string',
            'option' => 'required|string',
            'danh_muc' => 'nullable|integer',
            'available' => 'required|boolean',
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ];
    }

    public function messages(): array
    {
        return ['ids.required' => 'Bạn chưa chọn món nào.'];
    }

    public function attributes(): array
    {
        return [
            'group' => 'tên nhóm',
            'option' => 'tên lựa chọn',
            'danh_muc' => 'danh mục',
            'available' => 'trạng thái còn hàng',
            'ids' => 'danh sách món',
            'ids.*' => 'món',
        ];
    }
}
