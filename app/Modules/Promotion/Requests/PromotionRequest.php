<?php

namespace App\Modules\Promotion\Requests;

use App\Modules\Promotion\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * Chuẩn hóa dữ liệu người dùng nhập: tiền có dấu chấm, phần trăm có dấu phẩy,
     * ngày dd/mm/yyyy, checkbox thứ trong tuần...
     */
    protected function prepareForValidation(): void
    {
        $input = $this->all();

        $input['code'] = mb_strtoupper(trim((string) ($input['code'] ?? '')));
        $input['name'] = trim((string) ($input['name'] ?? ''));
        $input['discount_percent'] = $this->toPercent($input['discount_percent'] ?? null);
        $input['max_discount_amount'] = $this->toMoney($input['max_discount_amount'] ?? null);
        $input['min_order_amount'] = $this->toMoney($input['min_order_amount'] ?? null);
        $input['combo_price'] = $this->toMoney($input['combo_price'] ?? null);
        $input['usage_limit'] = $this->toNullableInt($input['usage_limit'] ?? null);
        $input['per_customer_limit'] = $this->toNullableInt($input['per_customer_limit'] ?? null);
        $input['priority'] = $this->toNullableInt($input['priority'] ?? null) ?? 0;

        $weekdays = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($input['weekdays'] ?? [])
        ), fn (int $day) => $day >= 1 && $day <= 7)));
        sort($weekdays);
        $input['weekdays'] = $weekdays;

        if (($input['type'] ?? null) !== Promotion::TYPE_HAPPY) {
            $input['happy_start_time'] = null;
            $input['happy_end_time'] = null;
            $input['weekdays'] = [];
        }

        if (($input['type'] ?? null) !== Promotion::TYPE_COMBO) {
            $input['combo_price'] = null;
        }

        if (! in_array($input['type'] ?? '', [Promotion::TYPE_VOUCHER, Promotion::TYPE_HAPPY], true)) {
            $input['discount_percent'] = null;
        }

        $items = [];

        foreach ((array) ($input['items'] ?? []) as $row) {
            $productId = (int) ($row['product_id'] ?? 0);

            if ($productId <= 0) {
                continue;
            }

            $items[] = [
                'product_id' => $productId,
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
            ];
        }

        $input['items'] = $items;

        $this->merge($input);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Promotion|null $promotion */
        $promotion = $this->route('promotion');
        $id = $promotion?->id;
        $isCombo = $this->input('type') === Promotion::TYPE_COMBO;
        $isHappy = $this->input('type') === Promotion::TYPE_HAPPY;
        $isPercent = in_array($this->input('type'), [Promotion::TYPE_VOUCHER, Promotion::TYPE_HAPPY], true);

        return [
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('promotions', 'code')->ignore($id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Promotion::TYPES))],
            'applies_to' => ['required', Rule::in(['all', 'product'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in([
                Promotion::STATUS_DRAFT,
                Promotion::STATUS_ACTIVE,
                Promotion::STATUS_PAUSED,
            ])],

            'discount_percent' => [$isPercent ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:100'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'combo_price' => [$isCombo ? 'required' : 'nullable', 'numeric', 'min:0'],

            'happy_start_time' => [$isHappy ? 'required' : 'nullable', 'date_format:H:i'],
            'happy_end_time' => [$isHappy ? 'required' : 'nullable', 'date_format:H:i'],
            'weekdays' => $isHappy ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],

            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],

            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],

            'notes' => ['nullable', 'string', 'max:1000'],

            'items' => ['array'],
            'items.*.product_id' => ['integer', 'exists:products,id'],
            'items.*.quantity' => ['integer', 'min:1', 'max:99'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã chương trình.',
            'code.unique' => 'Mã chương trình này đã tồn tại.',
            'code.regex' => 'Mã chỉ gồm chữ in hoa, số và các ký tự . _ -',
            'name.required' => 'Vui lòng nhập tên chương trình.',
            'type.required' => 'Chọn hình thức khuyến mãi.',
            'discount_percent.required' => 'Nhập mức giảm giá %.',
            'discount_percent.gt' => 'Mức giảm phải lớn hơn 0%.',
            'discount_percent.max' => 'Mức giảm không vượt quá 100%.',
            'combo_price.required' => 'Nhập giá combo trọn gói.',
            'happy_start_time.required' => 'Chọn giờ bắt đầu happy hour.',
            'happy_end_time.required' => 'Chọn giờ kết thúc happy hour.',
            'weekdays.required' => 'Chọn ít nhất một ngày áp dụng.',
            'weekdays.min' => 'Chọn ít nhất một ngày áp dụng.',
            'weekdays.array' => 'Danh sách ngày áp dụng không hợp lệ.',
            'ends_at.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
            'usage_limit.min' => 'Giới hạn lượt dùng phải từ 1 trở lên.',
            'items.*.product_id.exists' => 'Món đã chọn không còn tồn tại.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $type = $this->input('type');

            if ($type === Promotion::TYPE_COMBO && count((array) $this->input('items', [])) === 0) {
                $validator->errors()->add('items', 'Combo cần ít nhất một món.');
            }

            if ($this->input('happy_start_time') && $this->input('happy_end_time')
                && strtotime((string) $this->input('happy_end_time')) <= strtotime((string) $this->input('happy_start_time'))) {
                $validator->errors()->add('happy_end_time', 'Giờ kết thúc phải sau giờ bắt đầu.');
            }

            $limit = $this->input('usage_limit');

            if ($limit !== null && (int) $limit < (int) ($this->route('promotion')?->used_count ?? 0)) {
                $validator->errors()->add('usage_limit', 'Giới hạn lượt dùng không thể nhỏ hơn số lượt đã dùng ('.(int) ($this->route('promotion')?->used_count ?? 0).').');
            }
        });
    }

    private function toMoney(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', (string) $value);

        return $digits === '' ? null : (string) (int) $digits;
    }

    private function toPercent(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string) $value));

        return $clean === '' ? null : $clean;
    }

    private function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) preg_replace('/[^0-9]/', '', (string) $value);
    }
}
