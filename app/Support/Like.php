<?php

namespace App\Support;

/** Tìm "chứa chuỗi" với % và _ được hiểu là ký tự thường, chạy giống nhau trên MySQL và SQLite. */
class Like
{
    public static function sql(string $column): string
    {
        return $column." like ? escape '!'";
    }

    public static function contains(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
