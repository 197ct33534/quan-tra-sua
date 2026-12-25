<?php

use App\Support\Preset;

// Mẫu nhóm lựa chọn có sẵn.
return [

    'size' => Preset::single('Size', 10, [
        Preset::option('Nhỏ (S)', 'Size S', default: true),
        Preset::option('Vừa (M)', 'Size M', 5000),
        Preset::option('Lớn (L)', 'Size L', 10000),
    ]),

    'duong' => Preset::single('Đường', 20, [
        Preset::option('100%', '100% Đường', default: true),
        Preset::option('70%', '70% Đường'),
        Preset::option('50%', '50% Đường'),
        Preset::option('30%', '30% Đường'),
        Preset::option('Không đường'),
    ]),

    'da' => Preset::single('Đá', 30, [
        Preset::option('100%', '100% Đá', default: true),
        Preset::option('70%', '70% Đá'),
        Preset::option('50%', '50% Đá'),
        Preset::option('Không đá'),
    ]),

    'do-cay' => Preset::single('Độ cay', 10, [
        Preset::option('Không cay', default: true),
        Preset::option('Cay ít'),
        Preset::option('Cay vừa'),
        Preset::option('Cay nhiều'),
    ]),

];
