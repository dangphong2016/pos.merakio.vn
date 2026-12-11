<?php

namespace App\Modules\Warehouse\Support;

use App\Modules\Stock\Models\Warehouse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập danh mục kho (warehouses) từ file CSV.
 *
 * Mỗi dòng là một kho: mã kho (tùy chọn, trống thì tự sinh KHO001...), tên,
 * địa chỉ, ghi chú, trạng thái. Mã kho là duy nhất — trùng sẽ báo lỗi,
 * hoặc cập nhật thông tin nếu bật tùy chọn.
 */
class WarehouseCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã kho',
        'Tên kho',
        'Địa chỉ',
        'Ghi chú',
        'Trạng thái',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'code' => ['ma kho', 'ma', 'code', 'ma so'],
        'name' => ['ten kho', 'ten', 'name', 'ten goi'],
        'address' => ['dia chi', 'address', 'vi tri'],
        'note' => ['ghi chu', 'note', 'mo ta'],
        'is_active' => ['trang thai', 'status', 'active', 'kich hoat'],
    ];

    /** @var array<string, bool> Mã kho đã gặp trong file. */
    private array $seen = [];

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
        foreach (['name' => 'Tên kho'] as $key => $label) {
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
            $this->fail($line, 'Thiếu tên kho.');

            return;
        }
        if (mb_strlen($name) > 150) {
            $this->fail($line, 'Tên kho vượt quá 150 ký tự.');

            return;
        }

        $code = mb_strtoupper($value('code'), 'UTF-8');
        if ($code !== '' && mb_strlen($code) > 50) {
            $this->fail($line, 'Mã kho vượt quá 50 ký tự.');

            return;
        }

        $address = $value('address');
        if (mb_strlen($address) > 255) {
            $this->fail($line, 'Địa chỉ vượt quá 255 ký tự.');

            return;
        }

        $note = $value('note');
        if (mb_strlen($note) > 255) {
            $this->fail($line, 'Ghi chú vượt quá 255 ký tự.');

            return;
        }

        $isActive = $this->resolveActive($value('is_active'));

        if ($code === '') {
            $code = $this->nextCode();
        }

        if (isset($this->seen[$code])) {
            $this->fail($line, "Mã kho \"{$code}\" bị trùng ở một dòng khác của file.");

            return;
        }
        $this->seen[$code] = true;

        $existing = Warehouse::query()->where('code', $code)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail(
                $line,
                "Kho \"{$code}\" đã tồn tại"
                .($existing->name !== $name ? " với tên \"{$existing->name}\"" : '')
                .'. Bật tùy chọn cập nhật nếu muốn đổi thông tin.'
            );

            return;
        }

        $data = [
            'name' => $name,
            'address' => $address !== '' ? $address : null,
            'note' => $note !== '' ? $note : null,
            'is_active' => $isActive,
        ];

        try {
            if ($existing) {
                $existing->update($data);
                $this->updated++;
            } else {
                Warehouse::create(['code' => $code] + $data);
                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được kho: '.$e->getMessage());
        }
    }

    /** Trạng thái: trống/“Đang dùng” = bật; “Tạm ẩn/Khóa/0” = tắt. */
    private function resolveActive(string $raw): bool
    {
        $key = $this->key($raw);

        if ($key === '' || in_array($key, ['dang dung', 'active', 'bat', 'mo', '1', 'yes', 'true'], true)) {
            return true;
        }

        if (in_array($key, ['tam an', 'khoa', 'tat', 'dong', '0', 'no', 'false', 'inactive'], true)) {
            return false;
        }

        return true;
    }

    /** Sinh mã kế tiếp dạng KHO001, KHO002... (bỏ qua mã đã dùng trong DB/file). */
    private function nextCode(): string
    {
        $max = (int) Warehouse::query()->max('id');
        $candidate = $max + 1;

        do {
            $code = 'KHO'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = isset($this->seen[$code])
                || Warehouse::query()->where('code', $code)->exists();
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
}
