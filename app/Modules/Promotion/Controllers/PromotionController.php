<?php

namespace App\Modules\Promotion\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Product;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Requests\PromotionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PromotionController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $base = Promotion::query()
            ->withCount('items')
            ->search($filters['q'])
            ->ofType($filters['type'])
            ->ofState($filters['state']);

        $promotions = (clone $base)
            ->sorted($filters['sort'])
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = [];

        foreach (array_keys(Promotion::STATES) as $state) {
            $counts[$state] = Promotion::query()->ofState($state)->count();
        }

        $stats = [
            'total' => Promotion::query()->count(),
            'running' => $counts[Promotion::STATE_RUNNING] ?? 0,
            'used' => (int) Promotion::query()->sum('used_count'),
            'ending' => Promotion::query()
                ->where('status', Promotion::STATUS_ACTIVE)
                ->whereNotNull('ends_at')
                ->whereDate('ends_at', '>=', now()->toDateString())
                ->whereDate('ends_at', '<=', now()->addDays(7)->toDateString())
                ->count(),
        ];

        return view('promotion::index', [
            'promotions' => $promotions,
            'filters' => $filters,
            'counts' => $counts,
            'stats' => $stats,
            'types' => Promotion::TYPES,
            'states' => Promotion::STATES,
        ]);
    }

    public function create(): View
    {
        $promotion = new Promotion([
            'code' => $this->nextCode(),
            'type' => Promotion::TYPE_VOUCHER,
            'applies_to' => 'all',
            'status' => Promotion::STATUS_DRAFT,
            'priority' => 0,
            'min_order_amount' => 0,
            'used_count' => 0,
        ]);

        return view('promotion::form', [
            'promotion' => $promotion,
            'items' => [],
            'products' => $this->productOptions(),
            'weekdays' => [],
        ]);
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $promotion = DB::transaction(function () use ($data) {
            $promotion = Promotion::create($this->payload($data));
            $this->syncItems($promotion, $data['items'] ?? []);

            return $promotion;
        });

        ActivityLogger::log('promotion.create', "Tạo khuyến mãi {$promotion->code} – {$promotion->name}", [
            'subject' => $promotion,
            'meta' => ['type' => $promotion->type_label, 'status' => $promotion->status_label],
        ]);

        return redirect()
            ->route('admin.promotions.index')
            ->with('status', "Đã tạo chương trình {$promotion->code}.");
    }

    public function edit(Promotion $promotion): View
    {
        $promotion->load(['items.product:id,code,name']);

        return view('promotion::form', [
            'promotion' => $promotion,
            'items' => $promotion->items
                ->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ])
                ->values()
                ->all(),
            'products' => $this->productOptions(),
            'weekdays' => $promotion->weekday_values,
        ]);
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($promotion, $data) {
            $promotion->update($this->payload($data));
            $this->syncItems($promotion, $data['items'] ?? []);
        });

        ActivityLogger::log('promotion.update', "Cập nhật khuyến mãi {$promotion->code} – {$promotion->name}", [
            'subject' => $promotion,
            'meta' => ['status' => $promotion->status_label],
        ]);

        return redirect()
            ->route('admin.promotions.index')
            ->with('status', "Đã lưu thay đổi cho {$promotion->code}.");
    }

    public function toggle(Request $request, Promotion $promotion): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:draft,active,paused'],
        ]);

        $promotion->update(['status' => $validated['status']]);

        $labels = [
            Promotion::STATUS_ACTIVE => 'kích hoạt',
            Promotion::STATUS_PAUSED => 'tạm dừng',
            Promotion::STATUS_DRAFT => 'chuyển về nháp',
        ];

        ActivityLogger::log('promotion.toggle', "Đã {$labels[$validated['status']]} khuyến mãi {$promotion->code}", [
            'subject' => $promotion,
            'meta' => ['status' => $promotion->status_label],
        ]);

        return back()->with('status', "Đã {$labels[$validated['status']]} chương trình {$promotion->code}.");
    }

    public function duplicate(Promotion $promotion): RedirectResponse
    {
        $copy = DB::transaction(function () use ($promotion) {
            $promotion->load('items');

            $copy = $promotion->replicate(['code', 'used_count', 'created_at', 'updated_at']);
            $copy->code = $this->copyCode($promotion->code);
            $copy->name = mb_substr($promotion->name.' (bản sao)', 0, 150);
            $copy->status = Promotion::STATUS_DRAFT;
            $copy->used_count = 0;
            $copy->save();

            foreach ($promotion->items as $item) {
                $copy->items()->create([
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ]);
            }

            return $copy;
        });

        ActivityLogger::log('promotion.duplicate', "Nhân bản khuyến mãi {$promotion->code} thành {$copy->code}", [
            'subject' => $copy,
        ]);

        return redirect()
            ->route('admin.promotions.edit', $copy)
            ->with('status', "Đã nhân bản thành {$copy->code}, đang ở trạng thái nháp.");
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        ActivityLogger::log('promotion.destroy', "Xóa khuyến mãi {$promotion->code} – {$promotion->name}", [
            'subject' => $promotion,
            'meta' => ['status' => $promotion->status_label],
        ]);

        $code = $promotion->code;
        $promotion->delete();

        return redirect()
            ->route('admin.promotions.index')
            ->with('status', "Đã xóa chương trình {$code}.");
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $query = Promotion::query()
            ->search($filters['q'])
            ->ofType($filters['type'])
            ->ofState($filters['state'])
            ->sorted($filters['sort'])
            ->withCount('items')
            ->limit(5000);

        $filename = 'khuyen-mai-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Mã', 'Tên chương trình', 'Hình thức', 'Ưu đãi', 'Đơn tối thiểu',
                'Giảm tối đa', 'Bắt đầu', 'Kết thúc', 'Khung giờ', 'Ngày áp dụng',
                'Lượt dùng', 'Giới hạn', 'Mỗi khách', 'Trạng thái', 'Ghi chú',
            ], ';');

            foreach ($query->cursor() as $promotion) {
                fputcsv($out, [
                    csv_cell($promotion->code),
                    csv_cell($promotion->name),
                    csv_cell($promotion->type_label),
                    csv_cell($promotion->discount_headline),
                    (float) $promotion->min_order_amount,
                    (float) $promotion->max_discount_amount,
                    $promotion->starts_at?->format('d/m/Y'),
                    $promotion->ends_at?->format('d/m/Y'),
                    csv_cell($promotion->time_window_label),
                    csv_cell($promotion->weekdays_label),
                    $promotion->used_count,
                    $promotion->usage_limit,
                    $promotion->per_customer_limit,
                    csv_cell($promotion->state_label),
                    csv_cell($promotion->notes),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function payload(array $data): array
    {
        return [
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
            'applies_to' => $data['applies_to'],
            'discount_percent' => $data['discount_percent'] ?? null,
            'max_discount_amount' => $data['max_discount_amount'] ?? null,
            'min_order_amount' => $data['min_order_amount'] ?? 0,
            'combo_price' => $data['combo_price'] ?? null,
            'happy_start_time' => $data['happy_start_time'] ?? null,
            'happy_end_time' => $data['happy_end_time'] ?? null,
            'weekdays' => $data['type'] === Promotion::TYPE_HAPPY
                ? implode(',', $data['weekdays'] ?? [])
                : null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'usage_limit' => $data['usage_limit'] ?? null,
            'per_customer_limit' => $data['per_customer_limit'] ?? null,
            'priority' => $data['priority'] ?? 0,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** @param array<int, array{product_id: int, quantity: int}> $items */
    private function syncItems(Promotion $promotion, array $items): void
    {
        $promotion->items()->delete();

        if ($items !== []) {
            $promotion->items()->createMany($items);
        }
    }

    private function nextCode(): string
    {
        $codes = Promotion::query()
            ->where('code', 'like', 'KM%')
            ->pluck('code');

        $max = 0;

        foreach ($codes as $code) {
            if (preg_match('/^KM(\d+)$/', (string) $code, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return 'KM'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private function copyCode(string $code): string
    {
        $base = mb_substr($code, 0, 44);
        $suffix = 2;

        do {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        } while (Promotion::query()->where('code', $candidate)->exists());

        return $candidate;
    }

    private function productOptions()
    {
        return Product::query()
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'product_category_id'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'category' => $product->category?->name,
            ])
            ->values()
            ->all();
    }
}
