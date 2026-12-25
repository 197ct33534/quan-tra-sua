<?php

// Mẫu nhóm lựa chọn có sẵn. Thứ tự lựa chọn theo thứ tự trong mảng; `label` là chữ in trên tem, null thì in tên.
$option = fn (string $name, ?string $label = null, int $price = 0, bool $default = false) => [
    'name' => $name, 'label' => $label, 'price' => $price, 'is_default' => $default,
];
$single = fn (string $name, int $sortOrder, array $options) => [
    'name' => $name, 'is_multiple' => false, 'is_required' => true, 'max_select' => null, 'sort_order' => $sortOrder, 'options' => $options,
];

return [

    'size' => $single('Size', 10, [
        $option('Nhỏ (S)', 'Size S', default: true),
        $option('Vừa (M)', 'Size M', 5000),
        $option('Lớn (L)', 'Size L', 10000),
    ]),

    'duong' => $single('Đường', 20, [
        $option('100%', '100% Đường', default: true),
        $option('70%', '70% Đường'),
        $option('50%', '50% Đường'),
        $option('30%', '30% Đường'),
        $option('Không đường'),
    ]),

    'da' => $single('Đá', 30, [
        $option('100%', '100% Đá', default: true),
        $option('70%', '70% Đá'),
        $option('50%', '50% Đá'),
        $option('Không đá'),
    ]),

    'do-cay' => $single('Độ cay', 10, [
        $option('Không cay', default: true),
        $option('Cay ít'),
        $option('Cay vừa'),
        $option('Cay nhiều'),
    ]),

];
