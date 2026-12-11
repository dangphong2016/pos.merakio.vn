<?php

namespace App\Modules\Warehouse\Requests;

use App\Modules\Stock\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Chuẩn hóa và kiểm tra dữ liệu kho (warehouses). Chỉ admin được sửa. */
class WarehouseRequest extends FormRequest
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
            'address' => trim((string) ($input['address'] ?? '')),
            'note' => trim((string) ($input['note'] ?? '')),
            'is_active' => ! empty($input['is_active']) && (string) $input['is_active'] !== '0',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');
        $id = $warehouse?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('warehouses', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã kho.',
            'code.unique' => 'Mã kho này đã tồn tại.',
            'code.max' => 'Mã kho tối đa 50 ký tự.',
            'name.required' => 'Vui lòng nhập tên kho.',
            'name.max' => 'Tên kho tối đa 150 ký tự.',
            'address.max' => 'Địa chỉ tối đa 255 ký tự.',
            'note.max' => 'Ghi chú tối đa 255 ký tự.',
        ];
    }

    /** Sinh mã kế tiếp dạng KHO001, KHO002... khi người dùng để trống. */
    private function nextCode(): string
    {
        $max = (int) Warehouse::query()->max('id');
        $candidate = $max + 1;

        do {
            $code = 'KHO'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = Warehouse::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }
}
