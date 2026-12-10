<?php

namespace App\Modules\Dining\Support;

use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập danh sách bàn từ file CSV.
 *
 * Mã bàn là khóa tự nhiên (duy nhất). Bàn đang có đơn mở sẽ không được cập
 * nhật từ CSV để tránh phá trạng thái phục vụ. Khu vực chưa có có thể được
 * tự tạo nếu bật tùy chọn.
 */
class DiningTableCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã bàn',
        'Tên bàn',
        'Khu vực',
        'Sức chứa',
        'Trạng thái',
        'Thứ tự',
        'Ghi chú',
        'Hiển thị',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'table_code' => ['ma ban', 'ma', 'code', 'table code'],
        'name' => ['ten ban', 'ten', 'name'],
        'area' => ['khu vuc', 'area', 'khu'],
        'capacity' => ['suc chua', 'capacity', 'so cho', 'cho ngoi'],
        'status' => ['trang thai', 'status'],
        'sort_order' => ['thu tu', 'sort order', 'sort', 'uu tien'],
        'notes' => ['ghi chu', 'notes', 'note', 'mo ta'],
        'is_active' => ['hien thi', 'hien', 'kich hoat', 'active', 'is active'],
    ];

    /** @var array<string, DiningArea> */
    private array $areasByCode = [];

    /** @var array<string, DiningArea> */
    private array $areasByName = [];

    /** @var array<string, bool> Mã bàn đã dùng trong file này. */
    private array $reservedCodes = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    public function __construct(
        private readonly bool $updateExisting = false,
        private readonly bool $autoCreateArea = false,
    ) {
        $this->loadAreas();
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
        foreach (['name' => 'Tên bàn', 'area' => 'Khu vực'] as $key => $label) {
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
            $this->fail($line, 'Thiếu tên bàn.');

            return;
        }
        if (mb_strlen($name) > 100) {
            $this->fail($line, 'Tên bàn vượt quá 100 ký tự.');

            return;
        }

        $areaRaw = $value('area');
        if ($areaRaw === '') {
            $this->fail($line, 'Thiếu khu vực.');

            return;
        }

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('table_code')) ?? '', 'UTF-8');
        if ($code !== '' && ! preg_match('/^[A-Z0-9._-]+$/', $code)) {
            $this->fail($line, 'Mã bàn chỉ gồm chữ in hoa, số, dấu chấm, gạch ngang hoặc gạch dưới.');

            return;
        }
        if (mb_strlen($code) > 30) {
            $this->fail($line, 'Mã bàn vượt quá 30 ký tự.');

            return;
        }

        if ($code !== '' && isset($this->reservedCodes[$code])) {
            $this->fail($line, "Mã bàn \"{$code}\" bị trùng với một dòng khác trong file.");

            return;
        }

        $capacityRaw = $value('capacity');
        $capacity = 4;
        if ($capacityRaw !== '') {
            if (! preg_match('/^\d+$/', $capacityRaw) || (int) $capacityRaw < 1 || (int) $capacityRaw > 50) {
                $this->fail($line, 'Sức chứa phải là số nguyên từ 1 đến 50.');

                return;
            }
            $capacity = (int) $capacityRaw;
        }

        $status = $this->resolveStatus($value('status'));
        if ($status === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Bàn trống" hoặc "Đặt trước".');

            return;
        }
        if ($status === DiningTable::STATUS_OCCUPIED) {
            $this->fail($line, 'Trạng thái "Đang có khách" do đơn hàng quyết định, không nhập từ CSV được.');

            return;
        }

        $sortRaw = $value('sort_order');
        $sortOrder = null;
        if ($sortRaw !== '') {
            if (! preg_match('/^\d+$/', $sortRaw) || (int) $sortRaw > 9999) {
                $this->fail($line, 'Thứ tự phải là số nguyên từ 0 đến 9999.');

                return;
            }
            $sortOrder = (int) $sortRaw;
        }

        $notes = $value('notes');
        if (mb_strlen($notes) > 500) {
            $this->fail($line, 'Ghi chú vượt quá 500 ký tự.');

            return;
        }

        $isActive = $this->resolveActive($value('is_active'));
        if ($isActive === null) {
            $this->fail($line, 'Hiển thị không hợp lệ. Dùng "Đang hoạt động" hoặc "Tạm ẩn".');

            return;
        }

        if ($code === '') {
            $code = $this->nextCode();
        }

        $existing = DiningTable::query()->where('table_code', $code)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail($line, "Mã bàn \"{$code}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

            return;
        }

        if ($existing) {
            $openOrder = Order::query()
                ->where('dining_table_id', $existing->id)
                ->open()
                ->latest('id')
                ->first();

            if ($openOrder) {
                $this->fail($line, "Bàn \"{$existing->name}\" đang có đơn {$openOrder->code}, không thể cập nhật từ CSV.");

                return;
            }
        }

        $area = $this->resolveArea($areaRaw, $line);
        if (! $area) {
            return;
        }

        $this->reservedCodes[$code] = true;

        try {
            if ($existing) {
                DB::transaction(function () use ($existing, $name, $area, $capacity, $status, $sortOrder, $notes, $isActive) {
                    $existing->update([
                        'name' => $name,
                        'area_id' => $area->id,
                        'capacity' => $capacity,
                        'status' => $status,
                        'sort_order' => $sortOrder ?? (int) $existing->sort_order,
                        'notes' => $notes !== '' ? $notes : null,
                        'is_active' => $isActive,
                    ]);
                });

                $this->updated++;
            } else {
                DB::transaction(function () use ($code, $name, $area, $capacity, $status, $sortOrder, $notes, $isActive) {
                    DiningTable::create([
                        'table_code' => $code,
                        'name' => $name,
                        'area_id' => $area->id,
                        'capacity' => $capacity,
                        'status' => $status,
                        'sort_order' => $sortOrder ?? (int) DiningTable::query()->where('area_id', $area->id)->max('sort_order') + 1,
                        'notes' => $notes !== '' ? $notes : null,
                        'is_active' => $isActive,
                    ]);
                });

                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được bàn: '.$e->getMessage());
        }
    }

    private function resolveArea(string $raw, int $line): ?DiningArea
    {
        $raw = trim($raw);
        if ($raw === '') {
            $this->fail($line, 'Thiếu khu vực.');

            return null;
        }

        $key = $this->areaKey($raw);
        $area = $this->areasByCode[$key] ?? $this->areasByName[$key] ?? null;

        if ($area) {
            return $area;
        }

        if (! $this->autoCreateArea) {
            $names = DiningArea::query()->orderBy('sort_order')->orderBy('id')->pluck('name')->implode(', ');
            $this->fail(
                $line,
                "Khu vực \"{$raw}\" không tồn tại"
                .($names !== '' ? ". Khu vực đang có: {$names}." : '.')
                .' Hoặc bật tùy chọn tự tạo khu vực.'
            );

            return null;
        }

        if (mb_strlen($raw) > 100) {
            $this->fail($line, 'Tên khu vực vượt quá 100 ký tự.');

            return null;
        }

        $area = DiningArea::create([
            'name' => $raw,
            'code' => $this->nextAreaCode(),
            'sort_order' => (int) DiningArea::query()->max('sort_order') + 1,
            'status' => DiningArea::STATUS_ACTIVE,
        ]);

        $this->areasByCode[$this->areaKey($area->code)] = $area;
        $this->areasByName[$this->areaKey($area->name)] = $area;

        return $area;
    }

    private function resolveStatus(string $raw): ?string
    {
        $key = $this->key($raw);

        if (in_array($key, ['', 'ban trong', 'trong', 'available', 'available table'], true)) {
            return DiningTable::STATUS_AVAILABLE;
        }

        if (in_array($key, ['dat truoc', 'giu ban', 'reserved', 'booked'], true)) {
            return DiningTable::STATUS_RESERVED;
        }

        if (in_array($key, ['dang co khach', 'co khach', 'occupied', 'in use'], true)) {
            return DiningTable::STATUS_OCCUPIED;
        }

        return null;
    }

    private function resolveActive(string $raw): ?bool
    {
        $key = $this->key($raw);

        if (in_array($key, ['', '1', 'co', 'on', 'true', 'dang hoat dong', 'dang dung', 'active', 'bat'], true)) {
            return true;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'tam an', 'an', 'inactive', 'ngung'], true)) {
            return false;
        }

        return null;
    }

    private function nextCode(): string
    {
        $next = DiningTable::query()->count() + 1;

        do {
            $code = 'B'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
            $next++;
        } while (isset($this->reservedCodes[$code]) || DiningTable::query()->where('table_code', $code)->exists());

        return $code;
    }

    private function nextAreaCode(): string
    {
        $candidate = (int) DiningArea::query()->max('id') + 1;

        do {
            $code = 'KV'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = DiningArea::query()->where('code', $code)->exists();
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

    /** Khóa so khớp khu vực: giữ dấu để không nhầm các tên khác nghĩa. */
    private function areaKey(?string $value): string
    {
        return Str::lower(trim((string) $value));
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

    private function loadAreas(): void
    {
        foreach (DiningArea::query()->get() as $area) {
            $this->areasByCode[$this->areaKey($area->code)] = $area;
            $this->areasByName[$this->areaKey($area->name)] = $area;
        }
    }
}
