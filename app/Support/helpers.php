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

if (! function_exists('setting')) {
    /**
     * Giá trị cấu hình POS (bảng settings, mặc định trong SettingSchema).
     *
     * @template TDefault
     *
     * @param  TDefault  $default
     * @return string|TDefault|null
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return \App\Modules\Setting\Support\Settings::get($key, $default);
    }
}

if (! function_exists('setting_bool')) {
    function setting_bool(string $key, bool $default = false): bool
    {
        return \App\Modules\Setting\Support\Settings::bool($key, $default);
    }
}

if (! function_exists('setting_image_url')) {
    /** URL công khai của ảnh cấu hình (logo…), null nếu chưa đặt. */
    function setting_image_url(string $key): ?string
    {
        return \App\Modules\Setting\Support\Settings::imageUrl($key);
    }
}

if (! function_exists('csv_cell')) {
    /**
     * Neutralise CSV formula injection: any cell starting with = + - @ (or a
     * control character Excel treats as a formula lead-in) gets a leading
     * apostrophe so Excel/Sheets/LibreOffice keep it as text.
     *
     * Numbers are passed through untouched so real numeric columns stay numeric.
     */
    function csv_cell(mixed $value): mixed
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $value = (string) $value;

        if ($value === '') {
            return $value;
        }

        $probe = ltrim($value, " \t\r\n");

        return ($probe !== '' && strpbrk($probe[0], '=+-@') !== false) ? "'".$value : $value;
    }
}
