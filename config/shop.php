<?php

// Dùng khi quán chưa lưu trang Cài đặt quán. Ô nào trống thì trang bán hàng ẩn dòng đó.
return [

    'indexable' => env('SHOP_INDEXABLE', false),
    'google_verification' => env('GOOGLE_SITE_VERIFICATION'),

    'phone' => env('SHOP_PHONE'),
    'address' => env('SHOP_ADDRESS'),

    'facebook' => env('SHOP_FACEBOOK'),
    'instagram' => env('SHOP_INSTAGRAM'),
    'zalo' => env('SHOP_ZALO'),

];
