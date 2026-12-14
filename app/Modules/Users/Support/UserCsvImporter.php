<?php

namespace App\Modules\Users\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Throwable;

/**
 * Nhập tài khoản nội bộ từ file CSV.
 *
 * File dùng dấu phân cách ";" (hoặc "," — tự nhận diện), UTF-8 có/không BOM.
 * Mỗi dòng là một tài khoản; dòng lỗi được bỏ qua và báo lại theo số dòng,
 * các dòng hợp lệ vẫn được lưu (import từng phần).
 */
class UserCsvImporter
{
    /** Số dòng dữ liệu tối đa cho một lần nhập. */
    public const MAX_ROWS = 1000;

    /** Tiêu đề cột của file mẫu (đúng thứ tự này). */
    public const TEMPLATE_HEADERS = [
        'Tên đăng nhập',
        'Tên hiển thị',
        'Email',
        'Mật khẩu',
        'Vai trò',
        'Trạng thái',
    ];

    /**
     * Tên cột chấp nhận được (đã bỏ dấu, viết thường) => khóa nội bộ.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'username' => ['ten dang nhap', 'username', 'tai khoan', 'ten tai khoan', 'user', 'login', 'ma dang nhap'],
        'name' => ['ten hien thi', 'ten', 'ho ten', 'name', 'full name', 'ten nhan vien'],
        'email' => ['email', 'e mail', 'thu dien tu'],
        'password' => ['mat khau', 'password', 'pass', 'pwd'],
        'role' => ['vai tro', 'role', 'quyen', 'nhom quyen', 'chuc vu'],
        'is_active' => ['trang thai', 'status', 'active', 'kich hoat', 'trang thai tai khoan'],
    ];

    /** @var array<string, string> Vai trò (bỏ dấu, viết thường) => mã vai trò. */
    private const ROLE_ALIASES = [
        '' => User::ROLE_STAFF,
        'admin' => User::ROLE_ADMIN,
        'quan tri vien' => User::ROLE_ADMIN,
        'quan tri' => User::ROLE_ADMIN,
        'administrator' => User::ROLE_ADMIN,
        'manager' => User::ROLE_MANAGER,
        'quan ly' => User::ROLE_MANAGER,
        'staff' => User::ROLE_STAFF,
        'nhan vien' => User::ROLE_STAFF,
        'kitchen' => User::ROLE_KITCHEN,
        'bep' => User::ROLE_KITCHEN,
        'bep pha che' => User::ROLE_KITCHEN,
    ];

    /** @var array<string, bool> Username đã dùng trong file này (tránh trùng). */
    private array $reservedUsernames = [];

    /** @var array<string, bool> Email đã dùng trong file này. */
    private array $reservedEmails = [];

    /** @var array<int, array{line: int, message: string}> */
    private array $errors = [];

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    public function __construct(
        private readonly bool $updateExisting = false,
    ) {
    }

    /**
     * @return array{created: int, updated: int, skipped: int, total: int, errors: array<int, array{line: int, message: string}>}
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
        foreach (['username' => 'Tên đăng nhập', 'name' => 'Tên hiển thị'] as $key => $label) {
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

        $username = mb_strtolower($value('username'));
        if ($username === '') {
            $this->fail($line, 'Thiếu tên đăng nhập.');

            return;
        }
        if (mb_strlen($username) < 3 || mb_strlen($username) > 50) {
            $this->fail($line, 'Tên đăng nhập phải có từ 3 đến 50 ký tự.');

            return;
        }
        if (! preg_match('/^[a-z0-9._-]+$/', $username)) {
            $this->fail($line, 'Tên đăng nhập chỉ gồm chữ thường không dấu, số và các ký tự . _ -');

            return;
        }

        $name = $value('name');
        if ($name === '') {
            $this->fail($line, 'Thiếu tên hiển thị.');

            return;
        }
        if (mb_strlen($name) > 100) {
            $this->fail($line, 'Tên hiển thị vượt quá 100 ký tự.');

            return;
        }

        $email = mb_strtolower($value('email'));
        if ($email !== '') {
            if (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->fail($line, 'Email không hợp lệ.');

                return;
            }
        }

        $role = self::ROLE_ALIASES[$this->key($value('role'))] ?? null;
        if ($role === null) {
            $this->fail($line, 'Vai trò "'.$value('role').'" không hợp lệ. Dùng: Quản trị viên, Quản lý, Nhân viên hoặc Bếp pha chế.');

            return;
        }

        $isActive = $this->resolveStatus($value('is_active'));
        if ($isActive === null) {
            $this->fail($line, 'Trạng thái không hợp lệ. Dùng "Đang dùng" hoặc "Đã khóa".');

            return;
        }

        $password = $value('password');

        if (isset($this->reservedUsernames[$username])) {
            $this->fail($line, "Tên đăng nhập \"{$username}\" bị trùng với một dòng khác trong file.");

            return;
        }

        if ($email !== '' && isset($this->reservedEmails[$email])) {
            $this->fail($line, "Email \"{$email}\" bị trùng với một dòng khác trong file.");

            return;
        }

        // Match cả tài khoản đã lưu trữ: username giữ chỗ danh tính, không được tạo trùng.
        $existing = User::withTrashed()->where('username', $username)->first();

        if ($existing && ! $this->updateExisting) {
            $this->fail($line, "Tên đăng nhập \"{$username}\" đã tồn tại. Bật tùy chọn cập nhật nếu muốn ghi đè.");

            return;
        }

        if ($existing && $email !== '') {
            $emailOwner = User::withTrashed()
                ->where('email', $email)
                ->whereKeyNot($existing->getKey())
                ->exists();

            if ($emailOwner) {
                $this->fail($line, "Email \"{$email}\" đã được dùng cho tài khoản khác.");

                return;
            }
        }

        if (! $existing && $email !== '') {
            if (User::withTrashed()->where('email', $email)->exists()) {
                $this->fail($line, "Email \"{$email}\" đã được dùng cho tài khoản khác.");

                return;
            }
        }

        if (! $existing) {
            if ($password === '') {
                $this->fail($line, 'Tài khoản mới cần có mật khẩu.');

                return;
            }

            $error = $this->passwordError($password);
            if ($error !== null) {
                $this->fail($line, $error);

                return;
            }
        } elseif ($password !== '') {
            $error = $this->passwordError($password);
            if ($error !== null) {
                $this->fail($line, $error);

                return;
            }
        }

        // Bảo vệ quản trị viên cuối cùng: không được hạ quyền / khóa qua CSV.
        if ($existing && $existing->role === User::ROLE_ADMIN && $existing->is_active && ! $existing->trashed()) {
            $stillAdmin = $role === User::ROLE_ADMIN && $isActive;

            if (! $stillAdmin) {
                $otherAdmins = User::query()
                    ->where('role', User::ROLE_ADMIN)
                    ->where('is_active', true)
                    ->whereKeyNot($existing->getKey())
                    ->count();

                if ($otherAdmins === 0) {
                    $this->fail($line, 'Đây là quản trị viên đang hoạt động cuối cùng. Hãy tạo hoặc kích hoạt một quản trị viên khác trước.');

                    return;
                }
            }
        }

        $this->reservedUsernames[$username] = true;
        if ($email !== '') {
            $this->reservedEmails[$email] = true;
        }

        try {
            if ($existing) {
                DB::transaction(function () use ($existing, $name, $email, $role, $isActive, $password) {
                    $existing->forceFill([
                        'name' => $name,
                        'email' => $email !== '' ? $email : null,
                        'role' => $role,
                        // Tài khoản đã lưu trữ luôn bị khóa cho tới khi được khôi phục.
                        'is_active' => $existing->trashed() ? false : $isActive,
                    ]);

                    if ($password !== '') {
                        $existing->password = $password;
                        $existing->remember_token = null;
                        DB::table('sessions')->where('user_id', $existing->getKey())->delete();
                    }

                    $existing->save();

                    if (! $isActive && $existing->wasChanged('is_active')) {
                        DB::table('sessions')->where('user_id', $existing->getKey())->delete();
                    }
                });

                $this->updated++;
            } else {
                User::create([
                    'name' => $name,
                    'username' => $username,
                    'email' => $email !== '' ? $email : null,
                    'password' => Hash::make($password),
                    'role' => $role,
                    'is_active' => $isActive,
                ]);

                $this->created++;
            }
        } catch (Throwable $e) {
            $this->fail($line, 'Không lưu được tài khoản: '.$e->getMessage());
        }
    }

    private function passwordError(string $password): ?string
    {
        if (mb_strlen($password) < 6) {
            return 'Mật khẩu phải có ít nhất 6 ký tự.';
        }

        if (mb_strlen($password) > 72) {
            return 'Mật khẩu tối đa 72 ký tự.';
        }

        $validator = \Illuminate\Support\Facades\Validator::make(
            ['password' => $password],
            ['password' => [Password::min(6)->max(72)]],
        );

        return $validator->fails() ? 'Mật khẩu không đáp ứng độ dài 6–72 ký tự.' : null;
    }

    private function resolveStatus(string $raw): ?bool
    {
        $key = $this->key($raw);

        if (in_array($key, ['', '1', 'co', 'on', 'true', 'dang dung', 'dang su dung', 'active', 'kich hoat', 'hoat dong'], true)) {
            return true;
        }

        if (in_array($key, ['0', 'khong', 'off', 'false', 'da khoa', 'khoa', 'tam an', 'inactive', 'ngung', 'ngung dung', 'locked'], true)) {
            return false;
        }

        return null;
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
