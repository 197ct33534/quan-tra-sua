<?php

namespace App\Services;

use App\Models\Option;
use App\Models\OptionGroup;
use App\Support\Digest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Lưu nhóm lựa chọn từ form nhóm và form món. */
class OptionGroupWriter
{
    /** Mã của mọi thứ form nhóm ghi đè. Gửi kèm form để biết có ai sửa trong lúc form đang mở. */
    public static function version(OptionGroup $group): string
    {
        return Digest::of([
            $group->only(['id', 'name', 'is_multiple', 'is_required', 'max_select', 'sort_order']),
            $group->options->map(fn (Option $option) => $option->only(['id', 'name', 'label', 'price', 'is_available', 'is_default', 'sort_order']))->values()->all(),
            // Món đang gắn nhóm riêng luôn là chính món đó.
            $group->product_id ? [] : $group->products()->orderBy('products.id')->pluck('products.id')->all(),
        ]);
    }

    /**
     * Dựng nhóm chưa lưu từ dữ liệu form thô, để điền lại form hoặc xem trước. Dữ liệu sai kiểu bị bỏ qua, không báo lỗi.
     * `options` giữ nguyên khóa của form vì lỗi và ô "Chọn sẵn" đều trỏ theo khóa.
     */
    public static function draft(array $input): OptionGroup
    {
        $fill = fn (OptionGroup|Option $model, array $row, array $keys) => $model->setRawAttributes(
            array_filter(Arr::only($row, $keys), 'is_scalar') + $model->getAttributes()
        );
        $group = $fill(new OptionGroup, $input, ['id', 'name', 'is_multiple', 'is_required', 'max_select', 'sort_order']);
        $rows = array_filter(is_array($input['options'] ?? null) ? $input['options'] : [], 'is_array');
        $default = $input['default'] ?? null;
        $options = (new Option)->newCollection();
        foreach ($rows as $key => $row) {
            $row['is_available'] = (bool) ($row['is_available'] ?? false);
            $row['is_default'] = is_scalar($default) && (string) $default === (string) $key;
            $options->put($key, $fill(new Option, $row, ['id', 'name', 'label', 'price', 'is_available', 'is_default', 'sort_order']));
        }

        return $group->setRelation('options', $options);
    }

    /**
     * Chuyển mẫu trong config thành dữ liệu mà save() và draft() nhận. Đưa thẳng mẫu vào đó thì mọi lựa chọn thành hết hàng
     * và không có mặc định, vì mẫu ghi `is_default` ở từng lựa chọn và không ghi `is_available`.
     */
    public static function fromPreset(array $preset): array
    {
        $options = [];
        $default = null;
        foreach ($preset['options'] as $i => $option) {
            $options[$i] = $option + ['is_available' => true, 'sort_order' => ($i + 1) * 10];
            $default ??= ($option['is_default'] ?? false) ? $i : null;
        }

        return ['options' => $options, 'default' => $default] + $preset;
    }

    /** Bản nháp chép từ nhóm đã lưu, không mang id nào: lưu nó là tạo nhóm và lựa chọn mới. */
    public static function copy(OptionGroup $group): OptionGroup
    {
        // Khóa dạng chữ để không ai đọc nhầm thành id; ô "Chọn sẵn" trỏ theo khóa này.
        $options = $group->options->values()->mapWithKeys(fn (Option $option, int $i) => ["sao$i" => $option->replicate(['option_group_id'])]);
        // Như form nhóm mới: có sẵn một dòng trống để không có script vẫn lưu được.
        if ($options->isEmpty()) {
            $options->put('sao0', new Option(['sort_order' => 10]));
        }

        return $group->replicate(['product_id'])->setRelations(['options' => $options]);
    }

    /**
     * Tên những lựa chọn đã lưu mà bản nháp không còn, để trang mở lại sau khi báo lỗi vẫn hỏi trước khi xóa.
     *
     * @return list<string>
     */
    public static function removed(OptionGroup $saved, OptionGroup $draft): array
    {
        return $saved->options->whereNotIn('id', $draft->options->pluck('id')->filter()->all())->pluck('name')->values()->all();
    }

    /**
     * Cập nhật lựa chọn theo id để giỏ của khách và nút đặt lại không hỏng, tạo dòng không có id, xóa dòng không gửi lên.
     *
     * @param  array<string, mixed>  $data  Dữ liệu đã qua FormRequest: id trong `options` chắc chắn thuộc nhóm này.
     */
    public function save(OptionGroup $group, array $data): OptionGroup
    {
        return DB::transaction(function () use ($group, $data) {
            $multiple = (bool) $data['is_multiple'];
            $required = (bool) ($data['is_required'] ?? false);
            $group->fill([
                'name' => $data['name'],
                'is_multiple' => $multiple,
                'is_required' => $required,
                'max_select' => $multiple ? ($data['max_select'] ?? null) : null,
                'sort_order' => $data['sort_order'] ?? 0,
            ])->save();

            $default = $required && ! $multiple ? (string) ($data['default'] ?? '') : '';
            $current = $group->options()->get()->keyBy('id');
            $group->options()->whereKeyNot(array_filter(array_column($data['options'], 'id')))->delete();
            foreach ($data['options'] as $key => $row) {
                $option = empty($row['id']) ? $group->options()->make() : $current->findOrFail($row['id']);
                $option->fill([
                    'name' => $row['name'],
                    'label' => $row['label'] ?? null,
                    'price' => $row['price'],
                    'is_available' => (bool) ($row['is_available'] ?? false),
                    'is_default' => $default !== '' && $default === (string) $key,
                    'sort_order' => $row['sort_order'] ?? 0,
                ])->save();
            }

            return $group->unsetRelation('options');
        });
    }
}
