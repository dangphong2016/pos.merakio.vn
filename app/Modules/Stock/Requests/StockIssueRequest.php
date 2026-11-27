<?php

namespace App\Modules\Stock\Requests;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StockIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'reason' => ['nullable', 'string', 'max:150'],
            'issue_date' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_type' => ['required', 'in:ingredient,product'],
            'lines.*.ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
            'lines.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'warehouse_id.required' => 'Vui lòng chọn kho xuất.',
            'issue_date.required' => 'Vui lòng chọn ngày xuất.',
            'issue_date.before_or_equal' => 'Ngày xuất không được ở tương lai.',
            'lines.required' => 'Phiếu xuất phải có ít nhất một dòng hàng hóa.',
            'lines.min' => 'Phiếu xuất phải có ít nhất một dòng hàng hóa.',
            'lines.*.quantity.required' => 'Vui lòng nhập số lượng.',
            'lines.*.quantity.gt' => 'Số lượng phải lớn hơn 0.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('lines', []) as $index => $line) {
                $type = $line['item_type'] ?? null;

                if ($type === 'ingredient') {
                    $ingredient = Ingredient::query()->find($line['ingredient_id'] ?? 0);

                    if (! $ingredient) {
                        $validator->errors()->add("lines.$index.ingredient_id", 'Vui lòng chọn nguyên liệu.');
                        continue;
                    }

                    if (! empty($line['unit_id'])) {
                        $allowed = (int) $line['unit_id'] === (int) $ingredient->unit_id
                            || $ingredient->conversions()->where('unit_id', $line['unit_id'])->exists();

                        if (! $allowed) {
                            $validator->errors()->add("lines.$index.unit_id", 'Đơn vị không thuộc nguyên liệu '.$ingredient->name.'.');
                        }
                    }
                }

                if ($type === 'product') {
                    $product = Product::query()->find($line['product_id'] ?? 0);

                    if (! $product) {
                        $validator->errors()->add("lines.$index.product_id", 'Vui lòng chọn sản phẩm.');
                        continue;
                    }

                    if (! $product->isDirect()) {
                        $validator->errors()->add(
                            "lines.$index.product_id",
                            'Chỉ sản phẩm loại bán trực tiếp (direct) mới xuất kho.'
                        );
                    }
                }
            }
        }];
    }
}
