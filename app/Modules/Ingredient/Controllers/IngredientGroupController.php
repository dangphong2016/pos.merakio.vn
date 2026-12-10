<?php

namespace App\Modules\Ingredient\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Requests\IngredientGroupRequest;
use App\Modules\Ingredient\Support\IngredientGroupCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quản lý nhóm nguyên liệu (Trà, Sữa, Đường, Topping...). */
class IngredientGroupController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $query = IngredientGroup::query()
            ->withCount('ingredients')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false));

        $query = match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'items' => $query->orderByDesc('ingredients_count')->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderBy('sort_order')->orderBy('name'),
        };

        return view('ingredient::groups.index', [
            'groups' => $query->get(),
            'filters' => $filters,
            'stats' => [
                'total' => IngredientGroup::query()->count(),
                'active' => IngredientGroup::query()->where('is_active', true)->count(),
                'empty' => IngredientGroup::query()->doesntHave('ingredients')->count(),
                'ingredients' => Ingredient::query()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $group = new IngredientGroup([
            'code' => '',
            'name' => '',
            'description' => '',
            'sort_order' => (int) IngredientGroup::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return view('ingredient::groups.form', ['group' => $group]);
    }

    /** Trang nhập nhóm nguyên liệu từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('ingredient::groups.import', [
            'result' => session('import_result'),
            'maxRows' => IngredientGroupCsvImporter::MAX_ROWS,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['', 'Trà', 'Trà khô, trà túi lọc, trà oolong', '1', 'Đang hoạt động'],
            ['', 'Sữa', 'Sữa đặc, sữa tươi, kem béo', '2', 'Đang hoạt động'],
            ['', 'Topping', 'Trân châu, thạch, pudding', '3', 'Tạm ẩn'],
        ];

        $headers = IngredientGroupCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-nhom-nguyen-lieu.csv', [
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

        $importer = new IngredientGroupCsvImporter(updateExisting: $request->boolean('update_existing'));

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'ingredient.group_import',
                "Nhập CSV nhóm nguyên liệu: {$result['created']} mới, {$result['updated']} cập nhật",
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

        $message = "Đã nhập CSV: thêm mới {$result['created']} nhóm";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.ingredients.groups.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    public function store(IngredientGroupRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $group = IngredientGroup::create($data);

        ActivityLogger::log('ingredient.group_create', "Tạo nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
            'meta' => ['code' => $group->code],
        ]);

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã tạo nhóm nguyên liệu \"{$group->name}\".");
    }

    public function edit(IngredientGroup $group): View
    {
        $group->loadCount('ingredients');

        return view('ingredient::groups.form', ['group' => $group]);
    }

    public function update(IngredientGroupRequest $request, IngredientGroup $group): RedirectResponse
    {
        $group->update($request->validated());

        ActivityLogger::log('ingredient.group_update', "Cập nhật nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
            'meta' => ['code' => $group->code],
        ]);

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã lưu thay đổi cho nhóm \"{$group->name}\".");
    }

    public function status(Request $request, IngredientGroup $group): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $group->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('ingredient.group_status', ($group->is_active ? 'Bật' : 'Tạm ẩn')." nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
        ]);

        return back()->with(
            'status',
            ($group->is_active ? 'Đã bật' : 'Đã tạm ẩn')." nhóm \"{$group->name}\"."
        );
    }

    public function destroy(IngredientGroup $group): RedirectResponse
    {
        $count = $group->ingredients()->count();

        if ($count > 0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$group->name}\": nhóm đang chứa {$count} nguyên liệu. "
                .'Hãy chuyển nguyên liệu sang nhóm khác hoặc tạm ẩn nhóm.'
            );
        }

        $name = $group->name;
        $group->delete();

        ActivityLogger::log('ingredient.group_destroy', "Xóa nhóm nguyên liệu {$name}");

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã xóa nhóm \"{$name}\".");
    }
}
