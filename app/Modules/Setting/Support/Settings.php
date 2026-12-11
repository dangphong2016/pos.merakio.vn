<?php

namespace App\Modules\Setting\Support;

use App\Modules\Product\Support\ImageStore;
use App\Modules\Setting\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Đọc/ghi cấu hình POS.
 *
 * - Chỉ các giá trị đã ghi đè nằm trong bảng settings.
 * - Toàn bộ map key => value được cache để mỗi request không phải truy vấn lại.
 * - applyToConfig() ghi đè các đường dẫn config đã khai báo trong SettingSchema,
 *   nhờ vậy code cũ dùng config('pos.*') / config('loyalty.*') nhận giá trị mới.
 */
final class Settings
{
    private const CACHE_KEY = 'pos.settings.values';

    /** @var array<string, string>|null */
    private static ?array $memo = null;

    /**
     * Toàn bộ giá trị đã ghi đè (key => giá trị chuỗi).
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return self::$memo = $cached;
            }

            $values = Setting::query()->pluck('value', 'key')
                ->map(fn ($value) => (string) $value)
                ->all();

            Cache::forever(self::CACHE_KEY, $values);

            return self::$memo = $values;
        } catch (Throwable) {
            // Bảng chưa migrate hoặc cache/DB chưa sẵn sàng: dùng mặc định.
            return self::$memo = [];
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::all()[$key] ?? null;

        return $value === null ? $default : $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::all()[$key] ?? null;

        return $value === null ? $default : ($value === '1' || $value === 'true');
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::all()[$key] ?? null;

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public static function float(string $key, float $default = 0.0): float
    {
        $value = self::all()[$key] ?? null;

        return $value === null || $value === '' ? $default : (float) $value;
    }

    /** Giá trị đang dùng của một trường: DB (nếu có) hoặc mặc định trong schema. */
    public static function valueOf(string $key): ?string
    {
        $override = self::all()[$key] ?? null;

        if ($override !== null) {
            return $override;
        }

        $field = SettingSchema::field($key);

        return $field ? SettingSchema::defaultValue($field) : null;
    }

    /**
     * Giá trị của cả nhóm để render form (đã trộn mặc định).
     *
     * @return array<string, string|null>
     */
    public static function valuesForGroup(string $group): array
    {
        $values = [];

        foreach (SettingSchema::fields($group) as $key => $field) {
            $values[$key] = self::valueOf($key);
        }

        return $values;
    }

    /**
     * Danh sách lựa chọn động cho một field (ví dụ danh sách kho), nếu có.
     *
     * @return array<string, string>|null
     */
    public static function optionsFor(string $key): ?array
    {
        $field = SettingSchema::field($key);

        return $field ? SettingSchema::dynamicOptions($field) : null;
    }

    /**
     * Ghi một loạt giá trị. Giá trị null = xoá ghi đè (quay về mặc định).
     *
     * @param  array<string, string|null>  $values
     */
    public static function put(array $values, ?int $userId = null): void
    {
        $fields = SettingSchema::fields();

        DB::transaction(function () use ($values, $fields, $userId) {
            foreach ($values as $key => $value) {
                $field = $fields[$key] ?? null;

                if ($field === null) {
                    continue;
                }

                if ($value === null) {
                    Setting::query()->where('key', $key)->delete();

                    continue;
                }

                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $value,
                        'group_key' => $field['group'],
                        'type' => $field['type'],
                        'updated_by' => $userId,
                    ],
                );
            }
        });

        self::flush();
    }

    /** Xoá toàn bộ ghi đè của một nhóm. */
    public static function resetGroup(string $group): void
    {
        Setting::query()->where('group_key', $group)->delete();

        self::flush();
    }

    public static function flush(): void
    {
        self::$memo = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // bỏ qua: lần đọc sau sẽ tự nạp lại
        }
    }

    /** URL công khai của một ảnh cấu hình (logo…), null nếu chưa có. */
    public static function imageUrl(string $key): ?string
    {
        return ImageStore::url((string) self::get($key, ''), ImageStore::KIND_SETTINGS);
    }

    /**
     * Ghi đè config bằng các giá trị đã lưu (chỉ key có mapping "config").
     * Bỏ qua an toàn khi bảng settings chưa tồn tại (lúc migrate/lần cài đầu).
     */
    public static function applyToConfig(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $values = self::all();

        if ($values === []) {
            return;
        }

        foreach (SettingSchema::fields() as $key => $field) {
            $path = $field['config'] ?? null;

            if ($path === null || ! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key];

            // Field có chọn "trống = mặc định hệ thống" (kho mặc định POS):
            // giá trị rỗng phải ghi null vào config thay vì chuỗi rỗng.
            if ($value === '' && ! empty($field['empty_option'])) {
                config([$path => null]);

                continue;
            }

            config([$path => self::castForConfig($field, $value)]);
        }
    }

    private static function castForConfig(array $field, string $value): mixed
    {
        return match ($field['type']) {
            SettingSchema::TYPE_TOGGLE => $value === '1',
            SettingSchema::TYPE_MONEY, SettingSchema::TYPE_NUMBER => (int) $value,
            SettingSchema::TYPE_PERCENT => (float) $value,
            default => $value,
        };
    }
}
