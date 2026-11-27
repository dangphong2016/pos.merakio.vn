<?php

namespace App\Modules\Ingredient\Requests;

use App\Modules\Ingredient\Models\IngredientGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Chuẩn hóa dữ liệu nhóm nguyên liệu (Trà, Sữa, Đường...). */
class IngredientGroupRequest extends FormRequest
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
        /** @var IngredientGroup|null $group */
        $group = $this->route('group');
        $id = $group?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('ingredient_groups', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('ingredient_groups', 'name')->ignore($id)],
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
            'code.required' => 'Vui lòng nhập mã nhóm nguyên liệu.',
            'code.unique' => 'Mã nhóm này đã tồn tại.',
            'code.max' => 'Mã nhóm tối đa 50 ký tự.',
            'name.required' => 'Vui lòng nhập tên nhóm nguyên liệu.',
            'name.unique' => 'Tên nhóm này đã tồn tại.',
            'name.max' => 'Tên nhóm tối đa 150 ký tự.',
            'description.max' => 'Mô tả tối đa 255 ký tự.',
            'sort_order.integer' => 'Thứ tự phải là số nguyên.',
        ];
    }

    private function nextCode(): string
    {
        $max = (int) IngredientGroup::query()->max('id');
        $candidate = $max + 1;

        do {
            $code = 'NLG'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = IngredientGroup::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }
}
