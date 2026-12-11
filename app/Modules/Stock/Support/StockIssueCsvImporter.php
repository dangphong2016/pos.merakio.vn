<?php

namespace App\Modules\Stock\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Đọc file CSV phiếu xuất kho thành danh sách dòng hợp lệ cho
 * StockService::issue(). Mỗi dòng dữ liệu là một dòng hàng hóa;
 * dòng lỗi được ghi nhận theo số dòng và bị bỏ qua (import từng phần
 * theo cùng cơ chế của StockReceiptCsvImporter ở trang nhập kho,
 * nhưng phiếu xuất chỉ được lập khi không còn dòng lỗi nào).
 *
 * File dùng dấu phân cách ";" (hoặc ","), UTF-8 có/không BOM.
 * Hàng hóa nhận diện theo mã (ưu tiên) hoặc tên; đơn vị xuất nhận
 * diện theo ký hiệu/tên đơn vị và phải thuộc bảng quy đổi của
 * nguyên liệu đó (đơn vị cơ sở luôn hợp lệ). Phiếu xuất không có
 * cột đơn giá — giá vốn được StockService tự tính từ giá tham chiếu.
 * Số lượng xuất cộng dồn theo từng hàng hóa không được vượt tồn kho.
 */
class StockIssueCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã nguyên liệu/sản phẩm',
        'Tên nguyên liệu/sản phẩm',
        'Loại',
        'Đơn vị xuất',
        'Số lượng xuất',
        'Ghi chú dòng',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'code' => ['ma nguyen lieu san pham', 'ma nguyen lieu', 'ma san pham', 'ma hang', 'ma nl', 'ma sp', 'ma', 'code'],
        'name' => ['ten nguyen lieu san pham', 'ten nguyen lieu', 'ten san pham', 'ten hang', 'ten nl', 'ten sp', 'ten', 'name'],
        'item_type' => ['loai', 'loai hang', 'loai hang hoa', 'item type', 'type'],
        'unit' => ['don vi xuat', 'don vi tinh', 'don vi', 'dvt', 'unit'],
        'quantity' => ['so luong xuat', 'so luong', 'sl', 'quantity', 'qty'],
        'note' => ['ghi chu dong', 'ghi chu', 'note'],
    ];

    /** @var array<string, Ingredient> */
    private array $ingredientsByCode = [];

    /** @var array<string, Ingredient> */
    private array $ingredientsByName = [];

    /** @var array<string, Product> */
    private array $productsByCode = [];

    /** @var array<string, Product> */
    private array $productsByName = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $skipped = 0;

    public function __construct()
    {
        $this->loadLookups();
    }

    /**
     * Đọc toàn bộ file, trả về các dòng hợp lệ dạng StockService::issue()
     * (cùng cấu trúc lines[] với StockIssueRequest). Nếu còn dòng lỗi,
     * caller phải hủy lập phiếu và hiển thị báo cáo lỗi.
     *
     * @return array{lines: array<int, array<string, mixed>>, errors: array<int, array{line: int, message: string}>, skipped: int, total: int}
     */
    public function parse(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $content = $path !== false ? file_get_contents($path) : false;

        if ($content === false || trim($content) === '') {
            throw new InvalidArgumentException('File CSV đang trống hoặc không đọc được.');
        }

        $content = $this->ensureUtf8($content);
        $delimiter = $this->detectDelimiter($content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        // Excel có thể ghi dòng "sep=;" ở đầu file.
        $firstLine = (string) fgets($stream);
        if (preg_match('/^sep=(.)\s*$/i', trim($firstLine), $matches)) {
            $delimiter = $matches[1];
        } else {
            rewind($stream);
        }

        $header = fgetcsv($stream, 0, $delimiter, '"', '');
        if ($header === false || $header === [null]) {
            fclose($stream);

            throw new InvalidArgumentException('Không tìm thấy dòng tiêu đề trong file CSV.');
        }

        $map = [];
        foreach ($header as $index => $label) {
            $key = $this->matchHeader((string) $label);
            if ($key !== null && ! isset($map[$key])) {
                $map[$key] = $index;
            }
        }

        $required = ['code' => 'Mã nguyên liệu/sản phẩm', 'name' => 'Tên nguyên liệu/sản phẩm', 'quantity' => 'Số lượng xuất'];
        if (! isset($map['code']) && ! isset($map['name'])) {
            $required = ['code' => 'Mã nguyên liệu/sản phẩm (hoặc Tên nguyên liệu/sản phẩm)', 'quantity' => 'Số lượng xuất'];
        } elseif (! isset($map['quantity'])) {
            unset($required['code'], $required['name']);
            $required['quantity'] = 'Số lượng xuất';
        } else {
            $required = [];
        }

        if ($required !== []) {
            fclose($stream);

            throw new InvalidArgumentException(
                'File CSV thiếu cột bắt buộc: '.implode(', ', $required)
                .'. Hãy tải file mẫu để xem đúng cấu trúc.'
            );
        }

        $lines = [];
        $line = 1;
        $rowCount = 0;

        // Cộng dồn số lượng xuất theo hàng hóa (đơn vị cơ sở) để chặn
        // xuất vượt tồn ngay tại bước đọc file, trước khi lập phiếu.
        $requestedBase = [];

        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if (! is_array($row) || $this->isBlankRow($row)) {
                continue;
            }

            if (++$rowCount > self::MAX_ROWS) {
                fclose($stream);

                throw new InvalidArgumentException(
                    'File có nhiều hơn '.self::MAX_ROWS.' dòng dữ liệu. Hãy chia nhỏ file rồi nhập lại.'
                );
            }

            $parsed = $this->parseRow($row, $map, $line, $requestedBase);
            if ($parsed !== null) {
                $lines[] = $parsed;
            }
        }

        fclose($stream);

        return [
            'lines' => $lines,
            'errors' => $this->errors,
            'skipped' => $this->skipped,
            'total' => $rowCount,
        ];
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     * @param  array<string, float>  $requestedBase  Cộng dồn số lượng (đơn vị cơ sở) theo hàng hóa, truyền theo tham chiếu.
     * @return array<string, mixed>|null
     */
    private function parseRow(array $row, array $map, int $line, array &$requestedBase): ?array
    {
        $value = function (string $key) use ($row, $map): string {
            if (! isset($map[$key])) {
                return '';
            }

            return trim((string) ($row[$map[$key]] ?? ''));
        };

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('code')) ?? '', 'UTF-8');
        $name = $value('name');

        if ($code === '' && $name === '') {
            $this->fail($line, 'Thiếu mã và tên nguyên liệu/sản phẩm.');

            return null;
        }

        if (mb_strlen($code) > 50) {
            $this->fail($line, 'Mã hàng hóa vượt quá 50 ký tự.');

            return null;
        }

        if (mb_strlen($name) > 150) {
            $this->fail($line, 'Tên hàng hóa vượt quá 150 ký tự.');

            return null;
        }

        $type = $this->resolveType($value('item_type'), $code);
        if ($type === null) {
            $this->fail($line, 'Loại hàng hóa không hợp lệ. Dùng "Nguyên liệu" hoặc "Sản phẩm".');

            return null;
        }

        $quantity = $this->toNumber($value('quantity'));
        if ($quantity === null || $quantity <= 0 || $quantity > 999999999) {
            $this->fail($line, 'Số lượng xuất không hợp lệ (phải là số lớn hơn 0).');

            return null;
        }

        $note = $value('note');
        if (mb_strlen($note) > 255) {
            $this->fail($line, 'Ghi chú dòng vượt quá 255 ký tự.');

            return null;
        }

        if ($type === 'product') {
            $product = $this->resolveProduct($code, $name, $line);
            if (! $product) {
                return null;
            }

            $key = 'product:'.$product->id;
            $requestedBase[$key] = ($requestedBase[$key] ?? 0.0) + $quantity;
            $stock = (float) $product->stock_quantity;

            if ($requestedBase[$key] > $stock + 0.0001) {
                $this->fail($line, "Sản phẩm \"{$product->name}\" không đủ tồn kho: còn "
                    .Ingredient::formatQuantity($stock, 4).' phần, tổng cần xuất '.Ingredient::formatQuantity($requestedBase[$key], 4).' phần.');

                return null;
            }

            return [
                'item_type' => 'product',
                'ingredient_id' => null,
                'product_id' => (int) $product->id,
                'unit_id' => null,
                'quantity' => $quantity,
                'note' => $note !== '' ? $note : null,
            ];
        }

        $ingredient = $this->resolveIngredient($code, $name, $line);
        if (! $ingredient) {
            return null;
        }

        $resolved = $this->resolveUnit($ingredient, $value('unit'), $line);
        if ($resolved === null) {
            return null;
        }

        [$unitId, $factor] = $resolved;
        $baseQuantity = round($quantity * $factor, 4);

        $key = 'ingredient:'.$ingredient->id;
        $requestedBase[$key] = ($requestedBase[$key] ?? 0.0) + $baseQuantity;
        $stock = (float) $ingredient->stock_quantity;

        if ($requestedBase[$key] > $stock + 0.0001) {
            $unitSymbol = $ingredient->unitSymbol;
            $this->fail($line, "Nguyên liệu \"{$ingredient->name}\" không đủ tồn kho: còn "
                .Ingredient::formatQuantity($stock, 4)." {$unitSymbol}, tổng cần xuất "
                .Ingredient::formatQuantity($requestedBase[$key], 4)." {$unitSymbol}.");

            return null;
        }

        return [
            'item_type' => 'ingredient',
            'ingredient_id' => (int) $ingredient->id,
            'product_id' => null,
            'unit_id' => $unitId,
            'quantity' => $quantity,
            'note' => $note !== '' ? $note : null,
        ];
    }

    /** "Nguyên liệu"/"ingredient" => ingredient; "Sản phẩm"/"product" => product; trống => theo mã thuộc nguyên liệu hay sản phẩm. */
    private function resolveType(string $raw, string $code): ?string
    {
        $key = $this->key($raw);

        if ($key === '') {
            if ($code !== '' && isset($this->productsByCode[$this->key($code)]) && ! isset($this->ingredientsByCode[$this->key($code)])) {
                return 'product';
            }

            return 'ingredient';
        }

        if (in_array($key, ['nguyen lieu', 'nl', 'ingredient', 'nguyen lieu pha che'], true)) {
            return 'ingredient';
        }

        if (in_array($key, ['san pham', 'sp', 'product', 'san pham direct', 'direct'], true)) {
            return 'product';
        }

        return null;
    }

    private function resolveIngredient(string $code, string $name, int $line): ?Ingredient
    {
        if ($code !== '') {
            $ingredient = $this->ingredientsByCode[$this->key($code)] ?? null;
            if (! $ingredient) {
                $this->fail($line, "Mã nguyên liệu \"{$code}\" không tồn tại.");

                return null;
            }

            return $ingredient;
        }

        $ingredient = $this->ingredientsByName[$this->key($name)] ?? null;
        if (! $ingredient) {
            $this->fail($line, "Nguyên liệu \"{$name}\" không tồn tại.");

            return null;
        }

        return $ingredient;
    }

    private function resolveProduct(string $code, string $name, int $line): ?Product
    {
        if ($code !== '') {
            $product = $this->productsByCode[$this->key($code)] ?? null;
            if (! $product) {
                $this->fail($line, "Mã sản phẩm \"{$code}\" không tồn tại.");

                return null;
            }
        } else {
            $product = $this->productsByName[$this->key($name)] ?? null;
            if (! $product) {
                $this->fail($line, "Sản phẩm \"{$name}\" không tồn tại.");

                return null;
            }
        }

        if (! $product->isDirect()) {
            $this->fail($line, "Sản phẩm \"{$product->name}\" không phải loại bán trực tiếp (direct) nên không xuất kho được.");

            return null;
        }

        if (! $product->is_active) {
            $this->fail($line, "Sản phẩm \"{$product->name}\" đang tạm ẩn nên không xuất kho được.");

            return null;
        }

        return $product;
    }

    /**
     * Đơn vị xuất để trống => đơn vị cơ sở. Đơn vị khác phải nằm trong
     * bảng quy đổi của nguyên liệu (kiểm tra giống StockIssueRequest).
     *
     * @return array{0: int, 1: float}|null  [unit_id, hệ số quy đổi về đơn vị cơ sở]
     */
    private function resolveUnit(Ingredient $ingredient, string $raw, int $line): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [(int) $ingredient->unit_id, 1.0];
        }

        $key = $this->key($raw);
        $base = $ingredient->baseUnit;

        if ($key === $this->key($base?->symbol ?? '') || $key === $this->key($base?->name ?? '')) {
            return [(int) $ingredient->unit_id, 1.0];
        }

        foreach ($ingredient->conversions as $conversion) {
            $unit = $conversion->unit;
            if ($unit && ($key === $this->key($unit->symbol) || $key === $this->key($unit->name))) {
                return [(int) $conversion->unit_id, (float) $conversion->conversion_factor];
            }
        }

        $allowed = $ingredient->conversions
            ->map(fn ($conversion) => $conversion->unit?->symbol)
            ->filter()
            ->unique()
            ->values()
            ->all();
        $allowed[] = $ingredient->unitSymbol;
        $allowed = array_values(array_unique(array_filter($allowed)));

        $this->fail(
            $line,
            "Đơn vị \"{$raw}\" không thuộc nguyên liệu \"{$ingredient->name}\". "
            .'Đơn vị xuất được phép: '.implode(', ', $allowed).'.'
        );

        return null;
    }

    /** Số kiểu Việt Nam: "1.000,5" / "1000.5" / "25.000" / "25,5". */
    private function toNumber(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0.0;
        }

        $raw = str_replace(["\u{00A0}", ' ', 'đ', 'Đ', '₫'], '', $raw);
        $raw = preg_replace('/[^0-9,.\-]/u', '', $raw) ?? '';

        if ($raw === '' || $raw === '-' || $raw === '.' || $raw === ',') {
            return null;
        }

        $hasDot = str_contains($raw, '.');
        $hasComma = str_contains($raw, ',');

        if ($hasDot && $hasComma) {
            if (strrpos($raw, ',') > strrpos($raw, '.')) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } else {
                $raw = str_replace(',', '', $raw);
            }
        } elseif ($hasComma) {
            $raw = substr_count($raw, ',') > 1
                ? str_replace(',', '', $raw)
                : str_replace(',', '.', $raw);
        } elseif ($hasDot && preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
            $raw = str_replace('.', '', $raw);
        }

        return is_numeric($raw) ? (float) $raw : null;
    }

    private function fail(int $line, string $message): void
    {
        $this->skipped++;

        if (count($this->errors) < 200) {
            $this->errors[] = ['line' => $line, 'message' => $message];
        }
    }

    /** @param array<int, string|null> $row */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function detectDelimiter(string $content): string
    {
        $firstLine = strstr($content, "\n", true);
        if ($firstLine === false) {
            $firstLine = $content;
        }

        $semicolons = substr_count($firstLine, ';');
        $commas = substr_count($firstLine, ',');

        if ($semicolons === 0 && $commas === 0) {
            throw new InvalidArgumentException(
                'Không nhận diện được dấu phân cách. File CSV cần dùng dấu ";" hoặc "," giữa các cột.'
            );
        }

        return $semicolons >= $commas ? ';' : ',';
    }

    private function ensureUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        if (in_array('CP1258', mb_list_encodings(), true)) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'CP1258');
            if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    /** Chuẩn hóa tên cột / giá trị để so khớp: bỏ dấu, chữ thường, gộp khoảng trắng. */
    private function key(?string $value): string
    {
        $value = Str::ascii(Str::lower(trim((string) $value)));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim($value);
    }

    private function matchHeader(string $label): ?string
    {
        $key = $this->key($label);

        if ($key === '') {
            return null;
        }

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            if (in_array($key, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    private function loadLookups(): void
    {
        $ingredients = Ingredient::query()
            ->where('is_active', true)
            ->with(['baseUnit', 'conversions.unit'])
            ->get();

        foreach ($ingredients as $ingredient) {
            $this->ingredientsByCode[$this->key($ingredient->code)] = $ingredient;
            $this->ingredientsByName[$this->key($ingredient->name)] = $ingredient;
        }

        $products = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->get();

        foreach ($products as $product) {
            $this->productsByCode[$this->key($product->code)] = $product;
            $this->productsByName[$this->key($product->name)] = $product;
        }
    }
}
