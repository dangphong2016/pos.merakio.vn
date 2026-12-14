<?php

namespace App\Modules\Audit\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Tra cứu vị trí (thành phố/quốc gia) từ địa chỉ IP bằng MaxMind GeoLite2-City.
 *
 * Nguyên tắc: tra cứu không bao giờ được làm hỏng thao tác POS. Mọi lỗi
 * (thiếu file .mmdb, IP lạ, thư viện lỗi) đều trả về null và chỉ ghi log.
 */
final class GeoIpLocator
{
    /** Reader dùng chung trong một request (mở file mmdb khá tốn). */
    private static ?Reader $reader = null;

    /** Đã thử mở file và thất bại → không thử lại trong request này. */
    private static bool $unavailable = false;

    /** @var array<string, array{city: string|null, region: string|null, country_code: string|null, country: string|null}|null> */
    private static array $memo = [];

    /**
     * @return array{city: string|null, region: string|null, country_code: string|null, country: string|null}|null
     *         null khi IP không tra cứu được (private, reserved, không có dữ liệu).
     */
    public static function locate(?string $ip): ?array
    {
        $ip = trim((string) $ip);

        if ($ip === '' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        // IP nội bộ / loopback / dải dành riêng: không có ý nghĩa địa lý.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        if (array_key_exists($ip, self::$memo)) {
            return self::$memo[$ip];
        }

        // Chưa mở được .mmdb (thiếu file/quyền) → KHÔNG cache kết quả rỗng,
        // nếu không mọi IP sẽ bị "dính" cache âm 30 ngày sau khi sửa file.
        if (! self::reader()) {
            return null;
        }

        // v2: bỏ qua các cache âm sai đã ghi từ trước bản sửa này.
        $cacheKey = 'geoip:city:v2:'.sha1($ip);

        try {
            $cached = Cache::get($cacheKey);

            if (is_array($cached)) {
                // Cache cũ có thể chứa mảng toàn null → coi như không có dữ liệu.
                return self::$memo[$ip] = self::clean($cached);
            }
        } catch (Throwable) {
            // Cache hỏng (vd. driver chưa cấu hình) → vẫn tra cứu trực tiếp.
        }

        $result = self::lookup($ip);

        try {
            Cache::put(
                $cacheKey,
                $result ?? ['city' => null, 'region' => null, 'country_code' => null, 'country' => null],
                now()->addDays(max(1, (int) config('geoip.cache_days', 30))),
            );
        } catch (Throwable) {
            // Bỏ qua: cache chỉ là tối ưu.
        }

        return self::$memo[$ip] = $result;
    }

    /**
     * Mảng cache chỉ có giá trị khi có ít nhất một trường không rỗng.
     *
     * @param  array<string, mixed>  $geo
     * @return array{city: string|null, region: string|null, country_code: string|null, country: string|null}|null
     */
    private static function clean(array $geo): ?array
    {
        foreach (['city', 'region', 'country', 'country_code'] as $key) {
            $value = $geo[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return [
                    'city' => self::str($geo['city'] ?? null),
                    'region' => self::str($geo['region'] ?? null),
                    'country_code' => self::str($geo['country_code'] ?? null),
                    'country' => self::str($geo['country'] ?? null),
                ];
            }
        }

        return null;
    }

    private static function str(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Chuỗi hiển thị gọn: "Thủ Đức, TP. Hồ Chí Minh, Việt Nam".
     */
    public static function label(?string $city, ?string $region, ?string $country): ?string
    {
        $parts = array_values(array_unique(array_filter(
            [$city, $region, $country],
            fn ($part) => is_string($part) && trim($part) !== '',
        )));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** @return array{city: string|null, region: string|null, country_code: string|null, country: string|null}|null */
    private static function lookup(string $ip): ?array
    {
        $reader = self::reader();

        if (! $reader) {
            return null;
        }

        try {
            $record = $reader->get($ip);
        } catch (Throwable $e) {
            Log::warning('geoip: lookup failed for '.$ip.': '.$e->getMessage());

            return null;
        }

        if (! is_array($record) || $record === []) {
            return null;
        }

        $city = self::name($record['city']['names'] ?? null);
        $region = self::name($record['subdivisions'][0]['names'] ?? null);
        $country = self::name($record['country']['names'] ?? null);
        $countryCode = $record['country']['iso_code'] ?? ($record['registered_country']['iso_code'] ?? null);
        $countryCode = is_string($countryCode) ? strtoupper($countryCode) : null;

        if ($city === null && $region === null && $country === null) {
            return null;
        }

        return [
            'city' => self::localizeCity($city),
            'region' => self::localizeCity($region),
            'country_code' => $countryCode,
            'country' => self::localizeCountry($countryCode, $country),
        ];
    }

    /** Đổi tên thành phố/tỉnh sang tiếng Việt khi có trong bảng quy đổi. */
    private static function localizeCity(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        /** @var array<string, string> $map */
        $map = (array) config('geoip.city_names', []);

        return $map[$name] ?? $name;
    }

    /** Đổi tên quốc gia sang tiếng Việt theo mã ISO. */
    private static function localizeCountry(?string $code, ?string $fallback): ?string
    {
        if ($code !== null) {
            /** @var array<string, string> $map */
            $map = (array) config('geoip.country_names', []);

            if (isset($map[$code])) {
                return $map[$code];
            }
        }

        return $fallback;
    }

    /** Tên địa danh: ưu tiên tiếng Việt, sau đó tiếng Anh. */
    private static function name(mixed $names): ?string
    {
        if (! is_array($names)) {
            return null;
        }

        foreach (['vi', 'en'] as $locale) {
            $value = $names[$locale] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private static function reader(): ?Reader
    {
        if (self::$reader instanceof Reader) {
            return self::$reader;
        }

        if (self::$unavailable || ! config('geoip.enabled', true)) {
            return null;
        }

        $path = (string) config('geoip.database');

        if ($path === '' || ! is_file($path)) {
            self::$unavailable = true;
            Log::warning('geoip: database not found at '.$path);

            return null;
        }

        try {
            return self::$reader = new Reader($path);
        } catch (Throwable $e) {
            self::$unavailable = true;
            Log::warning('geoip: cannot open database '.$path.': '.$e->getMessage());

            return null;
        }
    }
}
