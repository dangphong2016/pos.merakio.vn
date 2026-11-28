<?php

namespace App\Modules\Product\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Lưu và đọc ảnh tải lên của sản phẩm / biến thể.
 *
 * Khác với Storage disk, ảnh được ghi trực tiếp vào thư mục public
 * (mặc định public/uploads) để nginx phục vụ ngay, không cần storage:link.
 * Giá trị lưu trong DB là đường dẫn tương đối "<loại>/<tên file>".
 */
final class ImageStore
{
    public const KIND_PRODUCT = 'products';

    public const KIND_VARIANT = 'variants';

    /** Ảnh của module Cấu hình (logo cửa hàng…), thư mục SETTING_IMAGE_DIR. */
    public const KIND_SETTINGS = 'settings';

    /** Thư mục gốc tuyệt đối chứa toàn bộ file tải lên. */
    public static function rootDir(): string
    {
        $dir = trim((string) config('uploads.dir', 'public/uploads'));

        if ($dir === '') {
            $dir = 'public/uploads';
        }

        return self::isAbsolute($dir)
            ? rtrim($dir, "/\\")
            : base_path(trim(str_replace('\\', '/', $dir), '/'));
    }

    /** Thư mục con của một loại ảnh, ví dụ "products". */
    public static function kindDir(string $kind): string
    {
        $sub = (string) config("uploads.{$kind}.dir", $kind);

        return trim(str_replace('\\', '/', $sub), '/');
    }

    /** URL công khai của một loại ảnh (có thể ghi đè riêng từng loại). */
    public static function baseUrl(string $kind): string
    {
        $own = config("uploads.{$kind}.base_url");
        $url = $own ?: config('uploads.base_url');

        return rtrim((string) $url, '/');
    }

    /** Lưu file và trả về đường dẫn tương đối để ghi vào DB. */
    public static function store(UploadedFile $file, string $kind): string
    {
        $sub = self::kindDir($kind);
        $dir = self::rootDir().($sub !== '' ? DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sub) : '');

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Không tạo được thư mục ảnh: {$dir}");
        }

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg'));

        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $ext = 'jpg';
        }

        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $name = now()->format('Ymd').'-'.Str::lower(Str::random(16)).'.'.$ext;
        $file->move($dir, $name);

        return ($sub !== '' ? $sub.'/' : '').$name;
    }

    /** Xóa file nếu đường dẫn nằm trong thư mục upload (chống path traversal). */
    public static function delete(?string $stored): void
    {
        $path = self::absolutePath($stored);

        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    /** Đường dẫn tuyệt đối của một giá trị lưu trong DB, null nếu không hợp lệ. */
    public static function absolutePath(?string $stored): ?string
    {
        $stored = trim((string) $stored);

        if ($stored === '' || preg_match('#^(https?:)?//#i', $stored) || str_starts_with($stored, 'data:')) {
            return null;
        }

        $stored = ltrim(str_replace('\\', '/', $stored), '/');

        if (str_starts_with($stored, 'uploads/')) {
            $stored = substr($stored, strlen('uploads/'));
        }

        $root = realpath(self::rootDir());
        $path = self::rootDir().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $stored);

        $real = realpath($path);
        $base = $root !== false ? rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR : null;

        if ($real === false || $base === null || ! str_starts_with($real, $base)) {
            return null;
        }

        return $real;
    }

    /** URL hiển thị của ảnh; giữ nguyên URL tuyệt đối đã lưu. */
    public static function url(?string $stored, string $kind = self::KIND_PRODUCT): ?string
    {
        $stored = trim((string) $stored);

        if ($stored === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $stored) || str_starts_with($stored, 'data:')) {
            return $stored;
        }

        $stored = ltrim(str_replace('\\', '/', $stored), '/');

        if (str_starts_with($stored, 'uploads/')) {
            $stored = substr($stored, strlen('uploads/'));
        }

        return self::baseUrl($kind).'/'.$stored;
    }

    private static function isAbsolute(string $path): bool
    {
        return (bool) preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\)#', $path);
    }
}
