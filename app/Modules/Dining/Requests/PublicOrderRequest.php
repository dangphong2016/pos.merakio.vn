<?php

namespace App\Modules\Dining\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Đơn khách tự gửi từ menu QR. Không cần đăng nhập nên mọi dữ liệu đều bị
 * kiểm tra chặt và giá luôn lấy lại từ DB ở controller.
 */
class PublicOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = [];

        foreach ((array) $this->input('items', []) as $row) {
            $quantity = (int) preg_replace('/\D+/', '', (string) ($row['quantity'] ?? 0));

            $items[] = [
                'variant_id' => (int) ($row['variant_id'] ?? 0),
                'quantity' => max(1, min(20, $quantity ?: 1)),
                'note' => ($note = trim((string) ($row['note'] ?? ''))) !== '' ? mb_substr($note, 0, 200) : null,
                'modifiers' => array_values(array_filter(array_map('intval', (array) ($row['modifiers'] ?? [])))),
            ];
        }

        $this->merge([
            'customer_name' => ($name = trim((string) $this->input('customer_name'))) !== '' ? mb_substr($name, 0, 100) : null,
            'note' => ($note = trim((string) $this->input('note'))) !== '' ? mb_substr($note, 0, 300) : null,
            'items' => $items,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'items.*.modifiers' => ['nullable', 'array', 'max:20'],
            'items.*.modifiers.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Bạn chưa chọn món nào.',
            'items.min' => 'Bạn chưa chọn món nào.',
            'items.max' => 'Mỗi lần gửi tối đa 30 dòng món. Vui lòng chia thành nhiều lần.',
            'items.*.variant_id.required' => 'Món không hợp lệ.',
            'items.*.variant_id.exists' => 'Món không còn bán. Vui lòng tải lại trang.',
            'items.*.quantity.min' => 'Số lượng tối thiểu là 1.',
            'items.*.quantity.max' => 'Mỗi món tối đa 20 phần.',
            'items.*.note.max' => 'Ghi chú món tối đa 200 ký tự.',
        ];
    }
}
