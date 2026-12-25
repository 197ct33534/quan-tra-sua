<?php

use App\Support\Preset;

$pizza = ['size', 'de-banh', 'pho-mai', 'topping-pizza'];

return [
    'name' => 'Pizza', 'sort_order' => 50,
    'groups' => [
        'size' => ['own' => true] + Preset::single('Size', 10, [
            Preset::option('Nhỏ 20 cm', default: true),
            Preset::option('Vừa 25 cm', price: 40000),
            Preset::option('Lớn 30 cm', price: 80000),
        ]),
        'de-banh' => Preset::single('Đế bánh', 20, [
            Preset::option('Đế mỏng', default: true),
            Preset::option('Đế dày', price: 10000),
            Preset::option('Viền phô mai', price: 30000),
        ]),
        'pho-mai' => Preset::single('Phô mai', 30, [
            Preset::option('Phô mai thường', default: true),
            Preset::option('Thêm phô mai', price: 20000),
            Preset::option('Không phô mai'),
        ]),
        'topping-pizza' => Preset::multiple('Topping pizza', 40, [
            Preset::option('Xúc xích', price: 15000),
            Preset::option('Nấm', price: 10000),
            Preset::option('Bắp', price: 10000),
            Preset::option('Hải sản', price: 25000),
        ]),
    ],
    'categories' => [
        'pizza' => ['name' => 'Pizza', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
            // Không hỏi "Phô mai": pizza phô mai mà chọn "Không phô mai" thì vô nghĩa.
            'pizza-pho-mai' => ['name' => 'Pizza phô mai', 'price' => 89000, 'groups' => ['size', 'de-banh', 'topping-pizza']],
            'pizza-bo' => ['name' => 'Pizza bò', 'price' => 109000, 'groups' => $pizza],
            'pizza-ga-nam' => ['name' => 'Pizza gà nấm', 'price' => 99000, 'groups' => $pizza],
            'pizza-hai-san' => ['name' => 'Pizza hải sản', 'price' => 119000, 'groups' => $pizza],
        ]],
        'mon-kem' => ['name' => 'Món kèm', 'tone' => 'matcha', 'image_style' => 'plate', 'products' => [
            'khoai-tay-chien' => ['name' => 'Khoai tây chiên', 'price' => 35000, 'groups' => []],
            'salad-tron' => ['name' => 'Salad trộn', 'price' => 39000, 'groups' => []],
        ]],
    ],
];
