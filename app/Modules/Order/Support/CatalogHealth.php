<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;

/**
 * Kiểm tra nhanh xem menu POS có món nào hiển thị được hay không.
 *
 * Menu ở màn gọi món chỉ lấy danh mục đang bật (product_categories.is_active)
 * và sản phẩm đang bật (products.is_active) có ít nhất một biến thể đang bán.
 * Nếu người quản trị tắt hết danh mục hoặc tắt hết sản phẩm thì nhân viên mở
 * đơn sẽ thấy menu trống mà không rõ lý do, nên board POS hiển thị cảnh báo
 * dựa trên kết quả của lớp này.
 */
class CatalogHealth
{
    /**
     * @return array{
     *     ok: bool,
     *     reason: string|null,
     *     title: string,
     *     message: string,
     *     counts: array<string, int>,
     *     summary: string,
     *     can_fix: bool,
     *     fix_url: string|null,
     *     fix_label: string|null
     * }
     */
    public static function check(): array
    {
        $categoryTotal = ProductCategory::query()->count();
        $categoryActive = ProductCategory::query()->where('is_active', true)->count();
        $productTotal = Product::query()->count();
        $productActive = Product::query()->where('is_active', true)->count();

        // Sản phẩm thực sự lọt vào catalog của màn gọi món.
        $sellable = Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true));

        $sellableCount = (clone $sellable)->count();

        // Trong số đó, bao nhiêu món bấm chọn được (có biến thể đang bán).
        $pricedCount = $sellableCount > 0
            ? (clone $sellable)->whereHas('variants', fn ($query) => $query->where('is_active', true))->count()
            : 0;

        $counts = [
            'categories_total' => $categoryTotal,
            'categories_active' => $categoryActive,
            'products_total' => $productTotal,
            'products_active' => $productActive,
            'sellable' => $sellableCount,
            'priced' => $pricedCount,
        ];

        // Dòng tóm tắt ngắn để trang quản trị hiển thị tình hình thực đơn.
        $summary = sprintf(
            'Danh mục %d/%d đang bật · Sản phẩm %d/%d đang bật · %d món bán được',
            $categoryActive,
            $categoryTotal,
            $productActive,
            $productTotal,
            $pricedCount,
        );

        $reason = null;

        if ($sellableCount === 0) {
            $reason = match (true) {
                $categoryTotal === 0 => 'no_categories',
                $categoryActive === 0 => 'categories_off',
                $productTotal === 0 => 'no_products',
                $productActive === 0 => 'products_off',
                default => 'products_hidden',
            };
        } elseif ($pricedCount === 0) {
            $reason = 'no_price';
        }

        if ($reason === null) {
            return [
                'ok' => true,
                'reason' => null,
                'title' => '',
                'message' => '',
                'counts' => $counts,
                'summary' => $summary,
                'can_fix' => false,
                'fix_url' => null,
                'fix_label' => null,
            ];
        }

        $fix = self::fixLink($reason);
        $user = auth()->user();

        return [
            'ok' => false,
            'reason' => $reason,
            'title' => self::title($reason),
            'message' => self::message($reason, $counts),
            'counts' => $counts,
            'summary' => $summary,
            'can_fix' => (bool) $user?->isAdmin(),
            'fix_url' => $fix['url'] ?? null,
            'fix_label' => $fix['label'] ?? null,
        ];
    }

    private static function title(string $reason): string
    {
        return match ($reason) {
            'no_categories', 'categories_off' => 'Thực đơn POS đang trống: không có danh mục món nào đang bật',
            'no_products', 'products_off' => 'Thực đơn POS đang trống: không có sản phẩm nào đang bật',
            'products_hidden' => 'Thực đơn POS đang trống: sản phẩm đang bật nhưng danh mục đã tắt',
            'no_price' => 'Món trong thực đơn chưa có giá bán',
            default => 'Thực đơn POS đang trống',
        };
    }

    /**
     * @param  array<string, int>  $counts
     */
    private static function message(string $reason, array $counts): string
    {
        return match ($reason) {
            'no_categories' => 'Hệ thống chưa có danh mục món nào. Nhân viên không thể chọn món cho đơn.',
            'categories_off' => "Toàn bộ {$counts['categories_total']} danh mục món đang tắt nên menu không hiển thị món nào.",
            'no_products' => 'Hệ thống chưa có sản phẩm nào trong thực đơn. Nhân viên không thể chọn món cho đơn.',
            'products_off' => "Toàn bộ {$counts['products_total']} sản phẩm đang tắt nên menu không hiển thị món nào.",
            'products_hidden' => "{$counts['products_active']} sản phẩm đang bật nhưng tất cả đều nằm trong danh mục đã tắt, nên không hiện trong menu.",
            'no_price' => "{$counts['sellable']} món hiện trong menu nhưng chưa có biến thể/giá bán đang bật nên không thêm vào đơn được.",
            default => 'Thực đơn POS không có món nào hiển thị được.',
        };
    }

    /**
     * @return array{url: string, label: string}|null
     */
    private static function fixLink(string $reason): ?array
    {
        if (! auth()->user()?->isAdmin()) {
            return null; // Nhân viên vào route admin sẽ bị 403 -> chỉ hiện lời nhắc báo quản trị viên.
        }

        return match ($reason) {
            'no_categories', 'categories_off' => [
                'url' => route('admin.products.categories.index'),
                'label' => 'Mở quản lý danh mục',
            ],
            default => [
                'url' => route('admin.products.index'),
                'label' => 'Mở quản lý sản phẩm',
            ],
        };
    }
}
