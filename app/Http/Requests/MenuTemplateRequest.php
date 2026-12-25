<?php

namespace App\Http\Requests;

use App\Models\OptionGroup;
use App\Services\MenuDraft;
use App\Services\MenuTemplates;
use App\Support\Text;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;

class MenuTemplateRequest extends FormRequest
{
    use RefusesStaleForms;

    /** Dựng lúc nhận form. Lưu thì phải dựng lại sau khi đã khóa, xem draft(). */
    private MenuDraft $seen;

    public function formPage(): string
    {
        return route('admin.menu-templates.show', $this->route('key'));
    }

    protected function getRedirectUrl(): string
    {
        return $this->formPage();
    }

    public function template(): array
    {
        return MenuTemplates::find($this->route('key')) ?? abort(404);
    }

    public function seen(): MenuDraft
    {
        return $this->seen;
    }

    /** Dựng từ thực đơn ngay lúc gọi. */
    public function draft(): MenuDraft
    {
        return new MenuDraft($this->route('key'), $this->template(), $this->input());
    }

    public function refuseStale(): never
    {
        $this->refuseKeepingInput('Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.');
    }

    public function refuseBusy(): never
    {
        $this->refuseKeepingInput('Có người đang áp dụng mẫu. Bạn thử lại sau ít giây nhé.');
    }

    /**
     * Khác các form khác, ở đây giữ những gì đã nhập: chủ quán có thể vừa sửa giá của cả chục món.
     * Giữ cả `version` đã gửi, MenuDraft cần nó để biết lựa chọn nào có từ trước khi thực đơn đổi.
     */
    private function refuseKeepingInput(string $message): never
    {
        throw new HttpResponseException(redirect($this->formPage())->withInput($this->except('_token'))->with('error', $message));
    }

    protected function prepareForValidation(): void
    {
        $this->template(); // khóa mẫu lạ là 404, dù form ra sao
        $this->assertComplete();
        $this->seen = $this->draft();
        // MenuDraft coi thứ form không nhắc tới là còn nguyên như mẫu, nên mất cả khối thì thành "tạo hết".
        if ((! is_array($this->input('products')) && $this->chosen()) || (! is_array($this->input('groups')) && $this->needed($this->seen))) {
            $this->refuse('Form gửi lên bị thiếu dữ liệu. Chưa có gì được lưu.');
        }
        $this->assertFresh($this->seen->version());
    }

    /** Chỉ kiểm tra những ô sẽ dùng để tạo. Giới hạn giá như form món và form nhóm. */
    public function rules(): array
    {
        $rules = ['open' => 'boolean'];
        foreach ($this->chosen() as $key => $row) {
            $rules["products.$key.price"] = 'required|integer|min:0|max:9999999999';
        }
        foreach ($this->needed($this->seen) as $key => $group) {
            if ($group['use'] !== 'new') {
                continue;
            }
            foreach ($group['prices'] as $option => $price) {
                $rules["groups.$key.prices.$option"] = 'required|integer|min:0|max:999999999';
            }
            if ($group['matches']->isNotEmpty()) {
                $rules["groups.$key.name"] = 'required|string|max:60';
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->chosen()) {
                $validator->errors()->add('products', 'Bạn chưa chọn món nào.');
            }
            foreach ($this->groupErrors($this->seen) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    /**
     * Nhóm chưa quyết định và tên nhóm mới bị trùng. Gọi lại trong giao dịch, vì có người tạo nhóm trùng tên mới thì mã phiên bản không đổi.
     *
     * @return array<string, string>
     */
    public function groupErrors(MenuDraft $draft): array
    {
        $errors = [];
        $groups = $this->needed($draft);
        $new = array_filter($groups, fn (array $group) => $group['use'] === 'new');
        // Chỉ khi trùng tên chủ quán mới đặt tên, còn lại là tên trong mẫu.
        $named = array_filter($new, fn (array $group) => $group['matches']->isNotEmpty());
        $taken = OptionGroup::shared()->pluck('name')->concat(array_column(array_diff_key($new, $named), 'name'))->map(Text::comparable(...))->flip();
        foreach ($groups as $key => $group) {
            if ($group['use'] === null) {
                $errors["groups.$key.use"] = "Quán đã có nhóm {$group['group']->name}. Bạn chọn dùng nhóm đang có, tạo nhóm mới hoặc không dùng nhé.";
            } elseif (isset($named[$key]) && $group['name'] !== '') { // để trống đã có rule báo
                $name = Text::comparable($group['name']);
                if ($taken->has($name)) {
                    $errors["groups.$key.name"] = "Tên \"{$group['name']}\" đã có nhóm khác dùng. Bạn đặt tên khác nhé.";
                }
                $taken->put($name, true);
            }
        }

        return $errors;
    }

    /** @return array<string, array> Món đang chọn, theo khóa trong mẫu. */
    private function chosen(): array
    {
        return array_filter(Arr::collapse(array_column($this->seen->categories(), 'products')), fn (array $row) => $row['on']);
    }

    /** @return array<string, array> Nhóm có món đang chọn dùng tới. */
    private function needed(MenuDraft $draft): array
    {
        return array_filter($draft->groups(), fn (array $group) => $group['needed']);
    }

    public function messages(): array
    {
        return ['integer' => ':Attribute chưa đúng, bạn nhập chỉ chữ số, ví dụ 55000.'];
    }

    public function attributes(): array
    {
        $names = ['open' => 'bán ngay'];
        foreach ($this->chosen() as $key => $row) {
            $names["products.$key.price"] = 'giá '.$row['product']->name;
        }
        foreach ($this->seen->groups() as $key => $group) {
            $names["groups.$key.name"] = 'tên nhóm';
            foreach ($group['group']->options as $option => $row) {
                $names["groups.$key.prices.$option"] = "phụ thu {$row->name} của nhóm {$group['group']->name}";
            }
        }

        return $names;
    }
}
