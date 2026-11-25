<?php

if (! function_exists('vnd')) {
    /**
     * Format an amount as Vietnamese dong, e.g. 125000 -> "125.000đ".
     */
    function vnd(float|int|string|null $amount, bool $withSuffix = true): string
    {
        $formatted = number_format((float) $amount, 0, ',', '.');

        return $withSuffix ? $formatted.'đ' : $formatted;
    }
}

if (! function_exists('vnd_short')) {
    /**
     * Compact money for tight UI spots, e.g. 1250000 -> "1,25tr".
     */
    function vnd_short(float|int|string|null $amount): string
    {
        $amount = (float) $amount;

        if ($amount >= 1_000_000) {
            return rtrim(rtrim(number_format($amount / 1_000_000, 2, ',', '.'), '0'), ',').'tr';
        }

        if ($amount >= 1_000) {
            return rtrim(rtrim(number_format($amount / 1_000, 0, ',', '.'), '0'), ',').'k';
        }

        return number_format($amount, 0, ',', '.');
    }
}
