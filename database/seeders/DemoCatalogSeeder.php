<?php

namespace Database\Seeders;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Product\Models\ProductVariantRecipe;
use App\Modules\Stock\Models\StockIssue;
use App\Modules\Stock\Models\StockReceipt;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Models\Supplier;
use App\Modules\Stock\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reset toàn bộ dữ liệu danh mục nguyên liệu / sản phẩm / kho và tạo lại dữ liệu demo.
 *
 * LƯU Ý: seeder này XOÁ cứng sản phẩm + nguyên liệu + phiếu kho hiện có.
 * Lịch sử đơn hàng vẫn được giữ, nhưng order_items.product_id / product_variant_id
 * được đặt về NULL (tên món vẫn lưu dạng snapshot trong order_items.name).
 *
 * Chạy: php artisan db:seed --class=DemoCatalogSeeder
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today();
        $userId = (int) (DB::table('users')->orderBy('id')->value('id') ?? 1);

        // ---------------------------------------------------------------
        // 1. Dọn dữ liệu cũ (tắt FK để truncate sạch, reset AUTO_INCREMENT)
        // ---------------------------------------------------------------
        DB::table('order_items')->update(['product_id' => null, 'product_variant_id' => null]);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        foreach ([
            'stock_movements',
            'stock_issue_items',
            'stock_issues',
            'stock_receipt_items',
            'stock_receipts',
            'product_variant_recipes',
            'product_modifier_group',
            'promotion_items',
            'product_variants',
            'products',
            'product_categories',
            'ingredient_units',
            'ingredients',
            'ingredient_groups',
            'suppliers',
            'warehouses',
        ] as $table) {
            DB::table($table)->truncate();
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        // ---------------------------------------------------------------
        // 2. Đơn vị tính (giữ nguyên bộ đơn vị dùng chung, tạo nếu thiếu)
        // ---------------------------------------------------------------
        $unitDefs = [
            ['Gram', 'g', Unit::TYPE_WEIGHT],
            ['Kilogram', 'kg', Unit::TYPE_WEIGHT],
            ['Milliliter', 'ml', Unit::TYPE_VOLUME],
            ['Liter', 'l', Unit::TYPE_VOLUME],
            ['Piece', 'cái', Unit::TYPE_QUANTITY],
            ['Pack', 'gói', Unit::TYPE_QUANTITY],
            ['Box', 'hộp', Unit::TYPE_QUANTITY],
            ['Bag', 'bao', Unit::TYPE_QUANTITY],
            ['Thùng', 'thùng', Unit::TYPE_QUANTITY],
        ];

        foreach ($unitDefs as [$name, $symbol, $type]) {
            Unit::query()->firstOrCreate(['symbol' => $symbol], ['name' => $name, 'type' => $type]);
        }

        $units = Unit::query()->get()->keyBy('symbol');

        $unitId = fn (string $symbol): int => (int) $units[$symbol]->id;

        // ---------------------------------------------------------------
        // 3. Nhóm nguyên liệu
        // ---------------------------------------------------------------
        $groups = [
            ['TEA', 'Trà', 'Trà đen, trà xanh, trà ô long, trà lài...', 1],
            ['MILK', 'Sữa & kem', 'Sữa đặc, sữa tươi, kem whipping, bơ thực vật.', 2],
            ['SUGAR', 'Đường & syrup', 'Đường cát, đường đen, syrup, mật ong.', 3],
            ['TOPPING', 'Trân châu & topping', 'Trân châu, thạch, pudding, kem cheese.', 4],
            ['FRUIT', 'Trái cây & mứt', 'Đào, vải, chanh, sả, xoài ngâm.', 5],
            ['POWDER', 'Bột pha chế', 'Matcha, cacao, khoai môn, sữa béo, trà Thái.', 6],
            ['OTHER', 'Nguyên liệu khác', 'Cà phê, đá viên, ly, nắp, ống hút, túi giấy.', 7],
        ];

        $groupIds = [];
        foreach ($groups as [$code, $name, $description, $sort]) {
            $group = IngredientGroup::query()->create([
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'sort_order' => $sort,
                'is_active' => true,
            ]);
            $groupIds[$code] = $group->id;
        }

        // ---------------------------------------------------------------
        // 4. Nguyên liệu + quy đổi đơn vị
        //    [code, name, group, base unit, giá/đơn vị cơ sở, ngưỡng cảnh báo, quy đổi]
        // ---------------------------------------------------------------
        $ingredientDefs = [
            ['NL001', 'Trà đen lá', 'TEA', 'g', 200, 3000, [['kg', 1000]]],
            ['NL002', 'Trà xanh lá', 'TEA', 'g', 220, 2000, [['kg', 1000]]],
            ['NL003', 'Trà ô long', 'TEA', 'g', 260, 1500, [['kg', 1000]]],
            ['NL004', 'Trà lài', 'TEA', 'g', 180, 1000, [['kg', 1000]]],

            ['NL005', 'Sữa đặc', 'MILK', 'g', 55, 4000, [['kg', 1000], ['hộp', 380]]],
            ['NL006', 'Sữa tươi', 'MILK', 'ml', 28, 8000, [['l', 1000]]],
            ['NL007', 'Kem sữa whipping', 'MILK', 'g', 120, 2000, [['kg', 1000]]],
            ['NL008', 'Bơ thực vật', 'MILK', 'g', 65, 1000, [['kg', 1000]]],

            ['NL009', 'Đường cát trắng', 'SUGAR', 'g', 22, 5000, [['kg', 1000], ['bao', 5000]]],
            ['NL010', 'Đường đen', 'SUGAR', 'g', 45, 2000, [['kg', 1000]]],
            ['NL011', 'Syrup đường đen', 'SUGAR', 'ml', 60, 1500, [['l', 1000]]],
            ['NL012', 'Mật ong', 'SUGAR', 'ml', 150, 500, [['l', 1000]]],

            ['NL013', 'Trân châu đen', 'TOPPING', 'g', 45, 3000, [['kg', 1000], ['gói', 500]]],
            ['NL014', 'Thạch trái cây', 'TOPPING', 'g', 40, 1500, [['kg', 1000]]],
            ['NL015', 'Pudding trứng', 'TOPPING', 'g', 55, 1000, [['kg', 1000]]],
            ['NL016', 'Kem cheese', 'TOPPING', 'g', 90, 2000, [['kg', 1000]]],

            ['NL017', 'Đào ngâm', 'FRUIT', 'g', 70, 1500, [['kg', 1000], ['hộp', 850]]],
            ['NL018', 'Vải ngâm', 'FRUIT', 'g', 60, 1200, [['kg', 1000], ['hộp', 565]]],
            ['NL019', 'Chanh tươi', 'FRUIT', 'g', 25, 1000, [['kg', 1000]]],
            ['NL020', 'Sả tươi', 'FRUIT', 'g', 15, 800, [['kg', 1000]]],
            ['NL021', 'Xoài ngâm', 'FRUIT', 'g', 65, 800, [['kg', 1000]]],

            ['NL022', 'Bột matcha', 'POWDER', 'g', 320, 800, [['kg', 1000]]],
            ['NL023', 'Bột cacao', 'POWDER', 'g', 180, 1000, [['kg', 1000]]],
            ['NL024', 'Bột khoai môn', 'POWDER', 'g', 150, 1000, [['kg', 1000]]],
            ['NL025', 'Bột sữa béo', 'POWDER', 'g', 110, 1500, [['kg', 1000]]],
            ['NL026', 'Bột trà Thái xanh', 'POWDER', 'g', 140, 900, [['kg', 1000]]],

            ['NL027', 'Cà phê Robusta', 'OTHER', 'g', 260, 2000, [['kg', 1000]]],
            ['NL028', 'Cà phê Arabica', 'OTHER', 'g', 420, 1200, [['kg', 1000]]],
            ['NL029', 'Đá viên', 'OTHER', 'g', 2, 15000, [['bao', 10000]]],
            ['NL030', 'Ly nhựa 500ml', 'OTHER', 'cái', 1500, 500, [['thùng', 1000]]],
            ['NL031', 'Ly nhựa 700ml', 'OTHER', 'cái', 1800, 500, [['thùng', 1000]]],
            ['NL032', 'Nắp ly', 'OTHER', 'cái', 500, 800, [['thùng', 1000]]],
            ['NL033', 'Ống hút', 'OTHER', 'cái', 300, 1500, [['gói', 100]]],
            ['NL034', 'Túi giấy', 'OTHER', 'cái', 900, 500, [['gói', 50]]],
        ];

        $ingredients = [];

        foreach ($ingredientDefs as [$code, $name, $group, $baseSymbol, $price, $threshold, $conversions]) {
            $ingredient = Ingredient::query()->create([
                'code' => $code,
                'name' => $name,
                'ingredient_group_id' => $groupIds[$group],
                'unit_id' => $unitId($baseSymbol),
                'reference_price' => $price,
                'stock_quantity' => 0,
                'low_stock_threshold' => $threshold,
                'note' => null,
                'is_active' => true,
            ]);

            IngredientUnit::query()->create([
                'ingredient_id' => $ingredient->id,
                'unit_id' => $unitId($baseSymbol),
                'conversion_factor' => 1,
                'is_default' => false,
            ]);

            foreach ($conversions as $i => [$symbol, $factor]) {
                IngredientUnit::query()->create([
                    'ingredient_id' => $ingredient->id,
                    'unit_id' => $unitId($symbol),
                    'conversion_factor' => $factor,
                    'is_default' => $i === 0,
                ]);
            }

            $ingredients[$code] = $ingredient;
        }

        // ---------------------------------------------------------------
        // 5. Danh mục sản phẩm
        // ---------------------------------------------------------------
        $categories = [
            ['CAT001', 'Trà sữa', 'Trà sữa truyền thống và hiện đại', 1],
            ['CAT002', 'Trà trái cây', 'Trà kết hợp trái cây tươi và mứt', 2],
            ['CAT003', 'Trà nguyên chất', 'Trà đen, trà xanh, trà ô long', 3],
            ['CAT004', 'Cà phê', 'Cà phê pha phin và pha máy', 4],
            ['CAT005', 'Matcha', 'Đồ uống từ matcha', 5],
            ['CAT006', 'Đá xay', 'Các loại đá xay mát lạnh', 6],
            ['CAT007', 'Topping', 'Topping gọi thêm', 7],
            ['CAT008', 'Đồ ăn vặt', 'Bánh ngọt, bánh mì, snack', 8],
            ['CAT009', 'Đồ uống đóng chai', 'Nước suối, nước ngọt lon', 9],
        ];

        $categoryIds = [];
        foreach ($categories as [$code, $name, $description, $sort]) {
            $category = ProductCategory::query()->create([
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'sort_order' => $sort,
                'is_active' => true,
            ]);
            $categoryIds[$code] = $category->id;
        }

        // ---------------------------------------------------------------
        // 6. Sản phẩm + biến thể + công thức
        // ---------------------------------------------------------------
        $productDefs = [
            [
                'code' => 'SP001', 'name' => 'Trà sữa trân châu truyền thống', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 35000], ['L', 39000]],
                'recipes' => [
                    'NL001' => [8, 12], 'NL005' => [22, 30], 'NL009' => [6, 9], 'NL013' => [25, 35], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP002', 'name' => 'Trà sữa Thái xanh', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 36000], ['L', 40000]],
                'recipes' => [
                    'NL026' => [7, 10], 'NL005' => [20, 28], 'NL009' => [5, 8], 'NL013' => [20, 28], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP003', 'name' => 'Trà sữa khoai môn', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 35000], ['L', 39000]],
                'recipes' => [
                    'NL024' => [15, 22], 'NL005' => [20, 28], 'NL009' => [6, 9], 'NL013' => [20, 28], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP004', 'name' => 'Trà sữa ô long trân châu', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 38000], ['L', 42000]],
                'recipes' => [
                    'NL003' => [8, 12], 'NL005' => [22, 30], 'NL009' => [5, 8], 'NL013' => [25, 35], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP005', 'name' => 'Trà sữa matcha', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 40000], ['L', 45000]],
                'recipes' => [
                    'NL022' => [6, 9], 'NL005' => [20, 28], 'NL009' => [6, 9], 'NL025' => [8, 12], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP006', 'name' => 'Sữa tươi trân châu đường đen', 'category' => 'CAT001', 'type' => 'recipe',
                'variants' => [['M', 38000], ['L', 43000]],
                'recipes' => [
                    'NL006' => [120, 160], 'NL010' => [10, 14], 'NL011' => [15, 20], 'NL013' => [25, 35], 'NL029' => [130, 160],
                ],
            ],
            [
                'code' => 'SP007', 'name' => 'Trà đào cam sả', 'category' => 'CAT002', 'type' => 'recipe',
                'variants' => [['M', 35000], ['L', 42000]],
                'recipes' => [
                    'NL001' => [6, 9], 'NL017' => [45, 60], 'NL019' => [8, 12], 'NL020' => [5, 8], 'NL009' => [8, 10], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP008', 'name' => 'Trà vải', 'category' => 'CAT002', 'type' => 'recipe',
                'variants' => [['M', 32000], ['L', 38000]],
                'recipes' => [
                    'NL002' => [6, 9], 'NL018' => [45, 60], 'NL009' => [8, 10], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP009', 'name' => 'Trà chanh sả', 'category' => 'CAT002', 'type' => 'recipe',
                'variants' => [['Ly', 25000]],
                'recipes' => [
                    'NL002' => [6], 'NL019' => [12], 'NL020' => [8], 'NL009' => [10], 'NL029' => [130],
                ],
            ],
            [
                'code' => 'SP010', 'name' => 'Trà xoài', 'category' => 'CAT002', 'type' => 'recipe',
                'variants' => [['M', 34000], ['L', 40000]],
                'recipes' => [
                    'NL002' => [6, 9], 'NL021' => [50, 65], 'NL009' => [8, 10], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP011', 'name' => 'Trà đen macchiato', 'category' => 'CAT003', 'type' => 'recipe',
                'variants' => [['Ly', 30000]],
                'recipes' => ['NL001' => [8], 'NL025' => [10], 'NL009' => [6], 'NL029' => [130]],
            ],
            [
                'code' => 'SP012', 'name' => 'Trà sen vàng', 'category' => 'CAT003', 'type' => 'recipe',
                'variants' => [['Ly', 28000]],
                'recipes' => ['NL004' => [7], 'NL012' => [10], 'NL009' => [6], 'NL029' => [130]],
            ],
            [
                'code' => 'SP013', 'name' => 'Trà đá', 'category' => 'CAT003', 'type' => 'none',
                'variants' => [['Ly', 5000]],
            ],
            [
                'code' => 'SP014', 'name' => 'Cà phê sữa đá', 'category' => 'CAT004', 'type' => 'recipe',
                'variants' => [['Ly', 25000]],
                'recipes' => ['NL027' => [18], 'NL005' => [25], 'NL029' => [120]],
            ],
            [
                'code' => 'SP015', 'name' => 'Bạc xỉu', 'category' => 'CAT004', 'type' => 'recipe',
                'variants' => [['Ly', 29000]],
                'recipes' => ['NL027' => [12], 'NL006' => [100], 'NL005' => [10], 'NL029' => [130]],
            ],
            [
                'code' => 'SP016', 'name' => 'Cà phê muối', 'category' => 'CAT004', 'type' => 'recipe',
                'variants' => [['Ly', 32000]],
                'recipes' => ['NL027' => [18], 'NL006' => [80], 'NL008' => [5], 'NL029' => [130]],
            ],
            [
                'code' => 'SP017', 'name' => 'Matcha latte', 'category' => 'CAT005', 'type' => 'recipe',
                'variants' => [['M', 39000], ['L', 45000]],
                'recipes' => [
                    'NL022' => [7, 10], 'NL006' => [120, 160], 'NL009' => [8, 11], 'NL029' => [120, 150],
                ],
            ],
            [
                'code' => 'SP018', 'name' => 'Socola đá xay', 'category' => 'CAT006', 'type' => 'recipe',
                'variants' => [['M', 42000], ['L', 48000]],
                'recipes' => [
                    'NL023' => [18, 24], 'NL006' => [100, 130], 'NL009' => [10, 14], 'NL029' => [150, 180],
                ],
            ],
            [
                'code' => 'SP019', 'name' => 'Matcha đá xay', 'category' => 'CAT006', 'type' => 'recipe',
                'variants' => [['M', 45000], ['L', 50000]],
                'recipes' => [
                    'NL022' => [10, 14], 'NL006' => [100, 130], 'NL009' => [10, 14], 'NL029' => [150, 180],
                ],
            ],
            [
                'code' => 'SP020', 'name' => 'Trân châu thêm', 'category' => 'CAT007', 'type' => 'none',
                'variants' => [['Phần', 8000]],
            ],
            [
                'code' => 'SP021', 'name' => 'Kem cheese thêm', 'category' => 'CAT007', 'type' => 'none',
                'variants' => [['Phần', 10000]],
            ],
            [
                'code' => 'SP022', 'name' => 'Bánh mì que', 'category' => 'CAT008', 'type' => 'direct',
                'variants' => [['Cái', 15000]],
                'stock_threshold' => 10,
            ],
            [
                'code' => 'SP023', 'name' => 'Bánh flan', 'category' => 'CAT008', 'type' => 'direct',
                'variants' => [['Cái', 18000]],
                'stock_threshold' => 12,
            ],
            [
                'code' => 'SP024', 'name' => 'Nước suối', 'category' => 'CAT009', 'type' => 'direct',
                'variants' => [['Chai', 10000]],
                'stock_threshold' => 24,
            ],
            [
                'code' => 'SP025', 'name' => 'Nước ngọt lon', 'category' => 'CAT009', 'type' => 'direct',
                'variants' => [['Lon', 15000]],
                'stock_threshold' => 24,
            ],
        ];

        $products = [];
        $productVariantIds = [];

        foreach ($productDefs as $sort => $def) {
            $product = Product::query()->create([
                'code' => $def['code'],
                'name' => $def['name'],
                'product_category_id' => $categoryIds[$def['category']],
                'type' => $def['type'],
                'image' => null,
                'description' => null,
                'sort_order' => $sort + 1,
                'is_active' => true,
                'stock_quantity' => 0,
                'low_stock_threshold' => $def['stock_threshold'] ?? 0,
            ]);

            $products[$def['code']] = $product;

            foreach ($def['variants'] as $vIndex => [$vName, $price]) {
                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'name' => $vName,
                    'price' => $price,
                    'image' => null,
                    'sort_order' => $vIndex + 1,
                    'is_active' => true,
                ]);

                $productVariantIds[$def['code']][$vIndex] = $variant->id;

                if (empty($def['recipes'])) {
                    continue;
                }

                foreach ($def['recipes'] as $ingredientCode => $quantities) {
                    $ingredient = $ingredients[$ingredientCode];
                    $quantity = (float) ($quantities[$vIndex] ?? $quantities[0]);

                    ProductVariantRecipe::query()->create([
                        'product_variant_id' => $variant->id,
                        'ingredient_id' => $ingredient->id,
                        'unit_id' => $ingredient->unit_id,
                        'quantity' => $quantity,
                        'base_quantity' => $quantity,
                    ]);
                }
            }
        }

        // ---------------------------------------------------------------
        // 7. Gắn nhóm modifier (giữ nguyên modifier hiện có)
        // ---------------------------------------------------------------
        $modifierGroups = DB::table('modifier_groups')->orderBy('sort_order')->pluck('id')->all();

        if ($modifierGroups !== []) {
            $drinkCodes = array_slice(array_keys($products), 0, 19); // SP001..SP019
            $rows = [];

            foreach ($drinkCodes as $code) {
                foreach ($modifierGroups as $gIndex => $groupId) {
                    $rows[] = [
                        'product_id' => $products[$code]->id,
                        'modifier_group_id' => $groupId,
                        'sort_order' => $gIndex + 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            DB::table('product_modifier_group')->insert($rows);
        }

        // ---------------------------------------------------------------
        // 8. Kho + nhà cung cấp
        // ---------------------------------------------------------------
        $mainWarehouse = Warehouse::query()->create([
            'code' => 'KHO001',
            'name' => 'Kho trung tâm',
            'address' => 'Số 1 Nguyễn Trãi, Quận 1, TP.HCM',
            'note' => 'Kho chính chứa nguyên liệu khô và đông lạnh',
            'is_active' => true,
        ]);

        $barWarehouse = Warehouse::query()->create([
            'code' => 'KHO002',
            'name' => 'Kho quầy bar',
            'address' => 'Quầy pha chế tầng trệt',
            'note' => 'Kho nhỏ dùng hằng ngày tại quầy',
            'is_active' => true,
        ]);

        $supplierDefs = [
            ['NCC001', 'Công ty TNHH Trà Việt', 'Nguyễn Văn An', '0901234567', 'sales@traviet.vn', 'Quận 1, TP.HCM'],
            ['NCC002', 'Công ty Sữa Mộc Châu', 'Trần Thị Bình', '0912345678', 'order@mocchau.vn', 'Mộc Châu, Sơn La'],
            ['NCC003', 'Đại lý Đường Biên Hòa', 'Lê Văn Cường', '0987654321', 'daily@duongbienhoa.vn', 'Biên Hòa, Đồng Nai'],
            ['NCC004', 'Công ty Bao Bì Sài Gòn', 'Phạm Thị Dung', '0977123456', 'kinhdoanh@baobisaigon.vn', 'Bình Tân, TP.HCM'],
            ['NCC005', 'Thực phẩm Hương Việt', 'Võ Minh Em', '0966332211', 'cskh@huongviet.vn', 'Thủ Đức, TP.HCM'],
        ];

        $suppliers = [];
        foreach ($supplierDefs as [$code, $name, $person, $phone, $email, $address]) {
            $suppliers[$code] = Supplier::query()->create([
                'code' => $code,
                'name' => $name,
                'contact_person' => $person,
                'phone' => $phone,
                'email' => $email,
                'address' => $address,
                'note' => null,
                'is_active' => true,
            ]);
        }

        // ---------------------------------------------------------------
        // 9. Phiếu nhập kho (sinh tồn kho + nhật ký biến động)
        // ---------------------------------------------------------------
        $receipt = fn (string $date, int $warehouseId, string $supplierCode, string $note, array $lines) => StockService::receive([
            'warehouse_id' => $warehouseId,
            'supplier_id' => $suppliers[$supplierCode]->id,
            'receipt_date' => $date,
            'note' => $note,
            'created_by' => $userId,
            'lines' => $lines,
        ]);

        $ingredientLine = fn (string $code, float $quantity, string $unit, float $unitCost) => [
            'item_type' => 'ingredient',
            'ingredient_id' => $ingredients[$code]->id,
            'unit_id' => $unitId($unit),
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
        ];

        $productLine = fn (string $code, float $quantity, float $unitCost) => [
            'item_type' => 'product',
            'product_id' => $products[$code]->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
        ];

        // Nhập trà, bột, cà phê (kho trung tâm)
        $receipt($today->copy()->subDays(5)->toDateString(), $mainWarehouse->id, 'NCC001', 'Nhập trà, bột và cà phê đầu tuần', [
            $ingredientLine('NL001', 12, 'kg', 200000),
            $ingredientLine('NL002', 6, 'kg', 220000),
            $ingredientLine('NL003', 4.5, 'kg', 260000),
            $ingredientLine('NL004', 3, 'kg', 180000),
            $ingredientLine('NL022', 2.6, 'kg', 320000),
            $ingredientLine('NL023', 3.8, 'kg', 180000),
            $ingredientLine('NL024', 4.2, 'kg', 150000),
            $ingredientLine('NL025', 6.5, 'kg', 110000),
            $ingredientLine('NL026', 3.2, 'kg', 140000),
            $ingredientLine('NL027', 7, 'kg', 260000),
            $ingredientLine('NL028', 4, 'kg', 420000),
        ]);

        // Nhập sữa, đường, topping, trái cây, đá (kho trung tâm)
        $receipt($today->copy()->subDays(3)->toDateString(), $mainWarehouse->id, 'NCC002', 'Nhập sữa, đường, topping và trái cây', [
            $ingredientLine('NL005', 15, 'kg', 55000),
            $ingredientLine('NL006', 30, 'l', 28000),
            $ingredientLine('NL007', 8, 'kg', 120000),
            $ingredientLine('NL008', 4, 'kg', 65000),
            $ingredientLine('NL009', 25, 'kg', 22000),
            $ingredientLine('NL010', 9, 'kg', 45000),
            $ingredientLine('NL011', 7, 'l', 60000),
            $ingredientLine('NL012', 2.5, 'l', 150000),
            $ingredientLine('NL013', 12, 'kg', 45000),
            $ingredientLine('NL014', 6, 'kg', 40000),
            $ingredientLine('NL015', 3.5, 'kg', 55000),
            $ingredientLine('NL016', 1.5, 'kg', 90000),
            $ingredientLine('NL017', 7, 'kg', 70000),
            $ingredientLine('NL018', 5, 'kg', 60000),
            $ingredientLine('NL019', 2.2, 'kg', 25000),
            $ingredientLine('NL020', 1.8, 'kg', 15000),
            $ingredientLine('NL021', 3, 'kg', 65000),
            $ingredientLine('NL029', 6, 'bao', 20000),
        ]);

        // Nhập bao bì + hàng bán trực tiếp (kho quầy bar)
        $receipt($today->toDateString(), $barWarehouse->id, 'NCC004', 'Nhập ly, nắp, ống hút và hàng bán trực tiếp', [
            $ingredientLine('NL030', 3, 'thùng', 1500000),
            $ingredientLine('NL031', 2.2, 'thùng', 1800000),
            $ingredientLine('NL032', 4.5, 'thùng', 500000),
            $ingredientLine('NL033', 80, 'gói', 30000),
            $ingredientLine('NL034', 50, 'gói', 45000),
            $productLine('SP022', 30, 9000),
            $productLine('SP023', 12, 12000),
            $productLine('SP024', 18, 6000),
            $productLine('SP025', 48, 9000),
        ]);

        // ---------------------------------------------------------------
        // 10. Phiếu xuất kho (hao hụt / hư hỏng)
        // ---------------------------------------------------------------
        StockService::issue([
            'warehouse_id' => $mainWarehouse->id,
            'reason' => 'Hàng hư hỏng, hết hạn',
            'issue_date' => $today->copy()->subDays(2)->toDateString(),
            'note' => 'Đào ngâm hết hạn, sữa tươi hỏng và đá tan trong kho',
            'created_by' => $userId,
            'lines' => [
                $ingredientLine('NL017', 500, 'g', 70000),
                $ingredientLine('NL006', 2000, 'ml', 28),
                $ingredientLine('NL029', 3000, 'g', 2),
            ],
        ]);

        StockService::issue([
            'warehouse_id' => $mainWarehouse->id,
            'reason' => 'Hao hụt pha chế',
            'issue_date' => $today->toDateString(),
            'note' => 'Sả tươi bị dập, không dùng được',
            'created_by' => $userId,
            'lines' => [
                $ingredientLine('NL020', 1200, 'g', 15),
            ],
        ]);

        // ---------------------------------------------------------------
        // 11. Khôi phục combo promotion trỏ về sản phẩm mới
        // ---------------------------------------------------------------
        $combo = DB::table('promotions')->where('type', 'combo')->orderBy('id')->first();

        if ($combo) {
            DB::table('promotion_items')->insert([
                ['promotion_id' => $combo->id, 'product_id' => $products['SP001']->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['promotion_id' => $combo->id, 'product_id' => $products['SP020']->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        $this->command->info(sprintf(
            'Demo catalog: %d nguyên liệu, %d sản phẩm, %d phiếu nhập, %d phiếu xuất.',
            count($ingredients),
            count($products),
            StockReceipt::query()->count(),
            StockIssue::query()->count(),
        ));
    }
}
