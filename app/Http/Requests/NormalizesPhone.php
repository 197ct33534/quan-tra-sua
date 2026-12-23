<?php

namespace App\Http\Requests;

trait NormalizesPhone
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->phone)) {
            $this->merge(['phone' => self::normalizePhone($this->phone)]);
        }
    }

    public static function normalizePhone(string $number): string
    {
        return preg_replace('/^\+?84/', '0', preg_replace('/[\s.-]+/u', '', $number));
    }
}
