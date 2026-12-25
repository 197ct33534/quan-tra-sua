<?php

use App\Support\Preset;

$bowl = ['to', 'mon-them', 'khong-lay'];

return [
    'name' => 'Phở, bún', 'sort_order' => 30,
    'groups' => [
        'to' => ['own' => true] + Preset::single('Cỡ tô', 10, [
            Preset::option('Tô thường', default: true),
            Preset::option('Tô lớn', price: 10000),
        ]),
        'loai-thit' => Preset::single('Loại thịt', 20, [
            Preset::option('Tái', default: true),
            Preset::option('Chín'),
            Preset::option('Tái nạm'),
            Preset::option('Tái gầu', price: 5000),
        ]),
        'mon-them' => Preset::multiple('Món thêm', 30, [
            Preset::option('Trứng chần', price: 5000),
            Preset::option('Quẩy', price: 5000),
            Preset::option('Bò viên', price: 10000),
            Preset::option('Thêm bánh', price: 5000),
        ]),
        'khong-lay' => Preset::multiple('Không lấy', 40, [
            Preset::option('Hành'),
            Preset::option('Giá đỗ'),
            Preset::option('Nước béo'),
        ]),
    ],
    'categories' => [
        'pho' => ['name' => 'Phở', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
            'pho-bo' => ['name' => 'Phở bò', 'price' => 45000, 'groups' => ['to', 'loai-thit', 'mon-them', 'khong-lay']],
            'pho-ga' => ['name' => 'Phở gà', 'price' => 40000, 'groups' => $bowl],
        ]],
        'bun' => ['name' => 'Bún', 'tone' => 'yolk', 'image_style' => 'plate', 'products' => [
            'bun-bo-hue' => ['name' => 'Bún bò Huế', 'price' => 45000, 'groups' => $bowl],
            'bun-rieu' => ['name' => 'Bún riêu', 'price' => 40000, 'groups' => $bowl],
            // Bún trộn khô: trứng chần, quẩy, bò viên không đi kèm.
            'bun-thit-nuong' => ['name' => 'Bún thịt nướng', 'price' => 35000, 'groups' => ['to', 'khong-lay']],
        ]],
    ],
];
