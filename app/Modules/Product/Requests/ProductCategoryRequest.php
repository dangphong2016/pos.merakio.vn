<?php

namespace App\Modules\Product\Requests;

use App\Modules\Order\Models\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Chuẩn hóa dữ liệu danh mục món (mã tự sinh CAT### khi để trống). */
class ProductCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();
        $code = mb_strtoupper(trim((string) ($input['code'] ?? '')), 'UTF-8');

        if ($code === '') {
            $code = $this->nextCode();
        }

        $this->merge([
            'code' => $code,
            'name' => trim((string) ($input['name'] ?? '')),
            'description' => trim((string) ($input['description'] ?? '')),
            'sort_order' => max(0, min(9999, (int) ($input['sort_order'] ?? 0))),
            'is_active' => ! empty($input['is_active']) && (string) $input['is_active'] !== '0',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ProductCategory|null $category */
        $category = $this->route('category');
        $id = $category?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('product_categories', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('product_categories', 'name')->ignore($id)],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã danh mục.',
            'code.unique' => 'Mã danh mục này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên danh mục.',
            'name.unique' => 'Tên danh mục này đã tồn tại.',
            'name.max' => 'Tên danh mục tối đa 150 ký tự.',
            'description.max' => 'Mô tả tối đa 255 ký tự.',
            'sort_order.integer' => 'Thứ tự hiển thị phải là số.',
        ];
    }

    private function nextCode(): string
    {
        $candidate = (int) ProductCategory::query()->max('id') + 1;

        do {
            $code = 'CAT'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = ProductCategory::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }
}
