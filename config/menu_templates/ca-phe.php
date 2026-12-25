<?php

use App\Support\Preset;

$size = ['own' => true] + (require __DIR__.'/../option_presets.php')['size'];
$black = ['size', 'nong-da', 'duong'];
$milk = [...$black, 'loai-sua'];

return [
    'name' => 'Cà phê', 'sort_order' => 20,
    'groups' => [
        'size' => $size,
        'nong-da' => Preset::single('Nóng hay đá', 15, [
            Preset::option('Đá', 'Uống đá', default: true),
            Preset::option('Nóng', 'Uống nóng'),
        ]),
        'duong' => 'duong',
        'loai-sua' => Preset::single('Loại sữa', 30, [
            Preset::option('Sữa thường', default: true),
            Preset::option('Sữa yến mạch', price: 10000),
        ]),
    ],
    'categories' => [
        'ca-phe' => ['name' => 'Cà phê', 'tone' => 'ember', 'image_style' => 'cup', 'products' => [
            'ca-phe-den' => ['name' => 'Cà phê đen', 'price' => 18000, 'groups' => $black],
            'ca-phe-sua' => ['name' => 'Cà phê sữa', 'price' => 22000, 'groups' => $milk],
            'bac-xiu' => ['name' => 'Bạc xỉu', 'price' => 25000, 'groups' => $milk],
            'cappuccino' => ['name' => 'Cappuccino', 'price' => 35000, 'groups' => $milk],
        ]],
        'tra' => ['name' => 'Trà', 'tone' => 'matcha', 'image_style' => 'cup', 'products' => [
            'tra-dao' => ['name' => 'Trà đào', 'price' => 30000, 'groups' => $black],
            'tra-gung' => ['name' => 'Trà gừng', 'price' => 22000, 'groups' => $black],
        ]],
    ],
];
