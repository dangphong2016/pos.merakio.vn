<?php

namespace App\Modules\Modifier\Requests;

use App\Modules\Order\Models\ModifierGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Chuẩn hóa và kiểm tra dữ liệu nhóm tùy chọn món + danh sách tùy chọn đi kèm.
 *
 * Quy ước dữ liệu:
 *  - selection_type = single  → khách chỉ chọn 1, max_select luôn bị ép về 1.
 *  - selection_type = multiple → max_select = 0 nghĩa là không giới hạn.
 *  - is_default đánh dấu tùy chọn được chọn sẵn khi mở món.
 */
class ModifierGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        $type = ($input['selection_type'] ?? null) === ModifierGroup::TYPE_MULTIPLE
            ? ModifierGroup::TYPE_MULTIPLE
            : ModifierGroup::TYPE_SINGLE;

        $min = $this->toInt($input['min_select'] ?? 0);
        $max = $this->toInt($input['max_select'] ?? 1);

        $min = max(0, min(20, $min));

        if ($type === ModifierGroup::TYPE_SINGLE) {
            $max = 1;
            $min = min(1, $min);
        } else {
            $max = max(0, min(50, $max));
        }

        $rows = [];
        $seen = [];

        foreach ((array) ($input['modifiers'] ?? []) as $index => $row) {
            $name = trim((string) ($row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8');

            // Bỏ dòng trùng tên, giữ dòng xuất hiện trước.
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $rows[] = [
                'id' => ! empty($row['id']) ? (int) $row['id'] : null,
                'name' => mb_substr($name, 0, 100),
                'price' => $this->toMoney($row['price'] ?? 0),
                'is_default' => ! empty($row['is_default']) && (string) $row['is_default'] !== '0',
                'is_active' => ! isset($row['is_active']) || (string) $row['is_active'] !== '0',
                'sort_order' => count($rows) + 1,
            ];
        }

        $this->merge([
            'name' => trim((string) ($input['name'] ?? '')),
            'selection_type' => $type,
            'min_select' => $min,
            'max_select' => $max,
            'sort_order' => max(0, min(9999, $this->toInt($input['sort_order'] ?? 0))),
            'is_active' => ! empty($input['is_active']) && (string) $input['is_active'] !== '0',
            'modifiers' => $rows,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ModifierGroup|null $group */
        $group = $this->route('group');
        $id = $group?->id;

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('modifier_groups', 'name')->ignore($id),
            ],
            'selection_type' => ['required', Rule::in([
                ModifierGroup::TYPE_SINGLE,
                ModifierGroup::TYPE_MULTIPLE,
            ])],
            'min_select' => ['required', 'integer', 'min:0', 'max:20'],
            'max_select' => ['required', 'integer', 'min:0', 'max:50'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],

            'modifiers' => ['array', 'max:100'],
            'modifiers.*.id' => ['nullable', 'integer'],
            'modifiers.*.name' => ['required', 'string', 'max:100'],
            'modifiers.*.price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'modifiers.*.is_default' => ['boolean'],
            'modifiers.*.is_active' => ['boolean'],
            'modifiers.*.sort_order' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên nhóm tùy chọn.',
            'name.unique' => 'Tên nhóm tùy chọn này đã tồn tại.',
            'name.max' => 'Tên nhóm tối đa 100 ký tự.',
            'selection_type.in' => 'Kiểu chọn không hợp lệ.',
            'min_select.min' => 'Số lựa chọn tối thiểu không được âm.',
            'max_select.min' => 'Số lựa chọn tối đa không được âm.',
            'modifiers.max' => 'Mỗi nhóm tối đa 100 tùy chọn.',
            'modifiers.*.name.required' => 'Tên tùy chọn không được để trống.',
            'modifiers.*.name.max' => 'Tên tùy chọn tối đa 100 ký tự.',
            'modifiers.*.price.required' => 'Vui lòng nhập giá cho tùy chọn.',
            'modifiers.*.price.numeric' => 'Giá tùy chọn phải là số.',
            'modifiers.*.price.min' => 'Giá tùy chọn không được âm.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $type = $this->input('selection_type');
            $min = (int) $this->input('min_select');
            $max = (int) $this->input('max_select');
            $rows = (array) $this->input('modifiers', []);

            $activeCount = count(array_filter($rows, fn (array $row) => ! empty($row['is_active'])));
            $defaultCount = count(array_filter($rows, fn (array $row) => ! empty($row['is_default']) && ! empty($row['is_active'])));

            if ($rows === []) {
                $validator->errors()->add('modifiers', 'Nhóm tùy chọn cần ít nhất một tùy chọn.');
            }

            if ($type === ModifierGroup::TYPE_SINGLE) {
                if ($min === 1 && $defaultCount !== 1) {
                    $validator->errors()->add('modifiers', 'Nhóm chọn 1 và bắt buộc chọn phải có đúng một tùy chọn mặc định.');
                }

                if ($defaultCount > 1) {
                    $validator->errors()->add('modifiers', 'Nhóm chọn 1 chỉ được đặt tối đa một tùy chọn mặc định.');
                }
            } else {
                if ($max > 0 && $max < $min) {
                    $validator->errors()->add('max_select', 'Số lựa chọn tối đa phải lớn hơn hoặc bằng số lựa chọn tối thiểu.');
                }

                if ($max > 0 && $defaultCount > $max) {
                    $validator->errors()->add('modifiers', 'Số tùy chọn mặc định không được vượt quá số lựa chọn tối đa ('.$max.').');
                }
            }

            if ($min > 0 && $activeCount < $min) {
                $validator->errors()->add('modifiers', 'Nhóm yêu cầu chọn tối thiểu '.$min.' nhưng chỉ có '.$activeCount.' tùy chọn đang bật.');
            }

            if ($max > 0 && $activeCount < $max) {
                $validator->errors()->add('modifiers', 'Nhóm cho chọn tối đa '.$max.' nhưng chỉ có '.$activeCount.' tùy chọn đang bật.');
            }
        });
    }

    private function toInt(mixed $value): int
    {
        return (int) preg_replace('/[^0-9]/', '', (string) $value);
    }

    private function toMoney(mixed $value): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $value);

        return $digits === '' ? '0' : (string) min(100000000, (int) $digits);
    }
}
