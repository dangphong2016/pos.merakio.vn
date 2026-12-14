<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Product\Models\ProductVariantRecipe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Trang xem công thức pha chế (chỉ đọc) /recipes.
 *
 * Chạy trên MySQL hiện hữu trong transaction rồi rollback.
 */
class RecipeViewTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('RecipeViewTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function actingAsRole(string $role): void
    {
        $this->actingAs(new User(['role' => $role, 'is_active' => true]));
    }

    /**
     * @return array{product: Product, variant: ProductVariant, ingredient: Ingredient}
     */
    private function makeRecipe(string $name = 'Món test công thức'): array
    {
        $suffix = strtoupper(substr(uniqid(), -8));

        $unit = Unit::query()->where('symbol', 'g')->first();
        if (! $unit) {
            $unit = Unit::create(['name' => 'Gram test', 'symbol' => 'g', 'type' => Unit::TYPE_WEIGHT]);
        }

        $group = IngredientGroup::create([
            'code' => 'NLT'.$suffix,
            'name' => 'Nhóm test '.$suffix,
        ]);

        $ingredient = Ingredient::create([
            'code' => 'NLT'.$suffix,
            'name' => 'Nguyên liệu test '.$suffix,
            'ingredient_group_id' => $group->id,
            'unit_id' => $unit->id,
            'reference_price' => 100,
            'stock_quantity' => 1000,
            'is_active' => true,
        ]);

        $category = ProductCategory::create([
            'code' => 'DMT'.$suffix,
            'name' => 'Danh mục test '.$suffix,
        ]);

        $product = Product::create([
            'code' => 'SPT'.$suffix,
            'name' => $name,
            'product_category_id' => $category->id,
            'type' => Product::TYPE_RECIPE,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Size test',
            'price' => 35000,
            'recipe_note' => 'Khuấy đều tay, thêm đá sau cùng.',
            'is_active' => true,
        ]);

        ProductVariantRecipe::create([
            'product_variant_id' => $variant->id,
            'ingredient_id' => $ingredient->id,
            'unit_id' => $unit->id,
            'quantity' => 15,
            'base_quantity' => 15,
        ]);

        return compact('product', 'variant', 'ingredient');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('recipe.index'))->assertRedirect(route('auth.login'));
    }

    public function test_staff_sees_product_variant_ingredient_and_note(): void
    {
        $data = $this->makeRecipe();
        $this->actingAsRole('staff');

        $response = $this->get(route('recipe.index'));

        $response->assertOk();
        $response->assertSee('Công thức pha chế');
        $response->assertSee('Chỉ xem');
        $response->assertSee($data['product']->name);
        $response->assertSee($data['variant']->name);
        $response->assertSee($data['ingredient']->name);
        $response->assertSee('15 g');
        $response->assertSee('Ghi chú công thức');
        $response->assertSee('Khuấy đều tay, thêm đá sau cùng.');
    }

    public function test_keyword_filter_narrows_products(): void
    {
        $alpha = $this->makeRecipe('Trà alpha đặc biệt');
        $beta = $this->makeRecipe('Cà phê beta thường');
        $this->actingAsRole('staff');

        $response = $this->get(route('recipe.index', ['q' => 'alpha']));

        $response->assertOk();
        $response->assertSee('Trà alpha đặc biệt');
        $response->assertDontSee('Cà phê beta thường');
    }

    public function test_page_has_no_write_actions(): void
    {
        $this->makeRecipe();
        $this->actingAsRole('staff');

        $response = $this->get(route('recipe.index'));
        $response->assertOk();
        $response->assertDontSee('admin.products.create');
        $response->assertDontSee('admin.products.edit');
        $response->assertDontSee('Thêm sản phẩm');

        $recipeRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'recipe.'));

        $this->assertSame(['recipe.index'], $recipeRoutes->map(fn ($route) => $route->getName())->values()->all());

        foreach ($recipeRoutes as $route) {
            $this->assertEmpty(array_diff($route->methods(), ['GET', 'HEAD']), 'Trang công thức chỉ được có route đọc.');
        }
    }

    public function test_kitchen_device_stays_on_kitchen_screen(): void
    {
        $this->actingAsRole('kitchen');

        $this->get(route('recipe.index'))->assertRedirect(route('order.kitchen.index'));
    }
}
