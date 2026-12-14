<?php

namespace App\Console\Commands;

use App\Modules\Audit\Support\GeoIpLocator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Điền thành phố/quốc gia cho các bản ghi nhật ký đã có (trước khi bật GeoIP).
 *
 * Chạy sau khi cập nhật file .mmdb hoặc khi nhập dữ liệu cũ từ máy khác:
 *   php artisan activity:backfill-geo
 */
class BackfillActivityGeo extends Command
{
    protected $signature = 'activity:backfill-geo
                            {--limit=0 : Số bản ghi tối đa (0 = không giới hạn)}
                            {--chunk=500 : Số bản ghi xử lý mỗi lượt}';

    protected $description = 'Tra cứu MaxMind GeoLite2 và điền thành phố cho nhật ký hoạt động cũ';

    public function handle(): int
    {
        $path = (string) config('geoip.database');

        if ($path === '' || ! is_file($path)) {
            $this->error('Không tìm thấy file GeoIP: '.($path !== '' ? $path : '(config geoip.database rỗng)'));

            return self::FAILURE;
        }

        if (! is_readable($path)) {
            $this->error('File GeoIP không đọc được (kiểm tra quyền): '.$path);

            return self::FAILURE;
        }

        $limit = max(0, (int) $this->option('limit'));
        $chunk = max(50, (int) $this->option('chunk'));

        $query = DB::table('activity_logs')
            ->whereNotNull('ip_address')
            ->whereNull('geo_city')
            ->orderBy('id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $total = (clone $query)->count();
        $this->info("Cần tra cứu: {$total} bản ghi.");

        if ($total === 0) {
            $this->line('Không còn bản ghi nào cần điền.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $updated = 0;
        $skipped = 0;

        $query->chunkById($chunk, function ($rows) use (&$updated, &$skipped, $bar) {
            foreach ($rows as $row) {
                $geo = GeoIpLocator::locate($row->ip_address);
                $bar->advance();

                // Chỉ ghi khi thật sự có ít nhất một trường có giá trị.
                $payload = $geo === null ? [] : array_filter([
                    'geo_city' => $geo['city'],
                    'geo_region' => $geo['region'],
                    'geo_country' => $geo['country'],
                    'geo_country_code' => $geo['country_code'],
                ], fn ($value) => is_string($value) && trim($value) !== '');

                if ($payload === []) {
                    $skipped++;

                    continue;
                }

                DB::table('activity_logs')->where('id', $row->id)->update($payload);
                $updated++;
            }
        });

        $bar->finish();
        $this->newLine(2);

        $this->info("Đã cập nhật {$updated}/{$total} bản ghi.");

        if ($skipped > 0) {
            $this->line("Bỏ qua {$skipped} bản ghi: IP nội bộ hoặc không có dữ liệu trong GeoLite2.");
        }

        if ($updated === 0) {
            $this->warn('Không dòng nào được cập nhật — kiểm tra log geoip trong storage/logs/laravel.log.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
