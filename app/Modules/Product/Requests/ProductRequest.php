<?php

namespace App\Modules\Product\Requests;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Chuẩn hóa và kiểm tra dữ liệu sản phẩm + biến thể + công thức pha chế.
 *
 * Cấu trúc gửi lên:
 *  - variants[i][name|price|image|sort_order|is_active]
 *  - variants[i][recipes][j][ingredient_id|unit_id|quantity]
 *  - modifier_groups[]  (id nhóm tùy chọn)
 *
 * Quy ước:
 *  - Mỗi sản phẩm tối thiểu 1 biến thể.
 *  - Sản phẩm type=recipe: mỗi biến thể phải có ít nhất 1 dòng công thức,
 *    đơn vị của dòng công thức phải thuộc nguyên liệu đã chọn.
 *  - type=direct|none: bỏ qua toàn bộ công thức gửi lên.
 */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        $type = (string) ($input['type'] ?? Product::TYPE_RECIPE);

        if (! array_key_exists($type, Product::TYPES)) {
            $type = Product::TYPE_RECIPE;
        }

        $variants = [];

        foreach ((array) ($input['variants'] ?? []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $id = ! empty($row['id']) ? (int) $row['id'] : null;

            // Bỏ dòng trống hoàn toàn (dòng mới chưa nhập gì).
            if ($name === '' && $id === null) {
                continue;
            }

            $recipes = [];
            $seenIngredients = [];

            if ($type === Product::TYPE_RECIPE) {
                foreach ((array) ($row['recipes'] ?? []) as $recipe) {
                    $ingredientId = (int) ($recipe['ingredient_id'] ?? 0);

                    if ($ingredientId <= 0) {
                        continue;
                    }

                    // Mỗi nguyên liệu chỉ xuất hiện một lần trong một biến thể.
                    if (isset($seenIngredients[$ingredientId])) {
                        continue;
                    }
                    $seenIngredients[$ingredientId] = true;

                    $recipes[] = [
                        'ingredient_id' => $ingredientId,
                        'unit_id' => (int) ($recipe['unit_id'] ?? 0),
                        'quantity' => $this->toQuantity($recipe['quantity'] ?? 0),
                    ];
                }
            }

            $variants[] = [
                'id' => $id,
                'name' => mb_substr($name, 0, 100),
                'price' => $this->toMoney($row['price'] ?? 0),
                'is_active' => $this->toBool($row['is_active'] ?? true),
                'remove_image' => $this->toBool($row['remove_image'] ?? false),
                'recipe_note' => mb_substr(trim((string) ($row['recipe_note'] ?? '')), 0, 2000),
                'recipes' => $recipes,
            ];
        }

        $code = mb_strtoupper(trim((string) ($input['code'] ?? '')), 'UTF-8');

        if ($code === '') {
            $code = $this->nextCode();
        }

        $modifierGroups = array_values(array_unique(array_map(
            'intval',
            array_filter((array) ($input['modifier_groups'] ?? []), fn ($value) => (int) $value > 0)
        )));

        $this->merge([
            'code' => $code,
            'name' => trim((string) ($input['name'] ?? '')),
            'product_category_id' => (int) ($input['product_category_id'] ?? 0),
            'type' => $type,
            'description' => trim((string) ($input['description'] ?? '')),
            'sort_order' => max(0, min(9999, (int) ($input['sort_order'] ?? 0))),
            'is_active' => $this->toBool($input['is_active'] ?? false),
            'remove_image' => $this->toBool($input['remove_image'] ?? false),
            'variants' => $variants,
            'modifier_groups' => $modifierGroups,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $id = $product?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('products', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'product_category_id' => ['required', 'integer', Rule::exists('product_categories', 'id')],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
            'remove_image' => ['boolean'],

            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],

            'variants' => ['required', 'array', 'min:1', 'max:30'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'variants.*.is_active' => ['boolean'],
            'variants.*.remove_image' => ['boolean'],
            'variants.*.recipe_note' => ['nullable', 'string', 'max:2000'],
            'variants.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'variants.*.recipes' => ['array', 'max:50'],
            'variants.*.recipes.*.ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')],
            'variants.*.recipes.*.unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'variants.*.recipes.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],

            'modifier_groups' => ['array', 'max:50'],
            'modifier_groups.*' => ['integer', Rule::exists('modifier_groups', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã sản phẩm.',
            'code.unique' => 'Mã sản phẩm này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên sản phẩm.',
            'name.max' => 'Tên sản phẩm tối đa 150 ký tự.',
            'product_category_id.required' => 'Vui lòng chọn danh mục món.',
            'product_category_id.exists' => 'Danh mục món không hợp lệ.',
            'type.required' => 'Vui lòng chọn dạng sản phẩm.',
            'type.in' => 'Dạng sản phẩm không hợp lệ.',
            'sort_order.integer' => 'Thứ tự hiển thị phải là số.',
            'image.image' => 'Ảnh sản phẩm phải là file hình ảnh.',
            'image.mimes' => 'Ảnh sản phẩm chỉ hỗ trợ JPG, PNG hoặc WEBP.',
            'image.max' => 'Ảnh sản phẩm tối đa 4MB.',
            'variants.required' => 'Sản phẩm cần ít nhất một biến thể.',
            'variants.min' => 'Sản phẩm cần ít nhất một biến thể.',
            'variants.max' => 'Mỗi sản phẩm tối đa 30 biến thể.',
            'variants.*.name.required' => 'Vui lòng nhập tên biến thể.',
            'variants.*.name.distinct' => 'Tên biến thể bị trùng.',
            'variants.*.name.max' => 'Tên biến thể tối đa 100 ký tự.',
            'variants.*.recipe_note.max' => 'Ghi chú công thức tối đa 2000 ký tự.',
            'variants.*.price.required' => 'Vui lòng nhập giá bán cho biến thể.',
            'variants.*.price.numeric' => 'Giá bán phải là số.',
            'variants.*.price.min' => 'Giá bán không được âm.',
            'variants.*.image.mimes' => 'Ảnh biến thể chỉ hỗ trợ JPG, PNG hoặc WEBP.',
            'variants.*.image.max' => 'Ảnh biến thể tối đa 4MB.',
            'variants.*.recipes.*.ingredient_id.required' => 'Vui lòng chọn nguyên liệu cho dòng công thức.',
            'variants.*.recipes.*.ingredient_id.exists' => 'Nguyên liệu không hợp lệ.',
            'variants.*.recipes.*.unit_id.required' => 'Vui lòng chọn đơn vị cho nguyên liệu.',
            'variants.*.recipes.*.unit_id.exists' => 'Đơn vị không hợp lệ.',
            'variants.*.recipes.*.quantity.required' => 'Vui lòng nhập định lượng nguyên liệu.',
            'variants.*.recipes.*.quantity.gt' => 'Định lượng nguyên liệu phải lớn hơn 0.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $type = (string) $this->input('type');
            $variants = (array) $this->input('variants', []);

            if ($variants === []) {
                return;
            }

            // Tên biến thể không phân biệt hoa thường.
            $names = array_map(fn (array $variant) => mb_strtolower(trim($variant['name'])), $variants);

            if (count($names) !== count(array_unique($names))) {
                $validator->errors()->add('variants', 'Tên biến thể bị trùng (không phân biệt hoa thường).');
            }

            if ($type !== Product::TYPE_RECIPE) {
                return;
            }

            /** @var array<int, array<int, true>> $allowedUnits */
            $allowedUnits = Ingredient::query()
                ->with(['conversions:id,ingredient_id,unit_id'])
                ->get(['id', 'unit_id'])
                ->mapWithKeys(function (Ingredient $ingredient) {
                    $units = [$ingredient->unit_id => true];

                    foreach ($ingredient->conversions as $conversion) {
                        $units[$conversion->unit_id] = true;
                    }

                    return [$ingredient->id => $units];
                })
                ->all();

            foreach ($variants as $index => $variant) {
                $label = $variant['name'] !== '' ? $variant['name'] : ('#'.($index + 1));
                $recipes = (array) ($variant['recipes'] ?? []);

                if ($recipes === []) {
                    $validator->errors()->add(
                        "variants.{$index}.recipes",
                        "Biến thể \"{$label}\" cần ít nhất một nguyên liệu trong công thức."
                    );
                }

                foreach ($recipes as $recipeIndex => $recipe) {
                    $ingredientId = (int) ($recipe['ingredient_id'] ?? 0);
                    $unitId = (int) ($recipe['unit_id'] ?? 0);

                    if ($ingredientId > 0 && $unitId > 0 && ! isset($allowedUnits[$ingredientId][$unitId])) {
                        $validator->errors()->add(
                            "variants.{$index}.recipes.{$recipeIndex}.unit_id",
                            "Đơn vị đã chọn không thuộc nguyên liệu của biến thể \"{$label}\"."
                        );
                    }
                }
            }
        });
    }

    /** Sinh mã kế tiếp dạng SP016, SP017… khi để trống. */
    private function nextCode(): string
    {
        $candidate = (int) Product::query()->max('id') + 1;

        do {
            $code = 'SP'.str_pad((string) $candidate, 3, '0', STR_PAD_LEFT);
            $exists = Product::withTrashed()->where('code', $code)->exists();
            $candidate++;
        } while ($exists);

        return $code;
    }

    private function toBool(mixed $value): bool
    {
        return ! empty($value) && (string) $value !== '0';
    }

    /** Định lượng: chấp nhận "1.000,5" hoặc "1000.5", lưu 4 chữ số thập phân. */
    private function toQuantity(mixed $value): string
    {
        $number = $this->toNumber($value);

        return number_format(max(0, $number), 4, '.', '');
    }

    /** Tiền VND: bỏ mọi dấu phân cách nghìn, lưu 2 chữ số thập phân. */
    private function toMoney(mixed $value): string
    {
        $raw = trim((string) $value);
        $raw = str_replace(' ', '', $raw);

        if (str_contains($raw, '.') && str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }

        $number = (float) $raw;

        return number_format(max(0, $number), 2, '.', '');
    }

    private function toNumber(mixed $value): float
    {
        $raw = trim((string) $value);
        $raw = str_replace(' ', '', $raw);

        if (str_contains($raw, '.') && str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }

        return (float) $raw;
    }
}
