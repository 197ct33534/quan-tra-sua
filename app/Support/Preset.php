<?php

namespace App\Support;

/** Dựng mảng mẫu nhóm lựa chọn cho các file cấu hình. Thứ tự lựa chọn theo thứ tự trong mảng; `label` là chữ in trên tem, null thì in tên. */
class Preset
{
    public static function option(string $name, ?string $label = null, int $price = 0, bool $default = false): array
    {
        return ['name' => $name, 'label' => $label, 'price' => $price, 'is_default' => $default];
    }

    /** Chọn một, bắt buộc. */
    public static function single(string $name, int $sortOrder, array $options): array
    {
        return ['name' => $name, 'is_multiple' => false, 'is_required' => true, 'max_select' => null, 'sort_order' => $sortOrder, 'options' => $options];
    }

    /** Chọn nhiều, không bắt buộc. */
    public static function multiple(string $name, int $sortOrder, array $options, ?int $max = null): array
    {
        return ['name' => $name, 'is_multiple' => true, 'is_required' => false, 'max_select' => $max, 'sort_order' => $sortOrder, 'options' => $options];
    }
}
