<?php

namespace App\Support;

use Illuminate\Support\Str;
use Normalizer;

class Text
{
    /** Chữ hoa, khoảng trắng thừa hay cách gõ dấu khác nhau thì người đọc vẫn thấy như nhau. */
    public static function comparable(string $text): string
    {
        return mb_strtolower(Normalizer::normalize(Str::squish($text)) ?: $text);
    }
}
