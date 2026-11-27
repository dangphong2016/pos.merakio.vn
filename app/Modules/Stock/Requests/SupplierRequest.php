<?php

namespace App\Modules\Stock\Requests;

use App\Modules\Stock\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Chuẩn hóa dữ liệu danh mục nhà cung cấp. */
class SupplierRequest extends FormRequest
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
            'contact_person' => trim((string) ($input['contact_person'] ?? '')) ?: null,
            'phone' => trim((string) ($input['phone'] ?? '')) ?: null,
            'email' => trim((string) ($input['email'] ?? '')) ?: null,
            'address' => trim((string) ($input['address'] ?? '')) ?: null,
            'note' => trim((string) ($input['note'] ?? '')) ?: null,
            'is_active' => ! empty($input['is_active']) && (string) $input['is_active'] !== '0',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Supplier|null $supplier */
        $supplier = $this->route('supplier');
        $id = $supplier?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('suppliers', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->ignore($id)],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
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
            'code.required' => 'Vui lòng nhập mã nhà cung cấp.',
            'code.unique' => 'Mã nhà cung cấp này đã tồn tại.',
            'code.max' => 'Mã nhà cung cấp tối đa 50 ký tự.',
            'name.required' => 'Vui lòng nhập tên nhà cung cấp.',
            'name.unique' => 'Tên nhà cung cấp này đã tồn tại.',
            'name.max' => 'Tên nhà cung cấp tối đa 150 ký tự.',
            'contact_person.max' => 'Người liên hệ tối đa 150 ký tự.',
            'phone.max' => 'Số điện thoại tối đa 30 ký tự.',
            'email.email' => 'Email không đúng định dạng.',
            'email.max' => 'Email tối đa 150 ký tự.',
            'address.max' => 'Địa chỉ tối đa 255 ký tự.',
            'note.max' => 'Ghi chú tối đa 255 ký tự.',
        ];
    }

    private function nextCode(): string
    {
        $max = (int) Supplier::query()->max('id');
        $candidate = $max + 1;

        do {
            $code = 'NCC'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = Supplier::query()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }
}
