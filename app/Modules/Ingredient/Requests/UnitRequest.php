<?php

namespace App\Modules\Ingredient\Requests;

use App\Modules\Ingredient\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Chuẩn hóa dữ liệu đơn vị tính (g, kg, ml, l, hộp, bao...). */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();
        $type = (string) ($input['type'] ?? '');

        $this->merge([
            'name' => trim((string) ($input['name'] ?? '')),
            'symbol' => trim((string) ($input['symbol'] ?? '')),
            'type' => array_key_exists($type, Unit::TYPES) ? $type : Unit::TYPE_OTHER,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Unit|null $unit */
        $unit = $this->route('unit');
        $id = $unit?->id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'symbol' => [
                'required', 'string', 'max:20',
                Rule::unique('units', 'symbol')
                    ->where(fn ($query) => $query->where('type', $this->input('type')))
                    ->ignore($id),
            ],
            'type' => ['required', Rule::in(array_keys(Unit::TYPES))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên đơn vị.',
            'name.max' => 'Tên đơn vị tối đa 100 ký tự.',
            'symbol.required' => 'Vui lòng nhập ký hiệu đơn vị.',
            'symbol.max' => 'Ký hiệu tối đa 20 ký tự.',
            'symbol.unique' => 'Ký hiệu này đã dùng cho một đơn vị cùng nhóm đo.',
            'type.required' => 'Vui lòng chọn nhóm đo.',
            'type.in' => 'Nhóm đo không hợp lệ.',
        ];
    }
}
