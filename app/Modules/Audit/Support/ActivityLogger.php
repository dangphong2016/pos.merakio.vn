<?php

namespace App\Modules\Audit\Support;

use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Central entry point for writing the staff activity journal.
 *
 * Logging must never break a POS operation: every failure is swallowed and
 * reported to the Laravel log instead of bubbling up to the cashier.
 */
final class ActivityLogger
{
    private static bool $loggedThisRequest = false;

    /**
     * Record one staff action.
     *
     * Supported context keys:
     * - user: User|int|null        actor override (login/logout, CLI)
     * - order: Order|null          order the action belongs to
     * - table: DiningTable|null    table snapshot
     * - subject: Model|null        generic subject (order item, ...)
     * - amount: float|int|null     money involved (VND)
     * - meta: array                extra detail chips
     * - dedupe: int                seconds to suppress identical duplicates
     */
    public static function log(string $action, string $description, array $context = []): ?ActivityLog
    {
        try {
            $request = self::request();
            $user = self::resolveUser($context['user'] ?? null, $request);

            /** @var Order|null $order */
            $order = $context['order'] ?? null;
            if (! $order instanceof Order && ! empty($context['order_id'])) {
                $order = Order::query()->find($context['order_id']);
            }

            /** @var DiningTable|null $table */
            $table = $context['table'] ?? null;
            if (! $table instanceof DiningTable && ! empty($context['table_id'])) {
                $table = DiningTable::query()->find($context['table_id']);
            }
            if (! $table instanceof DiningTable && $order instanceof Order && $order->dining_table_id) {
                $table = $order->table;
            }

            /** @var Model|null $subject */
            $subject = $context['subject'] ?? null;

            $dedupe = (int) ($context['dedupe'] ?? 0);
            if ($dedupe > 0) {
                $key = 'activity:dedupe:'.md5(implode('|', [
                    $action,
                    $user?->id ?? 0,
                    $order?->id ?? 0,
                    $subject instanceof Model ? $subject->getKey() : 0,
                    $description,
                ]));

                if (! Cache::add($key, 1, $dedupe)) {
                    return null;
                }
            }

            $ip = $request?->ip();
            $geo = GeoIpLocator::locate($ip);

            $log = ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'user_role' => $user?->role,
                'action' => $action,
                'category' => ActivityLog::ACTIONS[$action][1] ?? ActivityLog::CATEGORY_SYSTEM,
                'description' => mb_substr($description, 0, 500),
                'subject_type' => $subject instanceof Model ? class_basename($subject) : null,
                'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
                'order_id' => $order?->id,
                'order_code' => $order?->code,
                'table_id' => $table?->id,
                'table_name' => $table?->name,
                'amount' => $context['amount'] ?? null,
                'meta' => $context['meta'] ?? null,
                'ip_address' => $ip,
                'geo_city' => $geo['city'] ?? null,
                'geo_region' => $geo['region'] ?? null,
                'geo_country' => $geo['country'] ?? null,
                'geo_country_code' => $geo['country_code'] ?? null,
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);

            self::markLogged($request);

            return $log;
        } catch (Throwable $e) {
            Log::warning('activity-log: failed to record '.$action.': '.$e->getMessage());

            return null;
        }
    }

    /** True when the current request already produced an explicit journal row. */
    public static function loggedThisRequest(): bool
    {
        if (self::$loggedThisRequest) {
            return true;
        }

        $request = self::request();

        return $request !== null && (bool) $request->attributes->get('activity_logged', false);
    }

    public static function markLogged(?Request $request = null): void
    {
        self::$loggedThisRequest = true;
        $request?->attributes->set('activity_logged', true);
    }

    public static function actionLabel(string $action): string
    {
        return ActivityLog::ACTIONS[$action][0] ?? $action;
    }

    private static function resolveUser(User|int|null $user, ?Request $request): ?User
    {
        if ($user instanceof User) {
            return $user;
        }

        if (is_int($user)) {
            return User::query()->find($user);
        }

        if (! $request) {
            return null;
        }

        try {
            return $request->user();
        } catch (Throwable) {
            return null;
        }
    }

    private static function request(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = request();

        return $request instanceof Request ? $request : null;
    }
}
