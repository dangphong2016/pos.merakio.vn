<?php

namespace App\Modules\Stock\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockAdjustRequest extends FormRequest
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
            'item_type' => ['required', 'in:ingredient,product'],
            'item_id' => ['required', 'integer', 'min:1'],
            'new_quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_type.required' => 'Thiếu loại hàng hóa.',
            'item_id.required' => 'Thiếu hàng hóa cần điều chỉnh.',
            'new_quantity.required' => 'Vui lòng nhập tồn kho thực tế.',
            'new_quantity.min' => 'Tồn kho thực tế không được âm.',
            'reason.required' => 'Vui lòng ghi lý do điều chỉnh để lưu nhật ký kho.',
        ];
    }
}
