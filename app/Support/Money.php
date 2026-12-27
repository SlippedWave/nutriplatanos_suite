<?php

namespace App\Support;

class Money
{
    public static function format(float $amount): string
    {
        return (round($amount, 2) < 0 ? '-' : '') . '$' . number_format(abs($amount), 2);
    }
}
