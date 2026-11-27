<?php

namespace App\Console\Commands;

use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dong bo dining_tables.status voi thuc te don dang mo.
 *
 * Vi sao can: trang thai ban duoc ghi de trong cung transaction voi don hang,
 * nhung van co the lech neu mot request bi rot giua chung (timeout, process bi
 * kill, loi mang khi client ngat ket noi sau khi don da commit nhung truoc khi
 * ban duoc cap nhat, restore backup, sua tay DB...). Khi do ban co the ket
 * "occupied" vinh vien hoac nguoc lai "available" trong khi van con don mo.
 *
 * Quy tac:
 *  - Co don mo (draft/pending)  -> status = occupied
 *  - Khong co don mo, dang occupied -> status = available
 *  - reserved khong co don mo -> giu nguyen reserved
 */
class ReconcileTableStatuses extends Command
{
    protected $signature = 'pos:reconcile-tables
        {--dry-run : Chi bao cao sai lech, khong ghi vao DB}
        {--table= : Chi xu ly mot ban (id hoac table_code)}';

    protected $description = 'Dong bo trang thai ban (dining_tables.status) voi cac don dang mo';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $filter = trim((string) $this->option('table'));

        $changes = DB::transaction(function () use ($filter, $dryRun) {
            $tables = DiningTable::query()
                ->when($filter !== '', function ($query) use ($filter) {
                    $query->where(function ($q) use ($filter) {
                        $q->where('table_code', $filter);
                        if (ctype_digit($filter)) {
                            $q->orWhere('id', (int) $filter);
                        }
                    });
                })
                ->orderBy('area_id')
                ->orderBy('sort_order')
                ->orderBy('id')
                // Khoa theo dung thu tu ma luong tao don dang dung (khoa ban
                // truoc, roi moi doc/ghi don) de khong deadlock va khong de
                // mot don vua tao bi ghi de.
                ->lockForUpdate()
                ->get(['id', 'table_code', 'name', 'status']);

            if ($tables->isEmpty()) {
                return collect();
            }

            /** @var Collection<int, int> $openTableIds */
            $openTableIds = Order::query()
                ->open()
                ->whereNotNull('dining_table_id')
                ->whereIn('dining_table_id', $tables->pluck('id'))
                ->pluck('dining_table_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->flip();

            $changes = collect();

            foreach ($tables as $table) {
                $hasOpenOrder = $openTableIds->has((int) $table->id);
                $current = (string) $table->status;
                $target = $current;

                if ($hasOpenOrder && $current !== 'occupied') {
                    $target = 'occupied';
                } elseif (! $hasOpenOrder && $current === 'occupied') {
                    $target = 'available';
                }

                if ($target === $current) {
                    continue;
                }

                $changes->push([
                    'id' => $table->id,
                    'code' => $table->table_code,
                    'name' => $table->name,
                    'from' => $current,
                    'to' => $target,
                ]);

                if (! $dryRun) {
                    DiningTable::query()->whereKey($table->id)->update(['status' => $target]);
                }
            }

            return $changes;
        });

        if ($changes->isEmpty()) {
            $this->info('Khong co ban nao lech trang thai.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Ma ban', 'Ten ban', 'Tu', 'Sang'],
            $changes->map(fn (array $change) => [
                $change['id'],
                $change['code'],
                $change['name'],
                $change['from'],
                $change['to'],
            ])->all(),
        );

        $summary = sprintf(
            '%s %d ban: %s',
            $dryRun ? '[dry-run] Phat hien' : 'Da dong bo',
            $changes->count(),
            $changes->map(fn (array $c) => "{$c['name']} ({$c['from']} -> {$c['to']})")->implode(', '),
        );

        $this->info($summary);

        if (! $dryRun) {
            ActivityLogger::log('table.reconcile', $summary, [
                'meta' => ['changes' => $changes->all()],
            ]);
        }

        return self::SUCCESS;
    }
}
