<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Sao lưu toàn bộ database MySQL ra file .sql.gz trong storage/app/backups.
 *
 * Dùng mysqldump --single-transaction (không khóa bảng InnoDB) nên có thể
 * chạy khi quán đang bán. Giữ lại N ngày gần nhất (config backup.keep_days).
 *
 * Ví dụ:
 *   php artisan pos:backup-db
 *   php artisan pos:backup-db --keep=30
 */
class BackupDatabase extends Command
{
    protected $signature = 'pos:backup-db
        {--keep= : Số ngày giữ bản sao lưu (mặc định config backup.keep_days)}
        {--no-prune : Không xóa bản sao lưu cũ}';

    protected $description = 'Sao lưu database MySQL vào storage/app/backups (nén gzip)';

    public function handle(): int
    {
        if (! config('backup.enabled', true)) {
            $this->warn('Sao lưu đang tắt (BACKUP_ENABLED=false).');

            return self::SUCCESS;
        }

        $dir = (string) config('backup.paths.backup');

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Không tạo được thư mục: {$dir}");

            return self::FAILURE;
        }

        $dump = $this->resolveMysqldump();

        if ($dump === null) {
            $this->error('Không tìm thấy mysqldump. Đặt BACKUP_MYSQLDUMP_PATH trong .env.');
            Log::error('pos:backup-db không tìm thấy mysqldump', [
                'configured' => (string) config('backup.mysqldump'),
            ]);

            return self::FAILURE;
        }

        $database = (string) config('database.connections.mysql.database');
        $host = (string) config('database.connections.mysql.host');
        $port = (string) config('database.connections.mysql.port', '3306');
        $username = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');

        if ($database === '') {
            $this->error('Chưa cấu hình database.connections.mysql.database.');

            return self::FAILURE;
        }

        $stamp = now()->format('Ymd_His');
        $baseName = sprintf('db_%s_%s.sql', $database, $stamp);
        $tmpSql = $dir.DIRECTORY_SEPARATOR.$baseName.'.part';
        $final = $dir.DIRECTORY_SEPARATOR.$baseName.'.gz';

        $command = [
            $dump,
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--default-character-set=utf8mb4',
            '--hex-blob',
            $database,
        ];

        $this->line('Đang sao lưu database <comment>'.$database.'</comment> ...');

        $defaultsFile = $this->writeDefaultsFile($host, $port, $password);

        // --defaults-extra-file phải là option đầu tiên sau tên chương trình.
        array_splice($command, 1, 0, ['--defaults-extra-file='.$defaultsFile]);

        [$code, $stderr] = $this->runDump($command, $tmpSql);
        @unlink($defaultsFile);

        if ($code !== 0 || ! is_file($tmpSql) || filesize($tmpSql) === 0) {
            @unlink($tmpSql);
            $this->error('mysqldump thất bại (exit '.$code.'): '.trim($stderr));
            Log::error('pos:backup-db thất bại', ['exit' => $code, 'stderr' => trim($stderr)]);

            return self::FAILURE;
        }

        if (! $this->gzipFile($tmpSql, $final)) {
            @unlink($tmpSql);
            $this->error('Không nén được file sao lưu.');

            return self::FAILURE;
        }

        @unlink($tmpSql);

        $size = filesize($final);
        $this->info(sprintf(
            'Đã sao lưu: %s (%s)',
            $final,
            $this->humanSize($size),
        ));

        Log::info('pos:backup-db thành công', ['file' => $final, 'bytes' => $size]);

        if (! $this->option('no-prune')) {
            $keep = $this->option('keep') !== null
                ? max(1, (int) $this->option('keep'))
                : max(1, (int) config('backup.keep_days', 14));

            $this->prune($dir, $keep);
        }

        return self::SUCCESS;
    }

    /**
     * Ghi file cấu hình tạm chứa mật khẩu để không lộ qua command line.
     */
    private function writeDefaultsFile(string $host, string $port, string $password): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pos_mysql_');
        $content = "[client]\n"
            .'host="'.str_replace('"', '', $host)."\"\n"
            .'port="'.str_replace('"', '', $port)."\"\n"
            .'password="'.str_replace('"', '', $password)."\"\n";

        file_put_contents($path, $content);

        return $path;
    }

    /**
     * Chạy mysqldump, ghi stdout trực tiếp ra file (không nạp cả dump vào RAM).
     *
     * @param  array<int,string>  $command
     * @return array{0:int,1:string}
     */
    private function runDump(array $command, string $target): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $target, 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return [1, 'Không khởi chạy được tiến trình mysqldump.'];
        }

        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[2]);
        $code = proc_close($process);

        return [$code, $stderr];
    }

    private function gzipFile(string $source, string $target): bool
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb9');

        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if ($out !== false) {
                gzclose($out);
            }

            return false;
        }

        while (! feof($in)) {
            $chunk = fread($in, 1024 * 1024);

            if ($chunk === false) {
                fclose($in);
                gzclose($out);
                @unlink($target);

                return false;
            }

            gzwrite($out, $chunk);
        }

        fclose($in);

        return gzclose($out);
    }

    private function prune(string $dir, int $keepDays): void
    {
        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach (glob($dir.DIRECTORY_SEPARATOR.'db_*.sql.gz') ?: [] as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->line("Đã xóa {$removed} bản sao lưu cũ hơn {$keepDays} ngày.");
        }
    }

    private function resolveMysqldump(): ?string
    {
        $configured = trim((string) config('backup.mysqldump'));

        if ($configured !== '') {
            return is_file($configured) || $this->onPath($configured) ? $configured : null;
        }

        if ($this->onPath('mysqldump')) {
            return 'mysqldump';
        }

        $candidates = [
            'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin\\mysqldump.exe',
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
            'C:\\Program Files\\MySQL\\MySQL Server 5.7\\bin\\mysqldump.exe',
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\laragon\\bin\\mysql\\mysql-8.0\\bin\\mysqldump.exe',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function onPath(string $binary): bool
    {
        // Windows: where + NUL; Linux/macOS: command -v + /dev/null.
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $command = $isWindows
            ? 'where '.escapeshellarg($binary).' 2>NUL'
            : 'command -v '.escapeshellarg($binary).' 2>/dev/null';

        $result = shell_exec($command);

        return is_string($result) && trim($result) !== '';
    }

    private function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
