<?php

use App\Support\Preset;

$cake = ['size-banh', 'cot-banh', 'nhan', 'kem-phu', 'trang-tri'];

return [
    'name' => 'Bánh kem', 'sort_order' => 60,
    'groups' => [
        'size-banh' => ['own' => true] + Preset::single('Size bánh', 10, [
            Preset::option('16 cm', default: true),
            Preset::option('20 cm', price: 100000),
            Preset::option('24 cm', price: 200000),
        ]),
        // Tem không in tên nhóm, nên chữ in phải phân biệt cốt với nhân.
        'cot-banh' => Preset::single('Cốt bánh', 20, [
            Preset::option('Vani', 'Cốt vani', default: true),
            Preset::option('Socola', 'Cốt socola', 20000),
            Preset::option('Trà xanh', 'Cốt trà xanh', 20000),
        ]),
        'nhan' => Preset::single('Nhân', 30, [
            Preset::option('Dâu', 'Nhân dâu', default: true),
            Preset::option('Xoài', 'Nhân xoài'),
            Preset::option('Socola', 'Nhân socola'),
        ]),
        'kem-phu' => Preset::single('Kem phủ', 40, [
            Preset::option('Kem tươi', default: true),
            Preset::option('Kem bơ'),
        ]),
        'trang-tri' => Preset::multiple('Trang trí', 50, [
            Preset::option('Hoa tươi', price: 40000),
            Preset::option('Trái cây', price: 30000),
            Preset::option('Socola', price: 20000),
            Preset::option('Nến số', price: 10000),
        ], 3),
    ],
    'categories' => [
        'banh-kem' => ['name' => 'Bánh kem', 'tone' => 'taro', 'image_style' => 'default', 'products' => [
            'banh-kem-sinh-nhat' => ['name' => 'Bánh kem sinh nhật', 'price' => 180000, 'groups' => $cake],
            'banh-kem-trai-cay' => ['name' => 'Bánh kem trái cây', 'price' => 220000, 'groups' => $cake],
            'banh-kem-socola' => ['name' => 'Bánh kem socola', 'price' => 200000, 'groups' => $cake],
        ]],
        'banh-nho' => ['name' => 'Bánh nhỏ', 'tone' => 'yolk', 'image_style' => 'default', 'products' => [
            'cupcake' => ['name' => 'Cupcake', 'price' => 20000, 'groups' => []],
            'tiramisu' => ['name' => 'Tiramisu', 'price' => 35000, 'groups' => []],
        ]],
    ],
];
