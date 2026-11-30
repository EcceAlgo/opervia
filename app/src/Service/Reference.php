<?php

namespace App\Service;

final class Reference
{
    public static function generate(string $prefix): string
    {
        return $prefix.'-'.strtoupper(bin2hex(random_bytes(12)));
    }
}
