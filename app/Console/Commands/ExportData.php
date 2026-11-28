<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Xuất dữ liệu nghiệp vụ ra CSV theo ngày (mặc định: hôm qua) để lưu trữ
 * và mở bằng Excel. Mỗi ngày một thư mục storage/app/exports/YYYY-MM-DD.
 *
 * File:
 *   orders.csv, order_items.csv, order_refunds.csv,
 *   customer_point_transactions.csv, stock_movements.csv, summary.csv
 *
 * Ví dụ:
 *   php artisan pos:export-data
 *   php artisan pos:export-data --date=2026-11-27
 *   php artisan pos:export-data --from=2026-11-01 --to=2026-11-27
 */
class ExportData extends Command
{
    protected $signature = 'pos:export-data
        {--date= : Ngày cần xuất (Y-m-d), mặc định hôm qua}
        {--from= : Từ ngày (Y-m-d)}
        {--to= : Đến ngày (Y-m-d)}
        {--keep= : Số ngày giữ thư mục export (mặc định config backup.export.keep_days)}
        {--no-prune : Không xóa thư mục export cũ}';

    protected $description = 'Xuất dữ liệu bán hàng/kho/điểm ra CSV theo ngày vào storage/app/exports';

    public function handle(): int
    {
        if (! config('backup.enabled', true)) {
            $this->warn('Xuất dữ liệu đang tắt (BACKUP_ENABLED=false).');

            return self::SUCCESS;
        }

        try {
            [$from, $to] = $this->resolveRange();
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $root = (string) config('backup.paths.export');
        $folderName = $from->toDateString() === $to->toDateString()
            ? $from->toDateString()
            : $from->toDateString().'_'.$to->toDateString();
        $dir = $root.DIRECTORY_SEPARATOR.$folderName;

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Không tạo được thư mục: {$dir}");

            return self::FAILURE;
        }

        $chunk = max(100, (int) config('backup.export.chunk', 1000));
        $tables = (array) config('backup.export.tables', []);
        $written = [];

        foreach ($tables as $table => $timeColumn) {
            if (! $this->tableExists($table)) {
                $this->warn("Bỏ qua bảng không tồn tại: {$table}");

                continue;
            }

            $file = $dir.DIRECTORY_SEPARATOR.$table.'.csv';
            $rows = $this->exportTable($table, $timeColumn, $from, $to, $file, $chunk);
            $written[$table] = $rows;

            $this->line(sprintf('  %-32s %6d dòng', $table.'.csv', $rows));
        }

        $this->writeSummary($dir, $from, $to, $written);

        $this->info(sprintf(
            'Đã xuất dữ liệu %s → %s: %s',
            $from->toDateString(),
            $to->toDateString(),
            $dir,
        ));

        Log::info('pos:export-data thành công', [
            'dir' => $dir,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rows' => $written,
        ]);

        if (! $this->option('no-prune')) {
            $keep = $this->option('keep') !== null
                ? max(1, (int) $this->option('keep'))
                : max(1, (int) config('backup.export.keep_days', 30));

            $this->prune($root, $keep);
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon}
     */
    private function resolveRange(): array
    {
        if ($this->option('from') || $this->option('to')) {
            $from = $this->option('from')
                ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', (string) $this->option('from'))->startOfDay()
                : now()->subDay()->startOfDay();
            $to = $this->option('to')
                ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', (string) $this->option('to'))->startOfDay()
                : now()->startOfDay();
        } elseif ($this->option('date')) {
            $from = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', (string) $this->option('date'))->startOfDay();
            $to = $from->copy();
        } else {
            $from = now()->subDay()->startOfDay();
            $to = $from->copy();
        }

        if ($from->gt($to)) {
            throw new \InvalidArgumentException('Khoảng ngày không hợp lệ: --from phải trước hoặc bằng --to.');
        }

        return [$from, $to->copy()->endOfDay()];
    }

    private function exportTable(string $table, string $timeColumn, $from, $to, string $file, int $chunk): int
    {
        $handle = fopen($file, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Không ghi được file: {$file}");
        }

        // BOM UTF-8 để Excel nhận đúng tiếng Việt.
        fwrite($handle, "\xEF\xBB\xBF");

        $columns = $this->columns($table);
        fputcsv($handle, $columns);

        $rows = 0;

        DB::table($table)
            ->whereBetween($timeColumn, [$from, $to])
            ->orderBy($timeColumn)
            ->chunk($chunk, function ($records) use ($handle, $columns, &$rows) {
                foreach ($records as $record) {
                    $line = [];

                    foreach ($columns as $column) {
                        $value = $record->{$column} ?? null;
                        $line[] = is_bool($value) ? (int) $value : $value;
                    }

                    fputcsv($handle, $line);
                    $rows++;
                }
            });

        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int,string>
     */
    private function columns(string $table): array
    {
        return array_map(
            fn ($column) => $column->Field ?? $column->field ?? (array) $column,
            DB::select('SHOW COLUMNS FROM `'.$table.'`'),
        );
    }

    private function tableExists(string $table): bool
    {
        return DB::getSchemaBuilder()->hasTable($table);
    }

    /**
     * @param  array<string,int>  $written
     */
    private function writeSummary(string $dir, $from, $to, array $written): void
    {
        $file = $dir.DIRECTORY_SEPARATOR.'summary.csv';
        $handle = fopen($file, 'wb');

        if ($handle === false) {
            return;
        }

        fwrite($handle, "\xEF\xBB\xBF");

        $completed = DB::table('orders')
            ->whereBetween('created_at', [$from, $to])
            ->where('status', 'completed');

        $refundTotal = (float) DB::table('order_refunds')
            ->whereBetween('created_at', [$from, $to])
            ->sum('amount');

        $summary = [
            ['Khoảng ngày', $from->toDateString().' → '.$to->toDateString()],
            ['Số đơn hoàn tất', (clone $completed)->count()],
            ['Doanh thu hoàn tất', round((float) (clone $completed)->sum('total') - $refundTotal, 2)],
            ['Tiền hoàn trả', round($refundTotal, 2)],
            ['Tổng giảm giá', round((float) (clone $completed)->sum('discount_amount') + (float) (clone $completed)->sum('promotion_discount'), 2)],
            ['Số đơn huỷ', DB::table('orders')->whereBetween('created_at', [$from, $to])->where('status', 'cancelled')->count()],
            ['Giá trị đơn huỷ', round((float) DB::table('orders')->whereBetween('created_at', [$from, $to])->where('status', 'cancelled')->sum('total'), 2)],
            ['Số dòng hàng đã xuất', $written['order_items'] ?? 0],
            ['Số biến động kho', $written['stock_movements'] ?? 0],
            ['Xuất lúc', now()->toDateTimeString()],
        ];

        fputcsv($handle, ['Chỉ số', 'Giá trị']);

        foreach ($summary as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);
    }

    private function prune(string $root, int $keepDays): void
    {
        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach (glob($root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < $cutoff) {
                foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                    @unlink($file);
                }

                @rmdir($dir);
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->line("Đã xóa {$removed} thư mục export cũ hơn {$keepDays} ngày.");
        }
    }
}
