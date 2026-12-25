<?php

use App\Support\Preset;

// Size là nhóm riêng từng món, nội dung lấy từ mẫu nhóm có sẵn.
$size = ['own' => true] + (require __DIR__.'/../option_presets.php')['size'];
$drink = ['size', 'duong', 'da', 'topping'];

return [
    'name' => 'Trà sữa', 'sort_order' => 10,
    'groups' => [
        'size' => $size,
        'duong' => 'duong',
        'da' => 'da',
        'topping' => Preset::multiple('Topping', 40, [
            Preset::option('Trân châu đen', price: 5000),
            Preset::option('Trân châu trắng', price: 5000),
            Preset::option('Thạch', price: 5000),
            Preset::option('Pudding', price: 8000),
            Preset::option('Kem cheese', price: 10000),
        ]),
    ],
    'categories' => [
        'tra-sua' => ['name' => 'Trà sữa', 'tone' => 'taro', 'image_style' => 'cup', 'products' => [
            'tra-sua-truyen-thong' => ['name' => 'Trà sữa truyền thống', 'price' => 28000, 'groups' => $drink],
            'tra-sua-matcha' => ['name' => 'Trà sữa matcha', 'price' => 32000, 'groups' => $drink],
            'tra-sua-khoai-mon' => ['name' => 'Trà sữa khoai môn', 'price' => 32000, 'groups' => $drink],
            'hong-tra-sua' => ['name' => 'Hồng trà sữa', 'price' => 28000, 'groups' => $drink],
        ]],
        'tra-trai-cay' => ['name' => 'Trà trái cây', 'tone' => 'matcha', 'image_style' => 'cup', 'products' => [
            'tra-dao-cam-sa' => ['name' => 'Trà đào cam sả', 'price' => 35000, 'groups' => $drink],
            'tra-vai' => ['name' => 'Trà vải', 'price' => 30000, 'groups' => $drink],
            'tra-chanh-day' => ['name' => 'Trà chanh dây', 'price' => 28000, 'groups' => $drink],
        ]],
    ],
];
