<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsOptions;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

class AdminCopyTest extends TestCase
{
    use BuildsOptions, ReadsForms, RefreshDatabase;

    private function owner(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    /** Trà đào: size riêng (M chọn sẵn, L đang hết), Đường và Topping dùng chung với thứ tự riêng. */
    private function source(): Product
    {
        $product = Category::create(['name' => 'Trà', 'slug' => 'tra'])->products()->create([
            'name' => 'Trà đào', 'slug' => 'tra-dao', 'description' => 'Đào miếng', 'price' => 30000, 'sort_order' => 7,
            'image' => 'products/dao.jpg', 'image_style' => 'cup', 'is_featured' => true, 'is_available' => false,
        ]);
        $this->asDrink($product, ['Trân châu đen' => 5000]);
        $size = $product->optionGroups()->whereNotNull('option_groups.product_id')->sole();
        $size->options()->where('name', 'like', '%(L)%')->update(['is_available' => false]);
        foreach ($size->options()->get() as $option) {
            $option->update(['is_default' => str_contains($option->name, '(M)')]);
        }
        $product->optionGroups()->updateExistingPivot($size->id, ['sort_order' => 3]);
        $product->optionGroups()->updateExistingPivot(OptionGroup::where('name', 'Đường')->value('id'), ['sort_order' => 25]);
        $product->optionGroups()->detach(OptionGroup::where('name', 'Đá')->value('id'));

        return $product->fresh();
    }

    private function copyUrl(Product $product): string
    {
        return route('admin.products.create', ['giong' => $product->id]);
    }

    private function open(string $url): array
    {
        session()->forget(['_old_input', 'errors']);

        return $this->formFields($this->get($url)->assertOk()->getContent());
    }

    /** Mọi thứ của một món và nhóm riêng của nó, để khẳng định món gốc không đổi. */
    private function dump(Product $product): array
    {
        $groups = DB::table('option_groups')->where('product_id', $product->id)->orWhereNull('product_id')->orderBy('id')->get();

        return [
            (array) DB::table('products')->find($product->id),
            $groups->map(fn ($row) => (array) $row)->all(),
            DB::table('options')->whereIn('option_group_id', $groups->pluck('id'))->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('option_group_product')->where('product_id', $product->id)->orderBy('option_group_id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    /** Nội dung một nhóm, không tính id. */
    private function content(OptionGroup $group): array
    {
        return [
            $group->only(['name', 'is_multiple', 'is_required', 'max_select']),
            $group->options()->get()->map(fn (Option $option) => $option->only(['name', 'label', 'price', 'is_available', 'is_default', 'sort_order']))->all(),
        ];
    }

    public function test_the_copied_product_form_is_prefilled_without_any_own_id(): void
    {
        $source = $this->source();
        $size = $source->ownGroups()->sole();
        $shared = $source->optionGroups->whereNull('product_id')->keyBy('name');
        $counts = [Product::count(), OptionGroup::count(), Option::count()];

        $this->owner();
        $form = $this->open($this->copyUrl($source));

        $this->assertSame(['', '', (string) $source->category_id, '30000', '7', 'cup'],
            [$form['name'], $form['description'], $form['category_id'], $form['price'], $form['sort_order'], $form['image_style']]);
        // Món gốc đang hết, nổi bật; món mới thì như form trống.
        $this->assertSame(['1', '0'], [$form['is_available'], $form['is_featured']]);
        $this->assertArrayNotHasKey('version', $form);
        $this->assertSame([
            $shared['Đường']->id => ['on' => '1', 'sort_order' => '25'],
            $shared['Topping']->id => ['on' => '1', 'sort_order' => '40'],
        ], array_map(fn ($row) => ['on' => $row['on'], 'sort_order' => $row['sort_order']],
            array_filter($form['groups'], fn ($row) => isset($row['on']))));

        $this->assertCount(1, $form['own']);
        $key = array_key_first($form['own']);
        $own = $form['own'][$key];
        $this->assertNotSame($size->id, $key);
        $this->assertArrayNotHasKey('id', $own);
        $this->assertSame(['Size', '3'], [$own['name'], $own['sort_order']]);
        $this->assertSame([], array_intersect(array_keys($own['options']), $size->options->modelKeys()));
        foreach ($own['options'] as $option) {
            $this->assertArrayNotHasKey('id', $option);
        }
        $this->assertStringContainsString('(M)', $own['options'][$own['default']]['name']);
        $this->assertSame($counts, [Product::count(), OptionGroup::count(), Option::count()]);
    }

    public function test_saving_the_copy_creates_separate_own_groups_and_leaves_the_source_alone(): void
    {
        $source = $this->source();
        $size = $source->ownGroups()->sole();
        $before = $this->dump($source);

        $this->owner();
        $this->post(route('admin.products.store'), ['name' => 'Trà vải'] + $this->open($this->copyUrl($source)))
            ->assertRedirect(route('admin.products.index'))->assertSessionHas('success');

        $copy = Product::where('name', 'Trà vải')->sole();
        $own = $copy->ownGroups()->sole();
        $this->assertNotSame($size->id, $own->id);
        $this->assertSame([], array_intersect($own->options->modelKeys(), $size->options->modelKeys()));
        $this->assertSame($this->content($size), $this->content($own));
        $this->assertNull($copy->image);
        $this->assertFalse($copy->is_featured);
        $this->assertSame(
            $source->optionGroups->map(fn (OptionGroup $g) => [$g->name, $g->pivot->sort_order])->all(),
            $copy->optionGroups->map(fn (OptionGroup $g) => [$g->name, $g->pivot->sort_order])->all(),
        );
        $after = $this->dump($source);
        $this->assertSame($before[0], $after[0]);
        $this->assertSame($before[3], $after[3]);

        $form = $this->open(route('admin.products.edit', $copy));
        $option = array_key_first($form['own'][$own->id]['options']);
        $form['own'][$own->id]['options'][$option]['price'] = '9000';
        $this->put(route('admin.products.update', $copy), $form)->assertSessionHas('success');
        $this->assertSame(9000, Option::find($option)->price);
        $this->assertSame($this->content($size), $this->content($size->fresh()));
        $this->assertNotContains(9000, $size->options()->pluck('price')->all());
    }

    public function test_the_copy_still_saves_after_the_source_is_deleted(): void
    {
        $source = $this->source();
        $this->owner();
        $form = ['name' => 'Trà vải'] + $this->open($this->copyUrl($source));
        $this->delete(route('admin.products.destroy', $source))->assertSessionHas('success');

        $this->post(route('admin.products.store'), $form)->assertSessionHas('success');

        $this->assertSame(['Size', 'Đường', 'Topping'], Product::sole()->optionGroups->pluck('name')->all());
    }

    public function test_a_refused_copy_keeps_what_was_typed_even_when_the_source_is_gone(): void
    {
        $source = $this->source();
        $url = $this->copyUrl($source);
        $this->owner();
        $form = ['name' => '', 'price' => '45000'] + $this->open($url);
        $key = array_key_first($form['own']);
        $form['own'][$key]['name'] = 'Cỡ ly';

        foreach ([false, true] as $deleted) {
            if ($deleted) {
                $source->delete();
            }
            $this->from($url)->post(route('admin.products.store'), $form)->assertRedirect($url)->assertSessionHasErrors('name');
            $page = $this->formFields($this->get($url)->assertOk()->getContent());

            $this->assertSame(['', '45000', 'Cỡ ly'], [$page['name'], $page['price'], $page['own'][$key]['name']]);
            $this->assertSame($form['own'][$key]['default'], $page['own'][$key]['default']);
        }

        session()->forget(['_old_input', 'errors']);
        $this->get($url)->assertNotFound();
    }

    public function test_a_copied_group_is_renamed_detached_and_saved_as_new(): void
    {
        $this->source();
        $sugar = OptionGroup::where('name', 'Đường')->sole();
        $sugar->options()->where('is_default', false)->first()->update(['is_available' => false]);
        $topping = OptionGroup::where('name', 'Topping')->sole();
        $before = [$this->content($sugar), $sugar->products()->count()];
        $this->owner();

        $url = route('admin.option-groups.create', ['tu' => $topping->id]);
        $this->assertSame('Topping (bản sao)', $this->open($url)['name']);

        $form = $this->open(route('admin.option-groups.create', ['tu' => $sugar->id]));
        $this->assertSame('Đường (bản sao)', $form['name']);
        $this->assertArrayNotHasKey('version', $form);
        $this->assertArrayNotHasKey('products', $form);
        foreach ($form['options'] as $key => $option) {
            $this->assertArrayNotHasKey('id', $option);
            $this->assertNotContains($key, $sugar->options->modelKeys());
        }

        $this->post(route('admin.option-groups.store'), $form)->assertSessionHas('success');

        $copy = OptionGroup::where('name', 'Đường (bản sao)')->sole();
        $this->assertSame(0, $copy->products()->count());
        $this->assertNull($copy->product_id);
        $this->assertSame($sugar->sort_order, $copy->sort_order);
        $this->assertSame($this->content($sugar)[1], $this->content($copy)[1]);
        $this->assertSame($before, [$this->content($sugar->fresh()), $sugar->products()->count()]);
    }

    public function test_a_long_group_name_is_cut_by_characters(): void
    {
        $group = OptionGroup::create(['name' => str_repeat('Đ', 60)]);
        $group->options()->create(['name' => 'Một']);
        $this->owner();
        $url = route('admin.option-groups.create', ['tu' => $group->id]);

        $form = $this->open($url);

        $this->assertSame(str_repeat('Đ', 50).' (bản sao)', $form['name']);
        $this->post(route('admin.option-groups.store'), $form)->assertSessionHas('success');

        // Lỗi rồi mà nhóm gốc bị xóa thì trang báo lỗi vẫn mở được.
        $this->from($url)->post(route('admin.option-groups.store'), ['name' => ''] + $form)->assertSessionHasErrors('name');
        $group->delete();
        $this->get($url)->assertOk();
    }

    public function test_copying_an_empty_group_offers_one_blank_row(): void
    {
        $product = $this->source();
        $shared = OptionGroup::create(['name' => 'Rỗng']);
        $product->ownGroups()->sole()->options()->delete();
        $this->owner();

        $group = $this->open(route('admin.option-groups.create', ['tu' => $shared->id]));
        $own = $this->open($this->copyUrl($product))['own'];
        $blank = $this->open(route('admin.option-groups.create'))['options'];

        foreach ([$group['options'], reset($own)['options']] as $options) {
            $this->assertSame(array_values($blank), array_values($options));
        }
        // Điền đúng dòng đó là lưu được, không cần script thêm dòng.
        $key = array_key_first($group['options']);
        $group['options'][$key]['name'] = 'Một';
        $this->post(route('admin.option-groups.store'), $group)->assertSessionHas('success');
    }

    public function test_bad_source_ids_are_not_found(): void
    {
        $product = $this->source();
        $own = $product->ownGroups()->sole();
        $this->owner();

        foreach (['', '0', '-1', 'abc', $product->id.'abc', '999999', str_repeat('9', 30), [$product->id]] as $value) {
            $this->get(route('admin.products.create', ['giong' => '']).'&'.http_build_query(['giong' => $value]))->assertNotFound();
            $this->get(route('admin.option-groups.create', ['tu' => '']).'&'.http_build_query(['tu' => $value]))->assertNotFound();
        }
        $this->get(route('admin.option-groups.create', ['tu' => $own->id]))->assertNotFound();
        $this->get(route('admin.products.create').'?giong=')->assertNotFound();
    }

    public function test_only_the_owner_sees_and_uses_the_copy_links(): void
    {
        $product = $this->source();
        $group = OptionGroup::where('name', 'Đường')->sole();
        $productUrl = $this->copyUrl($product);
        $groupUrl = route('admin.option-groups.create', ['tu' => $group->id]);

        $this->owner();
        $this->get(route('admin.products.index'))->assertSee($productUrl, false)
            ->assertSee('aria-label="Thêm món giống Trà đào"', false);
        $this->get(route('admin.products.edit', $product))->assertSee($productUrl, false)->assertSee('Thêm món giống món này');
        $this->get(route('admin.option-groups.index'))->assertSee($groupUrl, false)->assertSee('Nhân bản');

        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $this->get(route('admin.products.index'))->assertOk()->assertDontSee('giong=', false);
        $this->get(route('admin.option-groups.index'))->assertOk()->assertDontSee('tu=', false);
        $this->get($productUrl)->assertForbidden();
        $this->get($groupUrl)->assertForbidden();
    }

    private function withImage(array $data = []): array
    {
        Storage::fake('public');
        $source = $this->source();
        $this->owner();

        return $data + ['name' => 'Trà vải', 'image' => UploadedFile::fake()->image('vai.jpg')] + $this->open($this->copyUrl($source));
    }

    public function test_a_failed_save_leaves_no_image_behind(): void
    {
        $form = $this->withImage();
        OptionGroup::saving(fn () => throw new \RuntimeException('Hỏng giữa chừng'));

        $this->post(route('admin.products.store'), $form)->assertServerError();

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, Product::count());
    }

    public function test_a_failed_update_keeps_the_old_image_only(): void
    {
        Storage::fake('public');
        $product = $this->source();
        Storage::disk('public')->put($product->image, 'ảnh cũ');
        $this->owner();
        $form = ['image' => UploadedFile::fake()->image('moi.jpg')] + $this->open(route('admin.products.edit', $product));
        OptionGroup::saving(fn () => throw new \RuntimeException('Hỏng giữa chừng'));

        $this->put(route('admin.products.update', $product), $form)->assertServerError();

        $this->assertSame([$product->image], Storage::disk('public')->allFiles());
    }

    public function test_a_retried_save_keeps_exactly_one_image(): void
    {
        // Thoát giao dịch bọc test: chỉ giao dịch ngoài cùng mới được chạy lại. RefreshDatabase sẽ dựng lại dữ liệu cho test sau.
        DB::rollBack();
        $form = $this->withImage();
        $failed = false;
        OptionGroup::saving(function () use (&$failed) {
            if (! $failed) {
                $failed = true;
                throw new \PDOException('Deadlock found when trying to get lock');
            }
        });

        $this->post(route('admin.products.store'), $form)->assertSessionHas('success');

        $this->assertTrue($failed);
        $this->assertSame([Product::where('name', 'Trà vải')->sole()->image], Storage::disk('public')->allFiles());
    }
}
