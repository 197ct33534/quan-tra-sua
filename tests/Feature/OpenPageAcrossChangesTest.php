<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\OptionGroupWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

/** Các tình huống giữa nhiều phần: trang mở từ trước, giỏ cũ, thực đơn đổi giữa chừng. */
class OpenPageAcrossChangesTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private function drink(): Product
    {
        return $this->asDrink(Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà'])->products()
            ->create(['name' => 'Trà đào', 'slug' => 'tra-dao', 'price' => 25000, 'image_style' => 'cup']), ['Kem' => 5000]);
    }

    private function menuDigest(string $html): string
    {
        $this->assertSame(1, preg_match('/name="menu" value="([0-9a-f]{64})"/', $html, $match));

        return $match[1];
    }

    public function test_menu_changed_while_choosing_is_announced(): void
    {
        $product = $this->drink();
        $form = $this->itemForm($product, ['Kem']) + ['menu' => $this->menuDigest($this->get('/san-pham/tra-dao')->getContent())];

        $this->post('/gio-hang/them', $form)->assertSessionHas('success')->assertSessionMissing('error');

        OptionGroup::where('name', 'Topping')->sole()->options()->where('name', 'Kem')->update(['name' => 'Pudding']);
        $this->post('/gio-hang/them', $form)->assertSessionHas('error', 'Thực đơn vừa thay đổi lúc bạn đang chọn. Bạn xem lại món trong giỏ trước khi đặt nhé.');
        $this->get('/gio-hang')->assertSee('Topping: Pudding');
    }

    public function test_cart_row_from_the_old_version_still_shows_what_was_chosen(): void
    {
        $product = $this->drink();
        $row = str_repeat('a', 32);
        session(['cart' => [$row => [
            'product_id' => $product->id, 'name' => 'Trà đào', 'image_url' => '', 'base_price' => 25000, 'size' => 'L', 'size_label' => 'Lớn (L) +10.000đ',
            'sugar' => 50, 'sugar_label' => '50% đường', 'ice' => 0, 'ice_label' => 'Không đá', 'spice' => null, 'spice_label' => null,
            'toppings' => [['id' => 1, 'name' => 'Kem', 'price' => 5000]], 'options_fee' => 15000, 'unit_price' => 40000, 'quantity' => 2, 'line_total' => 80000, 'note' => null,
        ]]]);

        $this->get('/gio-hang')->assertOk()->assertSeeText('Lớn (L) +10.000đ | 50% đường | Không đá | Kem')->assertSee('Bạn chọn lại giúp quán nhé.');
        // Không điền sẵn mặc định: khách tưởng đó là lựa chọn cũ của mình.
        $this->assertStringNotContainsString(' checked', $this->get("/san-pham/tra-dao?edit=$row")->assertOk()->getContent());
    }

    public function test_product_deleted_while_saving_a_group_is_a_normal_message(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $keep = $this->drink();
        $gone = $keep->category->products()->create(['name' => 'Trà vải', 'slug' => 'tra-vai', 'price' => 20000]);
        $group = OptionGroup::where('name', 'Topping')->sole();
        $kem = $group->options()->sole();
        // Món bị xóa sau khi form đã qua kiểm tra, trước khi khóa.
        $version = OptionGroupWriter::version($group->fresh());
        DB::connection()->beforeStartingTransaction(fn () => DB::table('products')->where('id', $gone->id)->delete());

        $this->from('/admin/option-groups')->put("/admin/option-groups/$group->id", [
            'version' => $version, 'name' => 'Topping', 'is_multiple' => 1, 'sort_order' => 40, 'default' => '',
            'options' => [['id' => $kem->id, 'name' => 'Kem', 'price' => 5000, 'is_available' => 1, 'sort_order' => 10]],
            'products' => [$keep->id, $gone->id], 'form_end' => 1,
        ])->assertRedirect()->assertSessionHasErrors(['products' => 'Có món vừa bị xóa. Bạn xem lại danh sách món nhé.']);
        $this->assertSame([$keep->id], $group->products()->pluck('products.id')->all());
    }

    public function test_product_is_not_saved_without_a_group_deleted_meanwhile(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create(['name' => 'Bánh', 'slug' => 'banh']);
        $group = OptionGroup::create(['name' => 'Cốt bánh', 'is_required' => true, 'sort_order' => 10]);
        $group->options()->create(['name' => 'Vani', 'price' => 0]);
        $form = ['name' => 'Bánh kem', 'category_id' => $category->id, 'price' => 200000, 'image_style' => 'plate', 'is_available' => 1,
            'groups' => [$group->id => ['on' => 1, 'sort_order' => 10]], 'form_end' => 1];
        $message = 'Có nhóm lựa chọn vừa bị xóa. Bạn xem lại các nhóm đang chọn nhé.';
        // Nhóm bị xóa sau khi form đã qua kiểm tra, trước khi khóa.
        $delete = true;
        DB::connection()->beforeStartingTransaction(function () use ($group, &$delete) {
            if ($delete) {
                DB::table('option_groups')->where('id', $group->id)->delete();
            }
        });

        $this->from('/admin/products/create')->post('/admin/products', $form + ['image' => UploadedFile::fake()->image('banh.jpg')])
            ->assertRedirect('/admin/products/create')->assertSessionHasErrors(['groups' => $message])->assertSessionHasInput('name', 'Bánh kem');
        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get('/admin/products/create')->assertOk()->assertSee($message)->assertSee('Bánh kem')->assertDontSee('Cốt bánh');

        // Sửa món có sẵn cũng vậy: không gắn được nhóm thì không lưu phần nào.
        $delete = false;
        $product = $category->products()->create(['name' => 'Bánh su', 'slug' => 'banh-su', 'price' => 10000]);
        $group = OptionGroup::create(['name' => 'Nhân', 'is_required' => true, 'sort_order' => 10]);
        $group->options()->create(['name' => 'Kem', 'price' => 0]);
        $version = $product->fresh()->formVersion();
        DB::connection()->beforeStartingTransaction(fn () => DB::table('option_groups')->where('id', $group->id)->delete());

        $this->from("/admin/products/$product->id/edit")->put("/admin/products/$product->id", ['version' => $version, 'price' => 99000, 'groups' => [$group->id => ['on' => 1]]] + $form)
            ->assertRedirect("/admin/products/$product->id/edit")->assertSessionHasErrors(['groups' => $message]);
        $this->assertSame(['Bánh su', 10000], [$product->fresh()->name, $product->fresh()->price]);
    }

    public function test_old_topping_form_is_not_swallowed_by_the_redirect(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/admin/toppings')->assertStatus(301)->assertRedirect(route('admin.option-groups.index'));
        $this->post('/admin/toppings', ['name' => 'Kem', 'price' => 5000])->assertStatus(405);
    }

    public function test_only_cups_borrow_the_cup_picture(): void
    {
        $product = $this->drink();
        foreach (['cup' => 'product.svg', 'plate' => 'product-plate.svg', 'default' => 'product-default.svg'] as $style => $file) {
            $product->update(['image_style' => $style]);
            $this->assertStringEndsWith("/images/$file", $product->image_url);
            $this->assertFileExists(public_path("images/$file"));
        }
    }
}
