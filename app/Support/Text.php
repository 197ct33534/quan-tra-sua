<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Normalizer;

class Text
{
    /** Chữ hoa, khoảng trắng thừa hay cách gõ dấu khác nhau thì người đọc vẫn thấy như nhau. */
    public static function comparable(string $text): string
    {
        return mb_strtolower(Normalizer::normalize(Str::squish($text)) ?: $text);
    }

    /** Danh sách dài thì chỉ nêu 8 cái đầu. */
    public static function names(Collection $names): string
    {
        return $names->take(8)->join(', ').($names->count() > 8 ? ' và '.($names->count() - 8).' món nữa' : '');
    }
}
