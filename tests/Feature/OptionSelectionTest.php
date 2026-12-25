<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\OptionSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;
use Tests\Concerns\BuildsOptions;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OptionSelectionTest extends TestCase
{
    use BuildsOptions, RefreshDatabase;

    private const CHANGED = 'Lựa chọn của món Trà đào vừa thay đổi. Bạn chọn lại giúp quán nhé.';

    private function product(string $name = 'Trà đào', int $price = 30000): Product
    {
        $category = Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà']);

        return Product::create(['category_id' => $category->id, 'name' => $name, 'slug' => 'mon-'.uniqid(), 'price' => $price]);
    }

    /** @param  array<string, array<string, mixed>>  $options */
    private function group(Product $product, string $name, array $options, array $attributes = []): OptionGroup
    {
        $group = OptionGroup::create($attributes + ['name' => $name, 'product_id' => $product->id, 'is_required' => true]);
        foreach ($options as $option => $values) {
            $group->options()->create(['name' => $option] + $values);
        }
        $product->optionGroups()->attach($group->id, ['sort_order' => $group->sort_order]);

        return $group;
    }

    private function fresh(Product $product): Product
    {
        return Product::with('optionGroups.options')->findOrFail($product->id);
    }

    private function resolve(Product $product, array $ids): array
    {
        return app(OptionSelection::class)->resolve($this->fresh($product), $ids);
    }

    private function assertRefused(string $message, Product $product, array $ids): void
    {
        try {
            $this->resolve($product, $ids);
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());

            return;
        }
        $this->fail("Phải từ chối với câu: $message");
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_26_000001_create_option_groups.php');
    }

    private function orderItem(array $values): void
    {
        $order = DB::table('orders')->insertGetId([
            'order_code' => uniqid('DH'), 'user_id' => User::factory()->create()->id, 'customer_name' => 'An',
            'phone' => '0900000000', 'address' => 'Hà Nội', 'subtotal' => 30000, 'total' => 30000, 'status' => 'pending',
        ]);
        DB::table('order_items')->insert($values + [
            'order_id' => $order, 'product_name' => 'Trà đào', 'unit_price' => 30000, 'quantity' => 1, 'line_total' => 30000,
        ]);
    }

    public function test_resolve_returns_snapshots_in_menu_order(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000, 'Pudding' => 7000]);
        $ids = $this->pick($product, ['Pudding', 'Kem', 'Không đá', '50% Đường', 'Size M']);
        [$size, $sugar, $ice, $topping] = $this->fresh($product)->optionGroups->all();

        $this->assertSame([
            ['group_id' => $size->id, 'group' => 'Size', 'multiple' => false, 'id' => $ids[0], 'name' => 'Vừa (M)', 'label' => 'Size M', 'price' => 5000],
            ['group_id' => $sugar->id, 'group' => 'Đường', 'multiple' => false, 'id' => $ids[1], 'name' => '50%', 'label' => '50% Đường', 'price' => 0],
            ['group_id' => $ice->id, 'group' => 'Đá', 'multiple' => false, 'id' => $ids[2], 'name' => 'Không đá', 'label' => null, 'price' => 0],
            ['group_id' => $topping->id, 'group' => 'Topping', 'multiple' => true, 'id' => $ids[3], 'name' => 'Kem', 'label' => null, 'price' => 5000],
            ['group_id' => $topping->id, 'group' => 'Topping', 'multiple' => true, 'id' => $ids[4], 'name' => 'Pudding', 'label' => null, 'price' => 7000],
        ], $this->resolve($product, array_reverse($ids)));
    }

    public function test_the_order_on_the_product_wins_over_the_order_of_the_group(): void
    {
        $product = $this->asDrink($this->product());
        $product->optionGroups()->updateExistingPivot(OptionGroup::firstWhere('name', 'Đá')->id, ['sort_order' => 5]);

        $this->assertSame(['Đá', 'Size', 'Đường', 'Topping'], $this->fresh($product)->optionGroups->pluck('name')->all());
    }

    public function test_resolve_names_the_group_that_breaks_a_rule(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000, 'Pudding' => 7000, 'Thạch' => 5000, 'Trân châu' => 5000]);
        $defaults = $this->pick($product, []);
        $toppings = $this->pick($product, ['Kem', 'Pudding', 'Thạch', 'Trân châu']);
        OptionGroup::where('name', 'Topping')->update(['max_select' => 3]);

        $this->assertRefused('Size: bạn chưa chọn.', $product, array_slice($defaults, 1));
        $this->assertRefused('Size: chỉ được chọn một.', $product, [...$defaults, ...$this->pick($product, ['Size M'])]);
        $this->assertRefused('Topping: chọn tối đa 3.', $product, $toppings);
        $this->assertCount(6, $this->resolve($product, array_slice($toppings, 0, 6)));
    }

    public function test_the_same_id_twice_counts_once(): void
    {
        $product = $this->asDrink($this->product());
        $ids = $this->pick($product, []);

        $this->assertCount(3, $this->resolve($product, [...$ids, ...$ids]));
    }

    public function test_resolve_refuses_options_that_can_no_longer_be_bought(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000, 'Pudding' => 7000]);
        $other = $this->asDrink($this->product('Trà vải'));
        $snack = $this->asSnack($this->product('Khoai chiên'));
        $defaults = $this->pick($product, []);

        $soldOut = $this->pick($product, ['Kem']);
        Option::where('name', 'Kem')->update(['is_available' => false]);
        $this->assertRefused(self::CHANGED, $product, $soldOut);

        $deleted = $this->pick($product, ['Pudding']);
        Option::where('name', 'Pudding')->delete();
        $this->assertRefused(self::CHANGED, $product, $deleted);

        $this->assertRefused(self::CHANGED, $product, [...$defaults, ...$this->pick($snack, [])]);
        $this->assertRefused(self::CHANGED, $product, [$this->pick($other, [])[0], ...array_slice($defaults, 1)]);
        $this->assertCount(3, $this->resolve($product, $defaults));
    }

    public function test_product_without_groups_needs_no_choice(): void
    {
        $water = $this->fresh($this->product('Nước suối', 10000));

        $this->assertSame([], $this->resolve($water, []));
        $this->assertSame([], $water->defaultSelection());
        $this->assertTrue($water->canQuickAdd());
        $this->assertNull($water->blockedGroup());
        $this->assertSame(10000, $water->displayPrice());
        $this->assertFalse($water->hasFromPrice());
        $this->assertNotNull($water->quickAddDigest());
    }

    public function test_defaults_are_used_for_quick_add_and_the_shown_price(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000]);
        Option::where('label', 'Size S')->update(['price' => 2000]);
        $product = $this->fresh($product);

        $this->assertSame(['Nhỏ (S)', '100%', '100%'], array_column($product->defaultSelection(), 'name'));
        $this->assertSame($this->resolve($product, $this->pick($product, [])), $product->defaultSelection());
        $this->assertTrue($product->canQuickAdd());
        $this->assertSame(32000, $product->displayPrice());
        $this->assertFalse($product->hasFromPrice());
    }

    public function test_sold_out_default_is_never_replaced(): void
    {
        $product = $this->asDrink($this->product());
        Option::where('label', 'Size S')->update(['is_available' => false]);
        $product = $this->fresh($product);

        $this->assertFalse($product->canQuickAdd());
        $this->assertNull($product->quickAddDigest());
        $this->assertSame(['Đường', 'Đá'], array_column($product->defaultSelection(), 'group'));
        $this->assertSame(35000, $product->displayPrice());
        $this->assertTrue($product->hasFromPrice());
        $this->assertNull($product->blockedGroup());
    }

    public function test_required_multiple_group_must_be_chosen_by_the_customer(): void
    {
        $product = $this->product();
        $group = $this->group($product, 'Nhân', ['Dâu' => ['price' => 8000], 'Xoài' => ['price' => 6000], 'Kiwi' => ['price' => 1000, 'is_available' => false]], ['is_multiple' => true]);
        // Dấu mặc định còn sót từ lúc nhóm là chọn một không được tính.
        $group->options()->where('name', 'Dâu')->update(['is_default' => true]);
        $product = $this->fresh($product);

        $this->assertFalse($product->canQuickAdd());
        $this->assertNull($product->quickAddDigest());
        $this->assertSame([], $product->defaultSelection());
        $this->assertSame(36000, $product->displayPrice());
        $this->assertTrue($product->hasFromPrice());
        $this->assertRefused('Nhân: bạn chưa chọn.', $product, []);
    }

    public function test_optional_groups_change_neither_the_price_nor_quick_add(): void
    {
        $product = $this->product();
        $this->group($product, 'Quà kèm', ['Nến' => ['price' => 9000, 'is_default' => true]], ['is_required' => false]);
        $product = $this->fresh($product);

        $this->assertTrue($product->canQuickAdd());
        $this->assertSame([], $product->defaultSelection());
        $this->assertSame(30000, $product->displayPrice());
        $this->assertFalse($product->hasFromPrice());
        $this->assertSame([], $this->resolve($product, []));
    }

    public function test_blocked_group_is_the_first_required_group_with_nothing_left(): void
    {
        $product = $this->product();
        $this->group($product, 'Quà kèm', [], ['is_required' => false, 'sort_order' => 1]);
        $this->group($product, 'Hộp', ['Giấy' => ['is_available' => false]], ['sort_order' => 30]);
        $this->group($product, 'Cốt', [], ['sort_order' => 20]);
        $product = $this->fresh($product);

        $this->assertSame('Cốt', $product->blockedGroup()?->name);
        $this->assertFalse($product->canQuickAdd());
        $this->assertSame(30000, $product->displayPrice());
    }

    public function test_quick_add_digest_changes_with_what_the_customer_would_get(): void
    {
        $product = $this->product('Bánh kem');
        $group = $this->group($product, 'Cốt', ['Vani' => ['is_default' => true, 'sort_order' => 1], 'Dâu' => ['sort_order' => 2]]);
        $vanilla = $group->options()->firstWhere('name', 'Vani');
        $digest = fn () => $this->fresh($product)->quickAddDigest();
        $seen = [$digest()];

        $vanilla->update(['name' => 'Chocolate']);
        $seen[] = $digest();
        $group->update(['name' => 'Cốt bánh']);
        $seen[] = $digest();
        // Khách không thấy chữ in.
        $vanilla->update(['label' => 'Cốt socola']);
        $this->assertSame(end($seen), $digest());
        $product->update(['name' => 'Bánh sinh nhật']);
        $seen[] = $digest();
        $product->update(['price' => 31000]);
        $seen[] = $digest();
        $vanilla->update(['price' => 1000]);
        $seen[] = $digest();
        $vanilla->update(['is_default' => false, 'price' => 0]);
        $group->options()->where('name', 'Dâu')->update(['is_default' => true]);
        $seen[] = $digest();

        $this->assertNotContains(null, $seen);
        $this->assertSame($seen, array_values(array_unique($seen)));
    }

    public function test_quick_add_digest_ignores_reordering(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000]);
        $before = $this->fresh($product)->quickAddDigest();

        $product->optionGroups()->updateExistingPivot(OptionGroup::firstWhere('name', 'Đá')->id, ['sort_order' => 1]);
        Option::where('label', 'Size S')->update(['sort_order' => 99]);

        $this->assertSame('Đá', $this->fresh($product)->optionGroups->first()->name);
        $this->assertSame($before, $this->fresh($product)->quickAddDigest());
    }

    public function test_fill_defaults_only_fills_empty_required_single_groups(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000]);
        $this->group($product, 'Nhân', ['Dâu' => ['is_default' => true]], ['is_multiple' => true, 'sort_order' => 50]);
        $selection = app(OptionSelection::class);
        [$medium, $sugar, $ice] = $this->pick($product, ['Size M']);

        $filled = $selection->fillDefaults($this->fresh($product), [$medium]);
        $this->assertTrue($filled['filled']);
        $this->assertSame([$medium, $sugar, $ice], $filled['ids']);
        $this->assertSame(['ids' => [$medium, $sugar, $ice], 'filled' => false], $selection->fillDefaults($this->fresh($product), [$medium, $sugar, $ice]));

        // Size khách từng chọn đã hết thì không đổi sang size khác; mặc định đã hết thì để trống.
        Option::whereIn('id', [$medium, $sugar])->update(['is_available' => false]);
        $this->assertSame(['ids' => [$medium, $ice], 'filled' => true], $selection->fillDefaults($this->fresh($product), [$medium]));
    }

    public function test_loaded_products_run_no_more_queries(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $i % 2 ? $this->asSnack($this->product("Món $i")) : $this->asDrink($this->product("Món $i"), ['Kem' => 5000]);
        }
        $products = Product::with('optionGroups.options')->get();
        $selection = app(OptionSelection::class);

        DB::enableQueryLog();
        foreach ($products as $product) {
            $ids = array_column($product->defaultSelection(), 'id');
            $product->canQuickAdd();
            $product->blockedGroup();
            $product->displayPrice();
            $product->hasFromPrice();
            $product->quickAddDigest();
            $selection->resolve($product, $ids);
            $selection->fillDefaults($product, []);
        }

        $this->assertCount(50, $products);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_deleting_a_product_removes_only_its_own_groups(): void
    {
        $product = $this->asDrink($this->product(), ['Kem' => 5000]);
        $other = $this->asDrink($this->product('Trà vải'));
        $before = Option::count();

        $product->delete();

        $this->assertSame(['Đường', 'Đá', 'Topping'], OptionGroup::shared()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame([$other->id], OptionGroup::whereNotNull('product_id')->pluck('product_id')->all());
        $this->assertSame($before - 3, Option::count());
        $this->assertSame([$other->id], OptionGroup::firstWhere('name', 'Topping')->products->modelKeys());
        $this->assertSame(40, OptionGroup::firstWhere('name', 'Topping')->products->first()->pivot->sort_order);

        OptionGroup::firstWhere('name', 'Đá')->delete();
        $this->assertSame(['Size', 'Đường', 'Topping'], $this->fresh($other)->optionGroups->pluck('name')->all());
    }

    public function test_print_label_falls_back_to_the_name(): void
    {
        $this->assertSame('Size M', (new Option(['name' => 'Vừa', 'label' => 'Size M']))->printLabel());
        $this->assertSame('Kem', (new Option(['name' => 'Kem', 'label' => null]))->printLabel());
        $this->assertSame('Kem', (new Option(['name' => 'Kem', 'label' => '']))->printLabel());
    }

    public function test_presets_match_the_old_menu(): void
    {
        $lines = collect(config('option_presets'))->map(fn ($preset) => collect($preset['options'])
            ->map(fn ($o) => $o['name'].'/'.($o['label'] ?? '-').'/'.$o['price'].($o['is_default'] ? '*' : ''))->join(', '));

        $this->assertSame([
            'size' => 'Nhỏ (S)/Size S/0*, Vừa (M)/Size M/5000, Lớn (L)/Size L/10000',
            'duong' => '100%/100% Đường/0*, 70%/70% Đường/0, 50%/50% Đường/0, 30%/30% Đường/0, Không đường/-/0',
            'da' => '100%/100% Đá/0*, 70%/70% Đá/0, 50%/50% Đá/0, Không đá/-/0',
            'do-cay' => 'Không cay/-/0*, Cay ít/-/0, Cay vừa/-/0, Cay nhiều/-/0',
        ], $lines->all());
        $this->assertSame(['size' => 10, 'duong' => 20, 'da' => 30, 'do-cay' => 10], array_map(fn ($p) => $p['sort_order'], config('option_presets')));
        foreach (config('option_presets') as $preset) {
            $this->assertSame([false, true, null], [$preset['is_multiple'], $preset['is_required'], $preset['max_select']]);
        }
    }

    public function test_builders_share_groups_and_fail_loudly_on_unknown_labels(): void
    {
        $drink = $this->asDrink($this->asDrink($this->product(), ['Kem' => 5000]), ['Kem' => 6000, 'Pudding' => 7000]);
        $this->asDrink($this->product('Trà vải'));
        $snack = $this->asSnack($this->product('Khoai chiên'));

        $this->assertSame(4, OptionGroup::shared()->count());
        $this->assertSame(2, OptionGroup::where('name', 'Size')->count());
        $this->assertSame(['Kem' => 6000, 'Pudding' => 7000], OptionGroup::firstWhere('name', 'Topping')->options->pluck('price', 'name')->all());

        [$size, $sugar, $ice, $kem] = $ids = $this->pick($drink, ['Kem', 'Size L']);
        $groups = $drink->optionGroups()->pluck('option_groups.id')->all();
        $this->assertSame(['options' => [$groups[0] => $size, $groups[1] => $sugar, $groups[2] => $ice, $groups[3] => [$kem]]], $this->optionInput($drink, $ids));

        foreach ([fn () => $this->pick($snack, ['Size M']), fn () => $this->optionInput($snack, $ids)] as $wrong) {
            try {
                $wrong();
            } catch (AssertionFailedError $e) {
                $this->assertStringContainsString('Khoai chiên', $e->getMessage());

                continue;
            }
            $this->fail('Lựa chọn không có trong món phải làm test thất bại.');
        }
    }

    public function test_new_products_use_the_plain_image_style(): void
    {
        $product = $this->product();

        $this->assertSame('default', $product->image_style);
        $this->assertSame('default', $product->fresh()->image_style);
        $product->update(['image_style' => 'cup']);
        $this->assertSame('cup', $product->fresh()->image_style);
    }

    #[TestWith(['[{"name":"Vừa (M)"}]'], 'có lựa chọn')]
    #[TestWith(['[]'], 'nước đóng chai')]
    public function test_rollback_is_refused_once_new_orders_exist(string $options): void
    {
        $this->asDrink($this->product());
        $this->orderItem(['options' => $options, 'toppings' => '[]']);

        try {
            $this->migration()->down();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('mất chi tiết', $e->getMessage());
            $this->assertStringContainsString('Quay lui', $e->getMessage());
            $this->assertStringContainsString('DEPLOYMENT.md', $e->getMessage());
            $this->assertSame(4, OptionGroup::count());
            $this->assertTrue(Schema::hasColumn('order_items', 'options'));

            return;
        }
        $this->fail('Phải từ chối quay lui.');
    }

    public function test_rollback_works_while_only_old_orders_exist(): void
    {
        $this->asDrink($this->product());
        // Migration chuyển dữ liệu quay lui trước và đã trả `options` về null.
        $this->orderItem([]);
        foreach ([['size' => 'M'], ['sugar' => 0], ['ice' => 0], ['spice' => 'none'], ['toppings' => json_encode([['id' => 1, 'name' => 'Kem', 'price' => 5000]])]] as $old) {
            $this->orderItem($old);
        }

        $this->migration()->down();

        foreach (['option_groups', 'options', 'option_group_product'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('order_items', 'options'));
        $this->assertFalse(Schema::hasColumn('products', 'image_style'));
        $this->assertSame(6, DB::table('order_items')->count());

        $this->migration()->up();
        $this->assertSame(0, OptionGroup::count());
    }

    public function test_shared_groups_of_a_product_can_be_listed(): void
    {
        $product = $this->asDrink(\App\Models\Category::create(['name' => 'Nước', 'slug' => 'nuoc'])->products()
            ->create(['name' => 'Trà', 'slug' => 'tra-chung', 'price' => 10000]));

        $this->assertSame(['Đường', 'Đá', 'Topping'], $product->optionGroups()->shared()->pluck('name')->all());
    }
}
