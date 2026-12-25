<?php

namespace App\Services;

/** Mẫu thực đơn theo ngành trong `config/menu_templates`, mỗi ngành một tệp. */
class MenuTemplates
{
    /** @return array<string, array> Khóa => mẫu. Nhóm ghi bằng chuỗi đã được thay bằng mẫu cùng khóa trong `option_presets`. */
    public static function all(): array
    {
        $presets = config('option_presets');

        return collect(config('menu_templates'))->sortBy('sort_order')->map(fn (array $template) => [
            'groups' => array_map(fn (array|string $group) => is_string($group) ? $presets[$group] : $group, $template['groups']),
        ] + $template)->all();
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
