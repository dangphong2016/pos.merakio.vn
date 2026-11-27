<?php

namespace App\Modules\Dining\Requests;

use App\Modules\Order\Models\DiningTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageStore();
    }

    protected function prepareForValidation(): void
    {
        $digits = fn ($value) => (int) preg_replace('/\D+/', '', (string) $value);

        $status = (string) $this->input('status', DiningTable::STATUS_AVAILABLE);

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'table_code' => mb_strtoupper(trim((string) $this->input('table_code'))),
            'area_id' => $digits($this->input('area_id')),
            'capacity' => max(1, min(50, $digits($this->input('capacity', 4)))),
            'sort_order' => max(0, min(9999, $digits($this->input('sort_order', 0)))),
            'notes' => ($notes = trim((string) $this->input('notes'))) !== '' ? $notes : null,
            'status' => in_array($status, DiningTable::MANUAL_STATUSES, true)
                ? $status
                : DiningTable::STATUS_AVAILABLE,
            'is_active' => (string) $this->input('is_active', '1') !== '0',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DiningTable|null $table */
        $table = $this->route('table');

        return [
            'name' => ['required', 'string', 'max:100'],
            'table_code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('dining_tables', 'table_code')->ignore($table?->id),
            ],
            'area_id' => ['required', 'integer', Rule::exists('dining_areas', 'id')],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(DiningTable::MANUAL_STATUSES)],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên bàn.',
            'table_code.required' => 'Vui lòng nhập mã bàn.',
            'table_code.unique' => 'Mã bàn này đã được dùng.',
            'table_code.regex' => 'Mã bàn chỉ gồm chữ in hoa, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'area_id.required' => 'Vui lòng chọn khu vực cho bàn.',
            'area_id.exists' => 'Khu vực đã chọn không tồn tại.',
            'capacity.min' => 'Sức chứa tối thiểu là 1 chỗ.',
            'capacity.max' => 'Sức chứa tối đa là 50 chỗ.',
            'status.in' => 'Trạng thái bàn không hợp lệ.',
        ];
    }
}
