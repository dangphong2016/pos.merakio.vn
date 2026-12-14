<?php

namespace App\Modules\Ingredient\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Ingredient\Requests\UnitRequest;
use App\Modules\Ingredient\Support\UnitCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Danh mục đơn vị tính dùng chung (g, kg, ml, l, hộp, bao...).
 *
 * Đơn vị đã gắn với nguyên liệu hoặc quy đổi sẽ không xóa được — chỉ có thể
 * để nguyên và không dùng nữa.
 */
class UnitController extends Controller
{
    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('ingredient::units.index', [
            'units' => $this->buildQuery($filters)->get(),
            'filters' => $filters,
            'types' => Unit::TYPES,
            'stats' => [
                'total' => Unit::query()->count(),
                'types' => Unit::query()->distinct()->count('type'),
                'unused' => Unit::query()->doesntHave('ingredients')->doesntHave('ingredientUnits')->count(),
                'links' => IngredientUnit::query()->count(),
            ],
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Đúng 3 cột của UnitCsvImporter (TEMPLATE_HEADERS) nên file xuất ra nhập
     * lại được qua trang Nhập CSV: một dòng cho mỗi đơn vị tính.
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildQuery($this->filters($request))->limit(self::EXPORT_LIMIT);

        $filename = 'don-vi-tinh-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', UnitCsvImporter::TEMPLATE_HEADERS), ';');

            foreach ($query->cursor() as $unit) {
                fputcsv($out, [
                    csv_cell($unit->name),
                    csv_cell($unit->symbol),
                    csv_cell($unit->type_label),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{q: string, type: string, sort: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'sort' => (string) $request->query('sort', 'type'),
        ];
    }

    /** @param  array{q: string, type: string, sort: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        $query = Unit::query()
            ->withCount(['ingredients', 'ingredientUnits'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('symbol', 'like', $like);
                });
            })
            ->when(array_key_exists($filters['type'], Unit::TYPES), fn ($query) => $query->where('type', $filters['type']));

        return match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'usage' => $query->orderByDesc('ingredients_count')->orderByDesc('ingredient_units_count'),
            'newest' => $query->orderByDesc('id'),
            default => $query->orderBy('type')->orderBy('name'),
        };
    }

    public function create(): View
    {
        $unit = new Unit(['name' => '', 'symbol' => '', 'type' => Unit::TYPE_WEIGHT]);

        return view('ingredient::units.form', ['unit' => $unit, 'types' => Unit::TYPES]);
    }

    /** Trang nhập đơn vị tính từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('ingredient::units.import', [
            'result' => session('import_result'),
            'maxRows' => UnitCsvImporter::MAX_ROWS,
            'types' => Unit::TYPES,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['Gram', 'g', Unit::TYPES[Unit::TYPE_WEIGHT]],
            ['Kilogram', 'kg', Unit::TYPES[Unit::TYPE_WEIGHT]],
            ['Hộp', 'hộp', Unit::TYPES[Unit::TYPE_QUANTITY]],
        ];

        $headers = UnitCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-don-vi-tinh.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'update_existing' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
        ]);

        $importer = new UnitCsvImporter(updateExisting: $request->boolean('update_existing'));

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'ingredient.unit_import',
                "Nhập CSV đơn vị tính: {$result['created']} mới, {$result['updated']} cập nhật",
                [
                    'meta' => [
                        'created' => $result['created'],
                        'updated' => $result['updated'],
                        'skipped' => $result['skipped'],
                        'file' => $validated['file']->getClientOriginalName(),
                    ],
                ]
            );
        }

        $message = "Đã nhập CSV: thêm mới {$result['created']} đơn vị";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.ingredients.units.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        $unit = Unit::create($request->validated());

        ActivityLogger::log('ingredient.unit_create', "Tạo đơn vị tính {$unit->display_name}", [
            'subject' => $unit,
            'meta' => ['unit' => $unit->symbol],
        ]);

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã tạo đơn vị \"{$unit->display_name}\".");
    }

    public function edit(Unit $unit): View
    {
        $unit->loadCount(['ingredients', 'ingredientUnits']);

        return view('ingredient::units.form', ['unit' => $unit, 'types' => Unit::TYPES]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        $unit->update($request->validated());

        ActivityLogger::log('ingredient.unit_update', "Cập nhật đơn vị tính {$unit->display_name}", [
            'subject' => $unit,
            'meta' => ['unit' => $unit->symbol],
        ]);

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã lưu thay đổi cho đơn vị \"{$unit->display_name}\".");
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $asBase = $unit->ingredients()->count();
        $asConversion = $unit->ingredientUnits()->count();
        $inRecipes = DB::table('product_variant_recipes')->where('unit_id', $unit->id)->count();

        if ($asBase + $asConversion + $inRecipes > 0) {
            $parts = [];

            if ($asBase > 0) {
                $parts[] = $asBase.' nguyên liệu dùng làm đơn vị cơ sở';
            }
            if ($asConversion > 0) {
                $parts[] = $asConversion.' dòng quy đổi';
            }
            if ($inRecipes > 0) {
                $parts[] = $inRecipes.' công thức món';
            }

            return back()->with(
                'error',
                "Không thể xóa đơn vị \"{$unit->display_name}\": đang được dùng ở "
                .implode(', ', $parts).'.'
            );
        }

        $name = $unit->display_name;
        $unit->delete();

        ActivityLogger::log('ingredient.unit_destroy', "Xóa đơn vị tính {$name}");

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã xóa đơn vị \"{$name}\".");
    }
}
