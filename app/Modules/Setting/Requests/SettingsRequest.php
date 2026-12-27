<?php

namespace App\Modules\Setting\Requests;

use App\Modules\Setting\Support\SettingSchema;
use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return SettingSchema::rulesFor((string) $this->route('group'));
    }

    /**
     * Người dùng có thể nhập "20.000" hoặc "5,5": chuẩn hoá về số thuần
     * trước khi validate để các rule numeric/integer hoạt động.
     */
    protected function prepareForValidation(): void
    {
        $fields = SettingSchema::fields((string) $this->route('group'));
        $input = $this->all();

        foreach ($fields as $key => $field) {
            if (! array_key_exists($key, $input) || is_array($input[$key])) {
                continue;
            }

            $raw = trim((string) $input[$key]);

            if ($field['type'] === SettingSchema::TYPE_MONEY || $field['type'] === SettingSchema::TYPE_NUMBER) {
                $digits = preg_replace('/[^\d]/', '', $raw) ?? '';
                $input[$key] = $digits === '' ? null : $digits;
            } elseif ($field['type'] === SettingSchema::TYPE_PERCENT) {
                $input[$key] = $raw === '' ? null : str_replace(',', '.', str_replace(' ', '', $raw));
            } elseif (! empty($field['digits_only'])) {
                $digits = preg_replace('/\D/', '', $raw) ?? '';
                $input[$key] = $digits === '' ? null : $digits;
            } elseif (! empty($field['no_spaces'])) {
                $input[$key] = preg_replace('/\s+/', '', $raw) ?: null;
            } elseif (! empty($field['uppercase_ascii'])) {
                $input[$key] = $raw === '' ? null : mb_strtoupper(
                    preg_replace('/\s+/', ' ', trim(\Illuminate\Support\Str::ascii($raw))) ?? ''
                );
            }
        }

        $this->replace($input);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'integer' => ':attribute phải là số nguyên.',
            'numeric' => ':attribute phải là số.',
            'between' => ':attribute phải nằm trong khoảng :min – :max.',
            'in' => ':attribute không hợp lệ.',
            'email' => ':attribute không đúng định dạng email.',
            'url' => ':attribute không đúng định dạng đường dẫn.',
            'date_format' => ':attribute phải theo dạng HH:MM.',
            'image' => ':attribute phải là file ảnh.',
            'max' => ':attribute vượt quá giới hạn cho phép.',
            'digits' => ':attribute phải gồm đúng :digits chữ số.',
            'regex' => ':attribute chỉ được gồm chữ và số, không dấu cách.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [];

        foreach (SettingSchema::fields((string) $this->route('group')) as $key => $field) {
            $attributes[$key] = $field['label'];
        }

        return $attributes;
    }
}
