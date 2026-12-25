<?php

namespace App\Http\Requests;

use App\Models\OptionGroup;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Normalizer;

/** Phần chung của form nhóm và form món: chặn form thiếu hoặc cũ, và kiểm tra một nhóm lựa chọn. */
trait ChecksOptionGroups
{
    /** Trang mở lại khi bị từ chối. */
    abstract private function formPage(): string;

    /** Đứng đầu câu báo, ví dụ "Nhóm này". */
    abstract private function subject(): string;

    /**
     * PHP cắt phần đuôi của form vượt `max_input_vars` mà không báo. Ô `form_end` nằm cuối form nên thiếu nó là thiếu dữ liệu.
     * Phải chạy trước mọi kiểm tra khác: lỗi thường sẽ điền lại form bằng chính phần dữ liệu thiếu đó.
     */
    private function assertComplete(): void
    {
        if (! $this->has('form_end')) {
            $this->refuse('Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.');
        }
    }

    /** Gọi lúc nhận form để báo sớm, và gọi lại trong transaction sau khi đã khóa dòng. */
    public function assertFresh(string $current): void
    {
        if ($this->input('version') !== $current) {
            $this->refuseStale();
        }
    }

    public function refuseStale(): never
    {
        $this->refuse($this->subject().' vừa được người khác cập nhật. Bạn tải lại để tránh ghi đè thay đổi nhé.');
    }

    /** Mở lại trang với dữ liệu mới nhất, cố ý không giữ dữ liệu đã nhập. */
    private function refuse(string $message): never
    {
        throw new HttpResponseException(redirect($this->formPage())->with('error', $message));
    }

    private function groupRules(string $prefix = ''): array
    {
        return [
            $prefix.'name' => 'required|string|max:60',
            $prefix.'is_multiple' => 'required|boolean',
            $prefix.'is_required' => 'boolean',
            $prefix.'max_select' => "nullable|prohibited_if:{$prefix}is_multiple,0|integer|between:1,100",
            $prefix.'sort_order' => 'nullable|integer|min:0|max:4294967295',
            $prefix.'default' => 'nullable',
            $prefix.'options' => 'required|array|max:100',
            $prefix.'options.*' => 'array',
            $prefix.'options.*.id' => 'nullable|integer',
            $prefix.'options.*.name' => 'required|string|max:255',
            $prefix.'options.*.label' => 'nullable|string|max:40',
            $prefix.'options.*.price' => 'required|integer|min:0|max:999999999',
            $prefix.'options.*.is_available' => 'boolean',
            $prefix.'options.*.sort_order' => 'nullable|integer|min:0|max:4294967295',
        ];
    }

    private function groupAttributes(string $prefix = ''): array
    {
        return [
            $prefix.'name' => 'tên nhóm',
            $prefix.'is_multiple' => 'kiểu chọn',
            $prefix.'is_required' => 'bắt buộc',
            $prefix.'max_select' => 'số tối đa',
            $prefix.'sort_order' => 'thứ tự nhóm',
            $prefix.'options' => 'danh sách lựa chọn',
            $prefix.'options.*' => 'lựa chọn',
            $prefix.'options.*.id' => 'lựa chọn',
            $prefix.'options.*.name' => 'tên lựa chọn',
            $prefix.'options.*.label' => 'chữ in trên tem',
            $prefix.'options.*.price' => 'phụ thu',
            $prefix.'options.*.is_available' => 'còn bán',
            $prefix.'options.*.sort_order' => 'thứ tự lựa chọn',
        ];
    }

    private function groupMessages(string $prefix = ''): array
    {
        return [
            $prefix.'options.required' => 'Nhóm cần ít nhất một lựa chọn.',
            $prefix.'options.max' => 'Mỗi nhóm có tối đa 100 lựa chọn.',
            $prefix.'max_select.between' => 'Số tối đa phải từ 1 đến 100, hoặc để trống nếu không giới hạn.',
            $prefix.'max_select.prohibited_if' => 'Nhóm "Chọn một" không có số tối đa. Bạn để trống ô này nhé.',
        ];
    }

    /**
     * Những điều rule thường không kiểm tra được.
     *
     * @param  ?OptionGroup  $group  Nhóm đang sửa, đã nạp `options`; null là nhóm mới nên không nhận id nào.
     */
    private function checkGroup(Validator $validator, string $prefix, array $input, ?OptionGroup $group): void
    {
        $rows = array_filter(is_array($input['options'] ?? null) ? $input['options'] : [], 'is_array');
        $ids = $group ? $group->options->modelKeys() : [];
        $names = $prints = [];
        foreach ($rows as $key => $row) {
            if (isset($row['id'])) {
                $position = array_search($row['id'], $ids);
                if ($position === false) {
                    $validator->errors()->add("{$prefix}options.$key.name", 'Lựa chọn này không thuộc nhóm đang sửa. Bạn tải lại trang nhé.');
                } else {
                    unset($ids[$position]); // gửi hai lần cùng một id thì dòng sau đè dòng trước
                }
            }
            if (! is_string($row['name'] ?? null)) {
                continue;
            }
            $name = $this->comparable($row['name']);
            if (isset($names[$name])) {
                $validator->errors()->add("{$prefix}options.$key.name", "Tên \"{$row['name']}\" bị trùng với một lựa chọn ở trên. Bạn đổi tên một trong hai rồi lưu lại nhé, những gì đã gõ vẫn còn.");
            }
            // Trùng chữ in thì nhân viên không phân biệt được trên tem. Đã báo trùng tên thì thôi.
            $print = is_string($row['label'] ?? null) ? $this->comparable($row['label']) : $name;
            if (isset($prints[$print]) && ! isset($names[$name])) {
                $validator->errors()->add("{$prefix}options.$key.label", "\"{$prints[$print]}\" và \"{$row['name']}\" in ra tem giống nhau. Bạn đổi chữ in trên tem của một trong hai rồi lưu lại nhé, những gì đã gõ vẫn còn.");
            }
            $names[$name] = true;
            $prints[$print] ??= $row['name'];
        }

        $default = $input['default'] ?? '';
        if (! is_scalar($default) || ($default !== '' && ! isset($rows[$default]))) {
            $validator->errors()->add($prefix.'default', 'Lựa chọn chọn sẵn không còn trong danh sách.');
        }
    }

    /** Chữ hoa, khoảng trắng thừa hay cách gõ dấu khác nhau thì người đọc vẫn thấy như nhau. */
    private function comparable(string $text): string
    {
        return mb_strtolower(Normalizer::normalize(Str::squish($text)) ?: $text);
    }
}
