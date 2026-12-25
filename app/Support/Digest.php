<?php

namespace App\Support;

/** Mã tóm tắt những gì khách đang thấy, gửi lại cùng form để server biết có gì vừa đổi. */
class Digest
{
    public static function of(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
