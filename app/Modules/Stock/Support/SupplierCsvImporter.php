<?php

namespace App\Modules\Stock\Support;

use App\Modules\Stock\Models\Supplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập danh mục nhà cung cấp từ file CSV.
 *
 * Mã nhà cung cấp là khóa tự nhiên (duy nhất); tên cũng phải duy nhất như form
 * thêm/sửa. Dòng lỗi bị bỏ qua và báo theo số dòng, dòng hợp lệ vẫn được lưu.
 */
class SupplierCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Mã nhà cung cấp',
        'Tên nhà cung cấp',
        'Người liên hệ',
        'Điện thoại',
        'Email',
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
        'code' => ['ma nha cung cap', 'ma ncc', 'ma', 'code', 'ma doi tac'],
        'name' => ['ten nha cung cap', 'ten ncc', 'ten', 'name', 'nha cung cap'],
        'contact_person' => ['nguoi lien he', 'lien he', 'contact', 'contact person', 'dai dien'],
        'phone' => ['dien thoai', 'so dien thoai', 'sdt', 'phone', 'tel'],
        'email' => ['email', 'thu dien tu', 'e mail'],
        'address' => ['dia chi', 'address'],
        'note' => ['ghi chu', 'note', 'mo ta'],
        'is_active' => ['trang thai', 'status', 'active', 'kich hoat'],
    ];

    /** @var array<string, bool> Mã đã dùng trong file này. */
    private array $reservedCodes = [];

    /** @var array<string, int> Tên (lowercase) => dòng, để chặn trùng trong file. */
    private array $seenNames = [];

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
        foreach (['name' => 'Tên nhà cung cấp'] as $key => $label) {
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
            $this->fail($line, 'Thiếu tên nhà cung cấp.');

            return;
        }
        if (mb_strlen($name) > 150) {
            $this->fail($line, 'Tên nhà cung cấp vượt quá 150 ký tự.');

            return;
        }

        $nameKey = mb_strtolower($name);
        if (isset($this->seenNames[$nameKey])) {
            $this->fail($line, "Tên \"{$name}\" bị trùng với dòng {$this->seenNames[$nameKey]} trong file.");

            return;
        }

        $code = mb_strtoupper(preg_replace('/\s+/u', '', $value('code')) ?? '', 'UTF-8');
        if (mb_strlen($code) > 50) {
            $this->fail($line, 'Mã nhà cung cấp vượt quá 50 ký tự.');

            return;
        }

        if ($code !== '' && isset($this->reservedCodes[$code])) {
            $this->fail($line, "Mã \"{$code}\" bị trùng với một dòng khác trong file.");

            return;
        }

        $contact = $value('contact_person');
        if (mb_strlen($contact) > 150) {
            $this->fail($line, 'Người liên hệ vượt quá 150 ký tự.');

            return;
        }

        $phone = $value('phone');
        if (mb_strlen($phone) > 30) {
            $this->fail($line, 'Số điện thoại vượt quá 30 ký tự.');

            return;
        }

        $email = $value('email');
        if ($email !== '' && (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $this->fail($line, "Email \"{$email}\" không hợp lệ (tối đa 150 ký tự).");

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

        $isActive = $this->resolveStatus($value('is_active'));
        if ($isActive === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Đang bật" hoặc "Tạm ngưng".');

            return;
        }

        if ($code === '') {
            $code = $this->nextCode();
        }

        $existing = Supplier::query()->where('code', $code)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail($line, "Mã \"{$code}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

            return;
        }

        $otherWithName = Supplier::query()
            ->where('name', $name)
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
            ->first();

        if ($otherWithName) {
            $this->fail($line, "Tên \"{$name}\" đã được nhà cung cấp khác ({$otherWithName->code}) sử dụng.");

            return;
        }

        $this->seenNames[$nameKey] = $line;
        $this->reservedCodes[$code] = true;

        try {
            if ($existing) {
                DB::transaction(function () use ($existing, $name, $contact, $phone, $email, $address, $note, $isActive) {
                    $existing->update([
                        'name' => $name,
                        'contact_person' => $contact !== '' ? $contact : null,
                        'phone' => $phone !== '' ? $phone : null,
                        'email' => $email !== '' ? $email : null,
                        'address' => $address !== '' ? $address : null,
                        'note' => $note !== '' ? $note : null,
                        'is_active' => $isActive,
                    ]);
                });

                $this->updated++;
            } else {
                DB::transaction(function () use ($code, $name, $contact, $phone, $email, $address, $note, $isActive) {
                    Supplier::create([
                        'code' => $code,
                        'name' => $name,
                        'contact_person' => $contact !== '' ? $contact : null,
                        'phone' => $phone !== '' ? $phone : null,
                        'email' => $email !== '' ? $email : null,
                        'address' => $address !== '' ? $address : null,
                        'note' => $note !== '' ? $note : null,
                        'is_active' => $isActive,
                    ]);
                });

                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được nhà cung cấp: '.$e->getMessage());
        }
    }

    private function resolveStatus(string $raw): ?bool
    {
        $key = $this->key($raw);

        if (in_array($key, ['', '1', 'co', 'on', 'true', 'dang bat', 'dang hoat dong', 'active', 'kich hoat'], true)) {
            return true;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'tam ngung', 'ngung', 'inactive', 'ngung hoat dong'], true)) {
            return false;
        }

        return null;
    }

    private function nextCode(): string
    {
        $candidate = (int) Supplier::query()->max('id') + 1;

        do {
            $code = 'NCC'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = isset($this->reservedCodes[$code]) || Supplier::query()->where('code', $code)->exists();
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
