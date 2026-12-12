<?php

namespace App\Modules\Product\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Product\Models\ProductVariantRecipe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập sản phẩm & biến thể từ file CSV.
 *
 * Mỗi dòng là một biến thể; các dòng cùng mã (hoặc cùng tên nếu để trống mã)
 * được gom thành một sản phẩm. Cột "Công thức" chỉ dùng cho sản phẩm dạng
 * pha chế, định dạng "Tên nguyên liệu=10 g; Nguyên liệu khác=20 ml".
 *
 * Dòng lỗi bị bỏ qua và báo theo số dòng; các dòng hợp lệ vẫn được lưu.
 */
class ProductCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã sản phẩm',
        'Tên sản phẩm',
        'Danh mục món',
        'Dạng sản phẩm',
        'Mô tả',
        'Thứ tự',
        'Trạng thái',
        'Tên biến thể',
        'Giá bán',
        'Trạng thái biến thể',
        'Công thức',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'code' => ['ma san pham', 'ma sp', 'ma mon', 'ma', 'code'],
        'name' => ['ten san pham', 'ten sp', 'ten mon', 'ten', 'name'],
        'category' => ['danh muc mon', 'danh muc', 'nhom mon', 'nhom', 'category'],
        'type' => ['dang san pham', 'dang mon', 'dang', 'loai', 'kieu san pham', 'type'],
        'description' => ['mo ta', 'description', 'ghi chu', 'note'],
        'sort_order' => ['thu tu', 'thu tu hien thi', 'sort order', 'sort', 'uu tien'],
        'is_active' => ['trang thai', 'status', 'active', 'kich hoat'],
        'variant_name' => ['ten bien the', 'bien the', 'size', 'ten size', 'variant', 'variant name'],
        'price' => ['gia ban', 'don gia', 'gia', 'price'],
        'variant_active' => ['trang thai bien the', 'trang thai size', 'trang thai variant', 'variant status'],
        'recipes' => ['cong thuc', 'dinh luong', 'recipe', 'recipes', 'nguyen lieu', 'thanh phan'],
    ];

    /** @var array<string, ProductCategory> */
    private array $categoriesByKey = [];

    /** @var array<string, Ingredient> */
    private array $ingredientsByKey = [];

    /** @var array<string, Unit> */
    private array $unitsByKey = [];

    /** @var array<string, true> Mã đã dùng trong file này. */
    private array $reservedCodes = [];

    /** @var array<string, array<string, mixed>> Sản phẩm đang gom theo khóa. */
    private array $drafts = [];

    /** @var array<string, array<string, int>> Biến thể đã lưu, theo sản phẩm. */
    private array $seenVariants = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $created = 0;

    private int $updated = 0;

    private int $variants = 0;

    private int $skipped = 0;

    private int $rows = 0;

    public function __construct(
        private readonly bool $autoCreateCategory = false,
        private readonly bool $updateExisting = false,
    ) {
        $this->loadLookups();
    }

    /**
     * @return array{created: int, updated: int, variants: int, total: int, skipped: int, errors: array<int, array{line: int, message: string}>}
     */
    public function import(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $content = $path !== false ? file_get_contents($path) : false;

        if ($content === false || trim($content) === '') {
            throw new InvalidArgumentException('File CSV đang trống hoặc không đọc được.');
        }

        $content = $this->ensureUtf8($content);
        // Chuẩn hóa xuống dòng để số dòng báo lỗi ổn định.
        $content = str_replace(["\r\n", "\r"], "\n", $content);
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

        $missing = [];
        foreach ([
            'name' => 'Tên sản phẩm',
            'category' => 'Danh mục món',
            'variant_name' => 'Tên biến thể',
            'price' => 'Giá bán',
        ] as $key => $label) {
            if (! isset($map[$key])) {
                $missing[] = $label;
            }
        }

        if ($missing !== []) {
            fclose($stream);

            throw new InvalidArgumentException(
                'File CSV thiếu cột bắt buộc: '.implode(', ', $missing)
                .'. Hãy tải file mẫu để xem đúng cấu trúc.'
            );
        }

        $line = 1;

        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if (! is_array($row) || $this->isBlankRow($row)) {
                continue;
            }

            if (++$this->rows > self::MAX_ROWS) {
                fclose($stream);

                throw new InvalidArgumentException(
                    'File có nhiều hơn '.self::MAX_ROWS.' dòng dữ liệu. Hãy chia nhỏ file rồi nhập lại.'
                );
            }

            $this->importRow($row, $map, $line);
        }

        fclose($stream);

        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'variants' => $this->variants,
            'skipped' => $this->skipped,
            'total' => $this->rows,
            'errors' => $this->errors,
        ];
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     */
    private function importRow(array $row, array $map, int $line): void
    {
        $value = function (string $key) use ($row, $map): string {
            if (! isset($map[$key])) {
                return '';
            }

            return trim((string) ($row[$map[$key]] ?? ''));
        };

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('code')) ?? '', 'UTF-8');
        $name = $value('name');

        if ($code !== '') {
            $key = 'code:'.$code;
        } elseif ($name !== '') {
            $key = 'name:'.$this->key($name);
        } else {
            $this->fail($line, 'Thiếu mã hoặc tên sản phẩm.');

            return;
        }

        $draft = $this->drafts[$key] ?? null;

        if ($draft === null) {
            $draft = $this->beginDraft($key, $code, $name, $value, $line);

            if ($draft === null) {
                return;
            }
        } elseif (! $this->mergeDraft($draft, $value, $line)) {
            return;
        }

        $variantName = $value('variant_name');
        if ($variantName === '') {
            $this->fail($line, 'Thiếu tên biến thể.');

            return;
        }
        if (mb_strlen($variantName) > 100) {
            $this->fail($line, 'Tên biến thể vượt quá 100 ký tự.');

            return;
        }

        $price = $this->toNumber($value('price'));
        if ($price === null || $price < 0 || $price > 999999999) {
            $this->fail($line, 'Giá bán không hợp lệ (phải là số từ 0 trở lên).');

            return;
        }

        $variantActive = $this->resolveStatus($value('variant_active'));
        if ($variantActive === null) {
            $this->fail($line, 'Trạng thái biến thể không hợp lệ. Dùng "Đang bán" hoặc "Tạm ẩn".');

            return;
        }

        $variantKey = mb_strtolower($variantName);
        if (isset($this->seenVariants[$key][$variantKey])) {
            $this->fail(
                $line,
                "Biến thể \"{$variantName}\" bị trùng với dòng {$this->seenVariants[$key][$variantKey]} của cùng sản phẩm."
            );

            return;
        }

        /** @var Product|null $product */
        $product = $draft['product'];
        $existingVariant = null;

        if ($product) {
            $existingVariant = ProductVariant::withTrashed()
                ->where('product_id', $product->id)
                ->where('name', $variantName)
                ->first();
        }

        // null = giữ nguyên công thức hiện có (khi cập nhật biến thể đã có).
        $recipes = null;

        if ($draft['type'] === Product::TYPE_RECIPE) {
            $recipeRaw = $value('recipes');

            if ($recipeRaw !== '') {
                $recipes = $this->parseRecipes($recipeRaw, $line);

                if ($recipes === null) {
                    return;
                }
            } elseif (! $existingVariant) {
                $this->fail($line, "Biến thể \"{$variantName}\" cần ít nhất một nguyên liệu trong cột Công thức.");

                return;
            }
        }

        $isNewProduct = $product === null;
        $wasCounted = (bool) $draft['counted'];

        try {
            [$product, $variant] = DB::transaction(function () use ($draft, $existingVariant, $variantName, $price, $variantActive, $recipes) {
                /** @var Product|null $product */
                $product = $draft['product'];

                $payload = [
                    'code' => $draft['code'],
                    'name' => $draft['name'],
                    'product_category_id' => $draft['category_id'],
                    'type' => $draft['type'],
                    'description' => $draft['description'] !== '' ? $draft['description'] : null,
                    'sort_order' => $draft['sort_order'],
                    'is_active' => $draft['is_active'],
                ];

                if ($product === null) {
                    $product = Product::create($payload);
                } else {
                    // Chỉ cập nhật thông tin mô tả; không đụng tới tồn kho.
                    $product->update($payload);
                }

                $variant = $existingVariant;

                if ($variant) {
                    if ($variant->trashed()) {
                        $variant->restore();
                    }

                    $variant->update([
                        'price' => number_format($price, 2, '.', ''),
                        'is_active' => $variantActive,
                    ]);
                } else {
                    $variant = new ProductVariant(['name' => $variantName]);
                    $variant->product_id = $product->id;
                    $variant->price = number_format($price, 2, '.', '');
                    $variant->is_active = $variantActive;
                    $variant->sort_order = (int) ProductVariant::withTrashed()
                        ->where('product_id', $product->id)
                        ->max('sort_order') + 1;
                    $variant->save();
                }

                if (is_array($recipes)) {
                    $this->syncRecipes($variant, $recipes);
                }

                return [$product, $variant];
            });
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được sản phẩm: '.$e->getMessage());

            return;
        }

        $draft['product'] = $product;

        if (! $wasCounted) {
            $draft['counted'] = true;

            if ($isNewProduct) {
                $this->created++;
            } else {
                $this->updated++;
            }
        }

        $this->variants++;
        $this->seenVariants[$key][$variantKey] = $line;
        $this->drafts[$key] = $draft;
    }

    /**
     * Tạo bản nháp sản phẩm từ dòng đầu tiên của một sản phẩm.
     *
     * @param  callable(string): string  $value
     * @return array<string, mixed>|null
     */
    private function beginDraft(string $key, string $code, string $name, callable $value, int $line): ?array
    {
        if (mb_strlen($code) > 50) {
            $this->fail($line, 'Mã sản phẩm vượt quá 50 ký tự.');

            return null;
        }

        $existing = null;

        if ($code !== '') {
            $existing = Product::withTrashed()->where('code', $code)->first();

            if ($existing && $existing->trashed()) {
                $this->fail($line, "Mã \"{$code}\" thuộc sản phẩm đã lưu trữ. Hãy khôi phục sản phẩm đó trước khi nhập.");

                return null;
            }

            if ($existing && ! $this->updateExisting) {
                $this->fail($line, "Mã \"{$code}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

                return null;
            }

            if (isset($this->reservedCodes[$code])) {
                $this->fail($line, "Mã \"{$code}\" bị trùng với một dòng khác trong file.");

                return null;
            }
        }

        if ($name === '') {
            if (! $existing) {
                $this->fail($line, 'Thiếu tên sản phẩm.');

                return null;
            }

            $name = $existing->name;
        }

        if (mb_strlen($name) > 150) {
            $this->fail($line, 'Tên sản phẩm vượt quá 150 ký tự.');

            return null;
        }

        $category = $this->resolveCategory($value('category'), $line, $existing);

        if (! $category) {
            return null;
        }

        $type = $this->resolveType($value('type'));

        if ($type === null) {
            $this->fail($line, 'Dạng sản phẩm không hợp lệ. Dùng "Pha chế", "Bán trực tiếp" hoặc "Không quản kho".');

            return null;
        }

        if ($type === '' && $existing) {
            $type = $existing->type;
        }

        $type = $type === '' ? Product::TYPE_RECIPE : $type;

        if ($existing && $type !== $existing->type) {
            $this->fail($line, 'Không thể đổi dạng sản phẩm của sản phẩm đã có qua file CSV.');

            return null;
        }

        $description = $value('description');
        if (mb_strlen($description) > 2000) {
            $this->fail($line, 'Mô tả vượt quá 2000 ký tự.');

            return null;
        }

        if ($description === '' && $existing) {
            $description = (string) $existing->description;
        }

        $sortRaw = $value('sort_order');
        $sortOrder = null;

        if ($sortRaw !== '') {
            if (! preg_match('/^\d+$/', $sortRaw) || (int) $sortRaw > 9999) {
                $this->fail($line, 'Thứ tự phải là số nguyên từ 0 đến 9999.');

                return null;
            }

            $sortOrder = (int) $sortRaw;
        }

        if ($sortOrder === null) {
            $sortOrder = $existing
                ? (int) $existing->sort_order
                : (int) Product::withTrashed()->max('sort_order') + 1;
        }

        $isActive = $this->resolveStatus($value('is_active'));
        if ($isActive === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Đang bán" hoặc "Tạm ẩn".');

            return null;
        }

        if ($value('is_active') === '' && $existing) {
            $isActive = (bool) $existing->is_active;
        }

        if ($code === '') {
            $code = $this->nextProductCode();
        }

        $this->reservedCodes[$code] = true;

        $draft = [
            'key' => $key,
            'product' => $existing,
            'code' => $code,
            'name' => $name,
            'category_id' => (int) $category->id,
            'type' => $type,
            'description' => $description,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'counted' => false,
        ];

        $this->drafts[$key] = $draft;

        return $draft;
    }

    /**
     * Đối chiếu dòng tiếp theo của cùng sản phẩm với dòng đầu tiên.
     *
     * @param  array<string, mixed>  $draft
     * @param  callable(string): string  $value
     */
    private function mergeDraft(array $draft, callable $value, int $line): bool
    {
        $name = $value('name');
        if ($name !== '' && $name !== $draft['name']) {
            $this->fail($line, "Tên sản phẩm \"{$name}\" không khớp với dòng đầu tiên (\"{$draft['name']}\").");

            return false;
        }

        $categoryRaw = $value('category');
        if ($categoryRaw !== '') {
            $category = $this->findCategory($categoryRaw);

            if (! $category) {
                $this->fail($line, "Danh mục \"{$categoryRaw}\" không tồn tại.");

                return false;
            }

            if ((int) $category->id !== (int) $draft['category_id']) {
                $this->fail($line, 'Danh mục món không khớp với dòng đầu tiên của cùng sản phẩm.');

                return false;
            }
        }

        $type = $this->resolveType($value('type'));

        if ($type === null) {
            $this->fail($line, 'Dạng sản phẩm không hợp lệ.');

            return false;
        }

        if ($type !== '' && $type !== $draft['type']) {
            $this->fail($line, 'Dạng sản phẩm không khớp với dòng đầu tiên của cùng sản phẩm.');

            return false;
        }

        return true;
    }

    /**
     * @param  array<int, array{ingredient_id: int, unit_id: int, quantity: string, base_quantity: string}>  $rows
     */
    private function syncRecipes(ProductVariant $variant, array $rows): void
    {
        $variant->recipes()->delete();

        foreach ($rows as $row) {
            ProductVariantRecipe::create([
                'product_variant_id' => $variant->id,
                'ingredient_id' => $row['ingredient_id'],
                'unit_id' => $row['unit_id'],
                'quantity' => $row['quantity'],
                'base_quantity' => $row['base_quantity'],
            ]);
        }
    }

    /**
     * "Trà đen=5 g; Đường=20 g" — đơn vị bỏ trống thì dùng đơn vị cơ sở.
     *
     * @return array<int, array{ingredient_id: int, unit_id: int, quantity: string, base_quantity: string}>|null
     */
    private function parseRecipes(string $raw, int $line): ?array
    {
        $parts = preg_split('/[;\n]+/u', $raw) ?: [];
        $rows = [];
        $seen = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if (! preg_match('/^(.+?)\s*=\s*([0-9][0-9.,]*)\s*(.*)$/u', $part, $matches)) {
                $this->fail($line, "Không đọc được công thức \"{$part}\". Định dạng đúng: Tên nguyên liệu=10 g.");

                return null;
            }

            $ingredient = $this->ingredientsByKey[$this->key($matches[1])] ?? null;

            if (! $ingredient) {
                $names = Ingredient::query()->orderBy('name')->limit(12)->pluck('name')->implode(', ');
                $this->fail($line, "Nguyên liệu \"{$matches[1]}\" không tồn tại. Một số nguyên liệu đang có: {$names}.");

                return null;
            }

            $unitRaw = trim($matches[3]);
            $unit = $unitRaw === ''
                ? $ingredient->baseUnit
                : ($this->unitsByKey[$this->key($unitRaw)] ?? null);

            if (! $unit) {
                $this->fail($line, "Đơn vị \"{$unitRaw}\" không tồn tại.");

                return null;
            }

            $factor = null;

            if ((int) $unit->id === (int) $ingredient->unit_id) {
                $factor = 1.0;
            } else {
                $conversion = $ingredient->conversions->firstWhere('unit_id', (int) $unit->id);

                if ($conversion && (float) $conversion->conversion_factor > 0) {
                    $factor = (float) $conversion->conversion_factor;
                }
            }

            if ($factor === null) {
                $this->fail($line, "Đơn vị \"{$unit->symbol}\" không thuộc nguyên liệu \"{$ingredient->name}\".");

                return null;
            }

            if (isset($seen[$ingredient->id])) {
                $this->fail($line, "Nguyên liệu \"{$ingredient->name}\" bị lặp trong cùng một biến thể.");

                return null;
            }
            $seen[$ingredient->id] = true;

            $quantity = $this->toNumber($matches[2]);

            if ($quantity === null || $quantity <= 0 || $quantity > 9999999) {
                $this->fail($line, "Định lượng cho \"{$ingredient->name}\" phải lớn hơn 0.");

                return null;
            }

            if (count($rows) >= 50) {
                $this->fail($line, 'Mỗi biến thể chỉ được khai báo tối đa 50 nguyên liệu.');

                return null;
            }

            $rows[] = [
                'ingredient_id' => (int) $ingredient->id,
                'unit_id' => (int) $unit->id,
                'quantity' => number_format($quantity, 4, '.', ''),
                'base_quantity' => number_format($quantity * $factor, 4, '.', ''),
            ];
        }

        if ($rows === []) {
            $this->fail($line, 'Cột Công thức không có nguyên liệu hợp lệ.');

            return null;
        }

        return $rows;
    }

    private function findCategory(string $raw): ?ProductCategory
    {
        $key = $this->key($raw);

        return $key !== '' ? ($this->categoriesByKey[$key] ?? null) : null;
    }

    private function resolveCategory(string $raw, int $line, ?Product $existing = null): ?ProductCategory
    {
        $raw = trim($raw);

        if ($raw === '') {
            if ($existing) {
                $category = ProductCategory::query()->find($existing->product_category_id);

                if ($category) {
                    return $category;
                }
            }

            $this->fail($line, 'Thiếu danh mục món.');

            return null;
        }

        $category = $this->findCategory($raw);

        if ($category) {
            return $category;
        }

        if (! $this->autoCreateCategory) {
            $names = ProductCategory::query()->orderBy('sort_order')->orderBy('name')->pluck('name')->implode(', ');
            $this->fail($line, "Danh mục \"{$raw}\" không tồn tại. Danh mục đang có: {$names}. Hoặc bật tùy chọn tự tạo danh mục.");

            return null;
        }

        if (mb_strlen($raw) > 150) {
            $this->fail($line, 'Tên danh mục món vượt quá 150 ký tự.');

            return null;
        }

        $category = ProductCategory::create([
            'code' => $this->nextCategoryCode(),
            'name' => $raw,
            'description' => null,
            'sort_order' => (int) ProductCategory::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        $this->categoriesByKey[$this->key($category->code)] = $category;
        $this->categoriesByKey[$this->key($category->name)] = $category;

        return $category;
    }

    private function resolveType(string $raw): ?string
    {
        $key = $this->key($raw);

        if ($key === '') {
            return '';
        }

        if (in_array($key, ['recipe', 'pha che', 'pha che recipe', 'che bien', 'tu pha che'], true)) {
            return Product::TYPE_RECIPE;
        }

        if (in_array($key, ['direct', 'ban truc tiep', 'ban truc tiep direct', 'nhap san', 'ban nguyen'], true)) {
            return Product::TYPE_DIRECT;
        }

        if (in_array($key, ['none', 'khong quan kho', 'khong quan kho none', 'khong quan ly kho', 'khong kho'], true)) {
            return Product::TYPE_NONE;
        }

        return null;
    }

    private function resolveStatus(string $raw): ?bool
    {
        $key = $this->key($raw);

        if (in_array($key, [
            '', '1', 'co', 'on', 'true',
            'dang ban', 'dang dung', 'dang hoat dong', 'dang bat', 'hoat dong', 'active', 'kich hoat',
        ], true)) {
            return true;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'tam an', 'an', 'inactive', 'ngung', 'ngung ban', 'ngung dung'], true)) {
            return false;
        }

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

    private function nextProductCode(): string
    {
        $candidate = (int) Product::withTrashed()->max('id') + 1;

        do {
            $code = 'SP'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = isset($this->reservedCodes[$code])
                || Product::withTrashed()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }

    private function nextCategoryCode(): string
    {
        $max = (int) ProductCategory::query()
            ->where('code', 'like', 'CAT%')
            ->selectRaw('MAX(CAST(SUBSTRING(code, 4) AS UNSIGNED)) as max_code')
            ->value('max_code');

        $candidate = max($max + 1, 1);

        do {
            $code = 'CAT'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = ProductCategory::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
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
        foreach (ProductCategory::query()->get() as $category) {
            $this->categoriesByKey[$this->key($category->code)] = $category;
            $this->categoriesByKey[$this->key($category->name)] = $category;
        }

        foreach (Ingredient::query()->with(['baseUnit', 'conversions'])->get() as $ingredient) {
            $this->ingredientsByKey[$this->key($ingredient->code)] = $ingredient;
            $this->ingredientsByKey[$this->key($ingredient->name)] = $ingredient;
        }

        foreach (Unit::query()->get() as $unit) {
            $symbolKey = $this->key($unit->symbol);
            $nameKey = $this->key($unit->name);

            if ($symbolKey !== '') {
                $this->unitsByKey[$symbolKey] = $unit;
            }
            if ($nameKey !== '') {
                $this->unitsByKey[$nameKey] = $unit;
            }
        }
    }
}
