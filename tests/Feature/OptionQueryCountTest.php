<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsOptions;
use Tests\TestCase;

/** Thực đơn trộn đủ loại món: có nhóm riêng, chọn nhiều bắt buộc, đang bị chặn, không có nhóm nào. */
class OptionQueryCountTest extends TestCase
{
    use BuildsOptions, RefreshDatabase;

    /** Thêm 5 món, mỗi loại một món. */
    private function addProducts(int $batch): void
    {
        $category = Category::firstOrCreate(['slug' => 'mon'], ['name' => 'Món']);
        [$drink, $snack, $meal, $blocked] = array_map(fn (string $name) => $category->products()->create([
            'name' => "$name $batch", 'slug' => "$name-$batch", 'price' => 20000,
        ]), ['tra', 'banh', 'com', 'het', 'nuoc']);

        $this->asDrink($drink, ['Kem' => 5000]);
        $this->asSnack($snack);
        $sides = OptionGroup::create(['product_id' => $meal->id, 'name' => 'Món kèm', 'is_multiple' => true, 'is_required' => true, 'max_select' => 2]);
        $sides->options()->createMany([['name' => 'Trứng', 'price' => 5000], ['name' => 'Chả', 'price' => 8000]]);
        $this->attachGroup($meal, $sides);
        $this->attachGroup($blocked, OptionGroup::create(['product_id' => $blocked->id, 'name' => 'Cốt', 'is_required' => true]));
    }

    private function queries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_pages_listing_products_do_not_query_per_product_or_group(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $count = fn () => collect(['/', '/menu', '/admin/products', '/admin/option-groups'])->mapWithKeys(fn (string $url) => [$url => $this->queries($url)])->all();
        $this->addProducts(1);
        $count(); // lần đầu có thêm truy vấn nạp cài đặt quán
        $five = $count();
        foreach (range(2, 10) as $batch) {
            $this->addProducts($batch);
        }
        $this->assertSame(50, Product::count());
        $this->assertSame($five, $count());
    }

    public function test_cart_does_not_query_per_line(): void
    {
        foreach (range(1, 4) as $batch) {
            $this->addProducts($batch);
        }
        $cart = app(CartService::class);
        $add = fn (string $slug, array $labels = []) => $cart->add($product = Product::where('slug', $slug)->sole(), 1, $this->pick($product, $labels));
        $add('com-1', ['Trứng', 'Chả']);
        $this->queries('/gio-hang');
        $one = [$this->queries('/gio-hang'), $this->queries('/thanh-toan')];
        foreach (range(2, 4) as $batch) {
            $add("tra-$batch", ['Size L', 'Kem']);
            $add("com-$batch", ['Chả']);
            $add("nuoc-$batch");
        }
        $this->assertCount(10, $cart->items());
        $this->assertSame($one, [$this->queries('/gio-hang'), $this->queries('/thanh-toan')]);
    }
}
