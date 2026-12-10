<?php

namespace App\Modules\Dining\Support;

use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\Order;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập danh sách khu vực bàn từ file CSV.
 *
 * Mã khu vực là khóa tự nhiên (duy nhất), để trống sẽ tự sinh KV###.
 * Khu vực đang có đơn mở không được tạm ẩn từ CSV để tránh ẩn bàn đang phục vụ.
 */
class AreaCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã khu vực',
        'Tên khu vực',
        'Thứ tự',
        'Trạng thái',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'code' => ['ma khu vuc', 'ma', 'code', 'area code'],
        'name' => ['ten khu vuc', 'ten', 'name'],
        'sort_order' => ['thu tu', 'sort order', 'sort', 'uu tien'],
        'status' => ['trang thai', 'status', 'hien thi', 'active'],
    ];

    /** @var array<string, bool> Mã khu vực đã dùng trong file này. */
    private array $reservedCodes = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    public function __construct(private readonly bool $updateExisting = false) {}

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

        if (! isset($map['name'])) {
            fclose($stream);

            throw new InvalidArgumentException(
                'File CSV thiếu cột bắt buộc: Tên khu vực. Hãy tải file mẫu để xem đúng cấu trúc.'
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
            $this->fail($line, 'Thiếu tên khu vực.');

            return;
        }
        if (mb_strlen($name) > 100) {
            $this->fail($line, 'Tên khu vực vượt quá 100 ký tự.');

            return;
        }

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('code')) ?? '', 'UTF-8');
        if ($code !== '' && ! preg_match('/^[A-Z0-9._-]+$/', $code)) {
            $this->fail($line, 'Mã khu vực chỉ gồm chữ in hoa, số, dấu chấm, gạch ngang hoặc gạch dưới.');

            return;
        }
        if (mb_strlen($code) > 50) {
            $this->fail($line, 'Mã khu vực vượt quá 50 ký tự.');

            return;
        }
        if ($code !== '' && isset($this->reservedCodes[$code])) {
            $this->fail($line, "Mã khu vực \"{$code}\" bị trùng với một dòng khác trong file.");

            return;
        }

        $sortRaw = $value('sort_order');
        $sortOrder = null;
        if ($sortRaw !== '') {
            $normalized = preg_replace('/\D+/', '', $sortRaw) ?? '';
            if ($normalized === '' || (int) $normalized > 9999) {
                $this->fail($line, 'Thứ tự phải là số nguyên từ 0 đến 9999.');

                return;
            }
            $sortOrder = (int) $normalized;
        }

        $status = $this->resolveStatus($value('status'));
        if ($status === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Đang dùng" hoặc "Tạm ẩn".');

            return;
        }

        if ($code === '') {
            $code = $this->nextCode();
        }

        $existing = DiningArea::query()->where('code', $code)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail($line, "Mã khu vực \"{$code}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

            return;
        }

        if ($existing && $status === DiningArea::STATUS_INACTIVE && $existing->isActive()) {
            $openOrders = Order::query()
                ->open()
                ->whereHas('table', fn ($query) => $query->where('area_id', $existing->id))
                ->count();

            if ($openOrders > 0) {
                $this->fail($line, "Khu vực \"{$existing->name}\" đang có {$openOrders} đơn mở, không thể tạm ẩn từ CSV.");

                return;
            }
        }

        $this->reservedCodes[$code] = true;

        try {
            if ($existing) {
                DB::transaction(function () use ($existing, $name, $sortOrder, $status) {
                    $existing->update([
                        'name' => $name,
                        'sort_order' => $sortOrder ?? (int) $existing->sort_order,
                        'status' => $status,
                    ]);
                });

                $this->updated++;
            } else {
                DB::transaction(function () use ($code, $name, $sortOrder, $status) {
                    DiningArea::create([
                        'name' => $name,
                        'code' => $code,
                        'sort_order' => $sortOrder ?? (int) DiningArea::query()->max('sort_order') + 1,
                        'status' => $status,
                    ]);
                });

                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được khu vực: '.$e->getMessage());
        }
    }

    private function resolveStatus(string $raw): ?string
    {
        $key = $this->key($raw);

        if (in_array($key, ['', '1', 'co', 'on', 'true', 'dang dung', 'dang hoat dong', 'hoat dong', 'active', 'bat'], true)) {
            return DiningArea::STATUS_ACTIVE;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'tam an', 'an', 'inactive', 'ngung', 'tam dung'], true)) {
            return DiningArea::STATUS_INACTIVE;
        }

        return null;
    }

    private function nextCode(): string
    {
        $next = 1;

        do {
            $code = 'KV'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (isset($this->reservedCodes[$code]) || DiningArea::query()->where('code', $code)->exists());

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
}
