<?php

use App\Support\Preset;

// Độ cay đứng đầu vì mẫu nhóm có sẵn mang sort_order 10.
$all = ['do-cay', 'them-nhan', 'nuoc-sot', 'khong-lay-rau'];

return [
    'name' => 'Bánh mì', 'sort_order' => 40,
    'groups' => [
        'do-cay' => 'do-cay',
        'them-nhan' => Preset::multiple('Thêm nhân', 20, [
            Preset::option('Thịt', price: 10000),
            Preset::option('Chả', price: 7000),
            Preset::option('Trứng', price: 6000),
            Preset::option('Pate', price: 5000),
        ]),
        'nuoc-sot' => Preset::multiple('Nước sốt', 30, [
            Preset::option('Tương ớt'),
            Preset::option('Mayonnaise'),
            Preset::option('Nước tương'),
        ]),
        'khong-lay-rau' => Preset::multiple('Không lấy rau', 40, [
            Preset::option('Hành'),
            Preset::option('Ngò'),
            Preset::option('Đồ chua'),
            Preset::option('Dưa leo'),
        ]),
    ],
    'categories' => [
        'banh-mi' => ['name' => 'Bánh mì', 'tone' => 'yolk', 'image_style' => 'plate', 'products' => [
            'banh-mi-thit' => ['name' => 'Bánh mì thịt', 'price' => 25000, 'groups' => $all],
            'banh-mi-trung' => ['name' => 'Bánh mì trứng', 'price' => 20000, 'groups' => $all],
            'banh-mi-cha-ca' => ['name' => 'Bánh mì chả cá', 'price' => 22000, 'groups' => $all],
            'banh-mi-ga-xe' => ['name' => 'Bánh mì gà xé', 'price' => 25000, 'groups' => $all],
            'banh-mi-xiu-mai' => ['name' => 'Bánh mì xíu mại', 'price' => 25000, 'groups' => $all],
        ]],
    ],
];
