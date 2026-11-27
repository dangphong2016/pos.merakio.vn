<?php

namespace App\Modules\Dining\Requests;

use App\Modules\Order\Models\DiningArea;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageStore();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'status' => $this->input('status') === DiningArea::STATUS_INACTIVE
                ? DiningArea::STATUS_INACTIVE
                : DiningArea::STATUS_ACTIVE,
            'sort_order' => max(0, min(9999, (int) preg_replace('/\D+/', '', (string) $this->input('sort_order', 0)))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DiningArea|null $area */
        $area = $this->route('area');

        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('dining_areas', 'code')->ignore($area?->id),
            ],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in([DiningArea::STATUS_ACTIVE, DiningArea::STATUS_INACTIVE])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên khu vực.',
            'name.max' => 'Tên khu vực tối đa 100 ký tự.',
            'code.required' => 'Vui lòng nhập mã khu vực.',
            'code.unique' => 'Mã khu vực này đã được dùng.',
            'code.regex' => 'Mã khu vực chỉ gồm chữ in hoa, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'code.max' => 'Mã khu vực tối đa 50 ký tự.',
            'sort_order.integer' => 'Thứ tự hiển thị phải là số.',
            'status.in' => 'Trạng thái khu vực không hợp lệ.',
        ];
    }
}
