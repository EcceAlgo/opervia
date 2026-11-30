<?php

namespace App\Util;

final class PhoneNumber
{
    public const PATTERN = '/^\+[1-9][0-9]{6,14}$/D';

    public static function normalize(?string $phone): ?string
    {
        $phone = trim($phone ?? '');
        if ($phone === '') {
            return null;
        }

        $international = preg_replace('/^(?:\+33|0033)\h*\(0\)/u', '+33', $phone) ?? $phone;
        $number = preg_replace('/[\h().-]+/u', '', $international) ?? $international;

        if (str_starts_with($number, '00')) {
            return '+'.substr($number, 2);
        }

        if (preg_match('/^0[1-9][0-9]{8}$/D', $number)) {
            return '+33'.substr($number, 1);
        }

        return $number !== '' ? $number : $phone;
    }
}
