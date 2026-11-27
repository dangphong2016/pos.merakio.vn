<?php

namespace App\Modules\Stock\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockThresholdRequest extends FormRequest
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
            'threshold' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'threshold.required' => 'Vui lòng nhập ngưỡng cảnh báo.',
            'threshold.min' => 'Ngưỡng cảnh báo không được âm.',
        ];
    }
}
