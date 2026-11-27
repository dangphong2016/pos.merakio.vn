<?php

namespace App\Modules\Ingredient\Requests;

use App\Modules\Ingredient\Models\Ingredient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Chuẩn hóa và kiểm tra dữ liệu nguyên liệu + danh sách đơn vị quy đổi.
 *
 * Quy ước:
 *  - unit_id là ĐƠN VỊ CƠ SỞ; mọi tồn kho và giá đều tính theo đơn vị này.
 *  - conversions[*].conversion_factor = số đơn vị cơ sở cho 1 đơn vị đó.
 *  - Dòng của đơn vị cơ sở luôn được thêm vào với hệ số 1 và không thể sửa.
 *  - Chỉ một dòng được đánh dấu mặc định; nếu không chọn, đơn vị cơ sở là mặc định.
 */
class IngredientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        $baseUnitId = (int) ($input['unit_id'] ?? 0);

        /** @var array<int, array<string, mixed>> $rows */
        $rows = [];

        foreach ((array) ($input['conversions'] ?? []) as $row) {
            $unitId = (int) ($row['unit_id'] ?? 0);

            if ($unitId <= 0) {
                continue;
            }

            $isBase = $unitId === $baseUnitId;

            $rows[$unitId] = [
                'unit_id' => $unitId,
                'conversion_factor' => $isBase ? '1' : $this->toFactor($row['conversion_factor'] ?? 0),
                'is_default' => ! empty($row['is_default']) && (string) $row['is_default'] !== '0',
            ];
        }

        // Đơn vị cơ sở luôn tồn tại như một dòng quy đổi hệ số 1.
        if ($baseUnitId > 0) {
            $rows[$baseUnitId] = [
                'unit_id' => $baseUnitId,
                'conversion_factor' => '1',
                'is_default' => (bool) ($rows[$baseUnitId]['is_default'] ?? false),
            ];

            // Đưa dòng đơn vị cơ sở lên đầu để form hiển thị ổn định.
            $base = $rows[$baseUnitId];
            unset($rows[$baseUnitId]);
            $rows = [$baseUnitId => $base] + $rows;
        }

        // Chỉ giữ một dòng mặc định; không chọn thì lấy đơn vị cơ sở.
        $defaultSeen = false;
        foreach ($rows as $unitId => $row) {
            if ($row['is_default'] && ! $defaultSeen) {
                $defaultSeen = true;
                continue;
            }

            if ($row['is_default']) {
                $rows[$unitId]['is_default'] = false;
            }
        }

        if (! $defaultSeen && $rows !== []) {
            $firstKey = array_key_first($rows);
            $rows[$firstKey]['is_default'] = true;
        }

        $code = mb_strtoupper(trim((string) ($input['code'] ?? '')), 'UTF-8');

        if ($code === '') {
            $code = $this->nextCode();
        }

        $this->merge([
            'code' => $code,
            'name' => trim((string) ($input['name'] ?? '')),
            'ingredient_group_id' => (int) ($input['ingredient_group_id'] ?? 0),
            'unit_id' => $baseUnitId,
            'reference_price' => $this->toMoney($input['reference_price'] ?? 0),
            'stock_quantity' => $this->toQuantity($input['stock_quantity'] ?? 0),
            'note' => trim((string) ($input['note'] ?? '')),
            'is_active' => ! empty($input['is_active']) && (string) $input['is_active'] !== '0',
            'conversions' => array_values($rows),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Ingredient|null $ingredient */
        $ingredient = $this->route('ingredient');
        $id = $ingredient?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('ingredients', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'ingredient_group_id' => ['required', 'integer', Rule::exists('ingredient_groups', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'reference_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'stock_quantity' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],

            'conversions' => ['required', 'array', 'min:1', 'max:20'],
            'conversions.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id')],
            'conversions.*.conversion_factor' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'conversions.*.is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã nguyên liệu.',
            'code.unique' => 'Mã nguyên liệu này đã tồn tại.',
            'code.max' => 'Mã nguyên liệu tối đa 50 ký tự.',
            'name.required' => 'Vui lòng nhập tên nguyên liệu.',
            'name.max' => 'Tên nguyên liệu tối đa 150 ký tự.',
            'ingredient_group_id.required' => 'Vui lòng chọn nhóm nguyên liệu.',
            'ingredient_group_id.exists' => 'Nhóm nguyên liệu không hợp lệ.',
            'unit_id.required' => 'Vui lòng chọn đơn vị cơ sở.',
            'unit_id.exists' => 'Đơn vị cơ sở không hợp lệ.',
            'reference_price.required' => 'Vui lòng nhập giá tham chiếu.',
            'reference_price.numeric' => 'Giá tham chiếu phải là số.',
            'reference_price.min' => 'Giá tham chiếu không được âm.',
            'stock_quantity.numeric' => 'Tồn kho phải là số.',
            'stock_quantity.min' => 'Tồn kho không được âm.',
            'note.max' => 'Ghi chú tối đa 255 ký tự.',
            'conversions.required' => 'Cần ít nhất một đơn vị quy đổi.',
            'conversions.max' => 'Mỗi nguyên liệu tối đa 20 đơn vị quy đổi.',
            'conversions.*.unit_id.distinct' => 'Một đơn vị chỉ được khai báo một lần.',
            'conversions.*.unit_id.exists' => 'Đơn vị quy đổi không hợp lệ.',
            'conversions.*.conversion_factor.required' => 'Vui lòng nhập hệ số quy đổi.',
            'conversions.*.conversion_factor.numeric' => 'Hệ số quy đổi phải là số.',
            'conversions.*.conversion_factor.gt' => 'Hệ số quy đổi phải lớn hơn 0.',
        ];
    }

    /** Sinh mã kế tiếp dạng NL001, NL002... khi người dùng để trống. */
    private function nextCode(): string
    {
        $max = (int) Ingredient::query()->max('id');
        $candidate = $max + 1;

        do {
            $code = 'NL'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = Ingredient::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }

    /** Hệ số quy đổi: chấp nhận "1.000,5" hoặc "1000.5". */
    private function toFactor(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return '0';
        }

        $raw = str_replace(' ', '', $raw);

        // Nếu có cả dấu chấm và phẩy: bỏ dấu phân cách nghìn, phẩy thành thập phân.
        if (str_contains($raw, '.') && str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }

        $number = (float) $raw;

        return $number > 0 ? rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.') : '0';
    }

    private function toMoney(mixed $value): string
    {
        $number = (float) $this->toFactor($value);

        return number_format(max(0, $number), 2, '.', '');
    }

    private function toQuantity(mixed $value): string
    {
        $number = (float) $this->toFactor($value);

        return number_format(max(0, $number), 2, '.', '');
    }
}
