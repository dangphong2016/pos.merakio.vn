<?php

namespace App\Modules\Ingredient\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Ingredient\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập danh mục nguyên liệu từ file CSV.
 *
 * File dùng dấu phân cách ";" (hoặc "," — tự nhận diện), UTF-8 có/không BOM.
 * Mỗi dòng là một nguyên liệu; dòng lỗi được bỏ qua và báo lại theo số dòng,
 * các dòng hợp lệ vẫn được lưu (import từng phần).
 */
class IngredientCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã nguyên liệu',
        'Tên nguyên liệu',
        'Nhóm nguyên liệu',
        'Đơn vị cơ sở',
        'Giá tham chiếu',
        'Tồn kho ban đầu',
        'Ngưỡng cảnh báo tồn thấp',
        'Trạng thái',
        'Ghi chú',
        'Quy đổi đơn vị',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'code' => ['ma nguyen lieu', 'ma nl', 'ma', 'code', 'ma hang', 'ma nguyen lieu neu co'],
        'name' => ['ten nguyen lieu', 'ten nl', 'ten', 'name', 'ten hang'],
        'group' => ['nhom nguyen lieu', 'nhom nl', 'nhom', 'group', 'nhom hang'],
        'unit' => ['don vi co so', 'don vi tinh', 'don vi', 'dvt', 'unit', 'base unit'],
        'reference_price' => ['gia tham chieu', 'don gia', 'gia nhap', 'gia', 'price', 'reference price'],
        'stock_quantity' => ['ton kho ban dau', 'ton kho', 'so luong ton', 'so luong', 'stock', 'stock quantity'],
        'low_stock_threshold' => ['nguong canh bao ton thap', 'nguong canh bao', 'nguong ton thap', 'nguong', 'low stock threshold'],
        'is_active' => ['trang thai', 'status', 'active', 'kich hoat'],
        'note' => ['ghi chu', 'note', 'mo ta'],
        'conversions' => ['quy doi don vi', 'quy doi', 'don vi quy doi', 'conversions', 'conversion'],
    ];

    /** @var array<string, IngredientGroup> */
    private array $groupsByCode = [];

    /** @var array<string, IngredientGroup> */
    private array $groupsByName = [];

    /** @var array<string, Unit> */
    private array $unitsByKey = [];

    /** @var array<string, bool> Mã đã dùng trong file này (tránh trùng khi tự sinh). */
    private array $reservedCodes = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    public function __construct(
        private readonly bool $autoCreateGroup = false,
        private readonly bool $updateExisting = false,
    ) {
        $this->loadLookups();
    }

    /**
     * @return array{created: int, updated: int, total: int, skipped: int, errors: array<int, array{line: int, message: string}>}
     */
    public function import(UploadedFile $file): array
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

        $missing = [];
        foreach (['name' => 'Tên nguyên liệu', 'group' => 'Nhóm nguyên liệu', 'unit' => 'Đơn vị cơ sở'] as $key => $label) {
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
        $rowCount = 0;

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

            $this->importRow($row, $map, $line);
        }

        fclose($stream);

        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'skipped' => $this->skipped,
            'total' => $this->created + $this->updated + $this->skipped,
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

        $name = $value('name');
        if ($name === '') {
            $this->fail($line, 'Thiếu tên nguyên liệu.');

            return;
        }
        if (mb_strlen($name) > 150) {
            $this->fail($line, 'Tên nguyên liệu vượt quá 150 ký tự.');

            return;
        }

        $unit = $this->resolveUnit($value('unit'));
        if (! $unit) {
            $symbols = Unit::query()->orderBy('type')->orderBy('name')->pluck('symbol')->filter()->unique()->implode(', ');
            $this->fail($line, "Đơn vị cơ sở \"{$value('unit')}\" không tồn tại. Các đơn vị đang có: {$symbols}.");

            return;
        }

        $group = $this->resolveGroup($value('group'), $line);
        if (! $group) {
            return;
        }

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('code')) ?? '', 'UTF-8');
        if (mb_strlen($code) > 50) {
            $this->fail($line, 'Mã nguyên liệu vượt quá 50 ký tự.');

            return;
        }

        $price = $this->toNumber($value('reference_price'));
        if ($price === null || $price < 0 || $price > 999999999) {
            $this->fail($line, 'Giá tham chiếu không hợp lệ (phải là số từ 0 trở lên).');

            return;
        }

        $stock = $this->toNumber($value('stock_quantity'));
        if ($stock === null || $stock < 0 || $stock > 99999999999) {
            $this->fail($line, 'Tồn kho ban đầu không hợp lệ (phải là số từ 0 trở lên).');

            return;
        }

        $threshold = $this->toNumber($value('low_stock_threshold'));
        if ($threshold === null || $threshold < 0 || $threshold > 99999999999) {
            $this->fail($line, 'Ngưỡng cảnh báo tồn thấp không hợp lệ (phải là số từ 0 trở lên).');

            return;
        }

        $isActive = $this->resolveStatus($value('is_active'));
        if ($isActive === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Đang dùng" hoặc "Tạm ẩn".');

            return;
        }

        $note = $value('note');
        if (mb_strlen($note) > 255) {
            $this->fail($line, 'Ghi chú vượt quá 255 ký tự.');

            return;
        }

        $conversions = $this->parseConversions($value('conversions'), $unit, $line);
        if ($conversions === null) {
            return;
        }

        if ($code !== '' && isset($this->reservedCodes[$code])) {
            $this->fail($line, "Mã \"{$code}\" bị trùng với một dòng khác trong file.");

            return;
        }

        if ($code === '') {
            $code = $this->nextCode();
        }

        $existing = Ingredient::query()->where('code', $code)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail($line, "Mã \"{$code}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

            return;
        }

        if ($existing && (int) $existing->unit_id !== (int) $unit->id && (float) $existing->stock_quantity !== 0.0) {
            $this->fail(
                $line,
                "Mã \"{$code}\" đang còn tồn kho nên không thể đổi đơn vị cơ sở sang \"{$unit->symbol}\"."
            );

            return;
        }

        $this->reservedCodes[$code] = true;

        try {
            if ($existing) {
                DB::transaction(function () use ($existing, $name, $group, $unit, $price, $threshold, $note, $isActive, $conversions) {
                    $existing->update([
                        'name' => $name,
                        'ingredient_group_id' => $group->id,
                        'unit_id' => $unit->id,
                        'reference_price' => number_format($price, 2, '.', ''),
                        'low_stock_threshold' => number_format($threshold, 2, '.', ''),
                        'note' => $note !== '' ? $note : null,
                        'is_active' => $isActive,
                    ]);

                    $this->syncConversions($existing, $unit, $conversions);
                });

                $this->updated++;
            } else {
                DB::transaction(function () use ($code, $name, $group, $unit, $price, $stock, $threshold, $note, $isActive, $conversions) {
                    $ingredient = Ingredient::create([
                        'code' => $code,
                        'name' => $name,
                        'ingredient_group_id' => $group->id,
                        'unit_id' => $unit->id,
                        'reference_price' => number_format($price, 2, '.', ''),
                        'stock_quantity' => number_format($stock, 2, '.', ''),
                        'low_stock_threshold' => number_format($threshold, 2, '.', ''),
                        'note' => $note !== '' ? $note : null,
                        'is_active' => $isActive,
                    ]);

                    $this->syncConversions($ingredient, $unit, $conversions);
                });

                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được nguyên liệu: '.$e->getMessage());
        }
    }

    private function resolveGroup(string $raw, int $line): ?IngredientGroup
    {
        $raw = trim($raw);
        if ($raw === '') {
            $this->fail($line, 'Thiếu nhóm nguyên liệu.');

            return null;
        }

        $key = $this->key($raw);
        $group = $this->groupsByCode[$key] ?? $this->groupsByName[$key] ?? null;

        if ($group) {
            return $group;
        }

        if (! $this->autoCreateGroup) {
            $names = IngredientGroup::query()->orderBy('sort_order')->orderBy('name')->pluck('name')->implode(', ');
            $this->fail($line, "Nhóm \"{$raw}\" không tồn tại. Nhóm đang có: {$names}. Hoặc bật tùy chọn tự tạo nhóm.");

            return null;
        }

        if (mb_strlen($raw) > 150) {
            $this->fail($line, 'Tên nhóm nguyên liệu vượt quá 150 ký tự.');

            return null;
        }

        $group = IngredientGroup::create([
            'name' => $raw,
            'code' => $this->nextGroupCode(),
            'description' => null,
            'sort_order' => (int) IngredientGroup::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        $this->groupsByCode[$this->key($group->code)] = $group;
        $this->groupsByName[$this->key($group->name)] = $group;

        return $group;
    }

    private function resolveUnit(string $raw): ?Unit
    {
        $key = $this->key($raw);

        return $key !== '' ? ($this->unitsByKey[$key] ?? null) : null;
    }

    /**
     * "kg=1000; bao=25000" hoặc "1 kg = 1000 g | bao = 25000".
     *
     * @return array<int, array{unit_id: int, conversion_factor: float}>|null
     */
    private function parseConversions(string $raw, Unit $baseUnit, int $line): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $rows = [];
        $parts = preg_split('/[;|\n]+/', $raw) ?: [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if (! preg_match('/^(?:1\s*)?([^\s=:]+)\s*[=:]\s*([0-9.,]+)/u', $part, $matches)) {
                $this->fail($line, "Không đọc được quy đổi \"{$part}\". Định dạng đúng: kg=1000 hoặc 1 kg = 1000.");

                return null;
            }

            $unit = $this->resolveUnit($matches[1]);
            if (! $unit) {
                $this->fail($line, "Đơn vị quy đổi \"{$matches[1]}\" không tồn tại.");

                return null;
            }

            if ((int) $unit->id === (int) $baseUnit->id) {
                continue;
            }

            $factor = $this->toNumber($matches[2]);
            if ($factor === null || $factor <= 0 || $factor > 1000000000) {
                $this->fail($line, "Hệ số quy đổi cho \"{$unit->symbol}\" không hợp lệ (phải lớn hơn 0).");

                return null;
            }

            if (count($rows) >= 20 && ! isset($rows[$unit->id])) {
                $this->fail($line, 'Mỗi nguyên liệu chỉ được khai báo tối đa 20 đơn vị quy đổi.');

                return null;
            }

            $rows[$unit->id] = [
                'unit_id' => (int) $unit->id,
                'conversion_factor' => $factor,
            ];
        }

        return array_values($rows);
    }

    /**
     * @param  array<int, array{unit_id: int, conversion_factor: float}>  $conversions
     */
    private function syncConversions(Ingredient $ingredient, Unit $baseUnit, array $conversions): void
    {
        $keep = [];

        $base = IngredientUnit::query()->updateOrCreate(
            ['ingredient_id' => $ingredient->id, 'unit_id' => $baseUnit->id],
            ['conversion_factor' => 1, 'is_default' => true]
        );
        $keep[] = $base->id;

        foreach ($conversions as $row) {
            $conversion = IngredientUnit::query()->updateOrCreate(
                ['ingredient_id' => $ingredient->id, 'unit_id' => $row['unit_id']],
                ['conversion_factor' => $row['conversion_factor'], 'is_default' => false]
            );
            $keep[] = $conversion->id;
        }

        IngredientUnit::query()
            ->where('ingredient_id', $ingredient->id)
            ->whereNotIn('id', $keep)
            ->delete();
    }

    private function resolveStatus(string $raw): ?bool
    {
        $key = $this->key($raw);

        if (in_array($key, ['', '1', 'co', 'on', 'true', 'dang dung', 'dang su dung', 'active', 'kich hoat', 'hoat dong'], true)) {
            return true;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'tam an', 'an', 'inactive', 'ngung', 'ngung dung'], true)) {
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

    private function nextCode(): string
    {
        $candidate = (int) Ingredient::query()->max('id') + 1;

        do {
            $code = 'NL'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = isset($this->reservedCodes[$code]) || Ingredient::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }

    private function nextGroupCode(): string
    {
        $candidate = (int) IngredientGroup::query()->max('id') + 1;

        do {
            $code = 'NLG'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = IngredientGroup::query()->where('code', $code)->exists();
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
        foreach (IngredientGroup::query()->get() as $group) {
            $this->groupsByCode[$this->key($group->code)] = $group;
            $this->groupsByName[$this->key($group->name)] = $group;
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
