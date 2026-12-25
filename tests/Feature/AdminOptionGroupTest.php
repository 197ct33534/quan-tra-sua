<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsOptions;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

class AdminOptionGroupTest extends TestCase
{
    use BuildsOptions, ReadsForms, RefreshDatabase;

    private const TRUNCATED = 'Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.';

    private const STALE = 'vừa được người khác cập nhật. Bạn tải lại để tránh ghi đè thay đổi nhé.';

    private function user(string $role): User
    {
        return User::factory()->create(compact('role'));
    }

    private function owner(): static
    {
        return $this->actingAs($this->user('admin'));
    }

    private function product(string $name = 'Bánh kem'): Product
    {
        return Category::firstOrCreate(['slug' => 'banh'], ['name' => 'Bánh'])->products()->create([
            'name' => $name, 'slug' => uniqid(), 'price' => 100000, 'is_available' => true,
        ]);
    }

    private function topping(Product ...$products): OptionGroup
    {
        $group = OptionGroup::create(['name' => 'Topping', 'is_multiple' => true, 'sort_order' => 40]);
        $group->options()->create(['name' => 'Trân châu đen', 'price' => 5000, 'sort_order' => 10]);
        $group->options()->create(['name' => 'Pudding', 'price' => 7000, 'sort_order' => 20]);
        foreach ($products as $product) {
            $this->attachGroup($product, $group);
        }

        return $group;
    }

    private function ownGroup(Product $product, string $name = 'Size'): OptionGroup
    {
        $group = OptionGroup::create(['product_id' => $product->id, 'name' => $name, 'is_required' => true, 'sort_order' => 10]);
        $group->options()->create(['name' => 'Nhỏ', 'label' => "$name S", 'sort_order' => 10, 'is_default' => true]);
        $group->options()->create(['name' => 'Lớn', 'label' => "$name L", 'price' => 20000, 'sort_order' => 20]);
        $this->attachGroup($product, $group);

        return $group;
    }

    private function newGroup(array $data = []): array
    {
        return $data + [
            'name' => 'Cốt bánh', 'is_multiple' => '0', 'is_required' => '1', 'max_select' => '', 'sort_order' => '20', 'default' => '',
            'options' => [
                'a' => ['name' => 'Chocolate', 'label' => '', 'price' => '10000', 'is_available' => '1', 'sort_order' => '10'],
                'b' => ['name' => 'Vani', 'label' => 'Cốt vani', 'price' => '0', 'is_available' => '1', 'sort_order' => '20'],
            ],
            'form_end' => '1',
        ];
    }

    private function newProduct(array $data = []): array
    {
        $this->product();

        return $data + ['name' => 'Trà cam', 'category_id' => Category::first()->id, 'price' => '12000', 'sort_order' => '0',
            'is_available' => '1', 'is_featured' => '1', 'image_style' => 'cup', 'form_end' => '1'];
    }

    /** Mở trang như lần đầu, không điền lại dữ liệu của lần gửi lỗi ngay trước đó. */
    private function openGroup(OptionGroup $group): array
    {
        session()->forget(['_old_input', 'errors']);

        return $this->formFields($this->get(route('admin.option-groups.edit', $group))->assertOk()->getContent());
    }

    private function openProduct(Product $product): array
    {
        session()->forget(['_old_input', 'errors']);

        return $this->formFields($this->get(route('admin.products.edit', $product))->assertOk()->getContent());
    }

    private function saveGroup(OptionGroup $group, array $form): TestResponse
    {
        return $this->from(route('admin.option-groups.edit', $group))->put(route('admin.option-groups.update', $group), $form);
    }

    private function saveProduct(Product $product, array $form): TestResponse
    {
        return $this->from(route('admin.products.edit', $product))->put(route('admin.products.update', $product), $form);
    }

    /** Toàn bộ dữ liệu lựa chọn, để khẳng định một lần bị từ chối không đổi gì. */
    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->get()->map(fn ($row) => (array) $row)->all(),
            ['products' => 'products', 'groups' => 'option_groups', 'options' => 'options', 'pivot' => 'option_group_product']);
    }

    public function test_owner_creates_edits_and_trims_a_group(): void
    {
        [$first, $second, $other] = [$this->product('Bánh dâu'), $this->product('Bánh xoài'), $this->product('Nước suối')];
        $this->owner()->post(route('admin.option-groups.store'), $this->newGroup(['default' => 'b', 'products' => [$first->id, $second->id]]))
            ->assertRedirect(route('admin.option-groups.index'))->assertSessionHas('success');

        $group = OptionGroup::with('options')->sole();
        $this->assertNull($group->product_id);
        $this->assertSame([['Chocolate', null, 10000, false], ['Vani', 'Cốt vani', 0, true]],
            $group->options->map(fn (Option $o) => [$o->name, $o->label, $o->price, $o->is_default])->all());
        $this->assertSame('Vani', $first->fresh()->defaultSelection()[0]['name']);
        $this->assertCount(1, $second->optionGroups);
        $this->assertCount(0, $other->optionGroups);

        [$chocolate, $vani] = $group->options->modelKeys();
        $form = $this->openGroup($group);
        $form['options'][$chocolate]['name'] = 'Socola';
        $this->saveGroup($group, $form)->assertSessionHas('success');
        $this->assertSame([$chocolate => 'Socola', $vani => 'Vani'], Option::pluck('name', 'id')->all());
        $this->assertTrue(Option::find($vani)->is_default);

        $form = $this->openGroup($group);
        unset($form['options'][$chocolate]);
        $form['options']['moi'] = ['name' => 'Trà xanh', 'price' => '5000', 'is_available' => '1', 'sort_order' => '30'];
        $this->saveGroup($group, $form)->assertSessionHas('success');
        $this->assertSame(['Vani', 'Trà xanh'], $group->options()->pluck('name')->all());
        $this->assertSame($vani, $group->options()->first()->id);
    }

    public function test_saving_an_untouched_form_changes_nothing(): void
    {
        $product = $this->asDrink($this->product(), ['Trân châu đen' => 5000, 'Pudding' => 7000]);
        Option::where('name', 'Pudding')->update(['is_available' => false]);
        $this->owner();
        $strip = fn (array $tables) => array_map(fn ($rows) => array_map(fn ($row) => array_diff_key($row, ['updated_at' => 1]), $rows), $tables);
        $before = $strip($this->snapshot());

        foreach (OptionGroup::shared()->get() as $group) {
            $this->saveGroup($group, $this->openGroup($group))->assertSessionHas('success');
        }
        $this->saveProduct($product, $this->openProduct($product))->assertSessionHas('success');

        $this->assertSame($before, $strip($this->snapshot()));
    }

    public function test_foreign_ids_are_refused_without_changing_anything(): void
    {
        [$product, $other] = [$this->product('Bánh dâu'), $this->product('Bánh xoài')];
        [$topping, $own, $foreign] = [$this->topping($product), $this->ownGroup($product), $this->ownGroup($other)];
        $this->owner();
        $before = $this->snapshot();
        $foreignOption = $foreign->options()->first()->id;

        $form = $this->openGroup($topping);
        $form['options']['x'] = ['id' => $foreignOption, 'name' => 'Lấy trộm', 'price' => 0, 'sort_order' => 0];
        $this->saveGroup($topping, $form)->assertSessionHasErrors('options.x.name');

        $this->post(route('admin.option-groups.store'), $this->newGroup(['options' => ['x' => ['id' => $foreignOption, 'name' => 'Lấy trộm', 'price' => 0, 'sort_order' => 0]]]))
            ->assertSessionHasErrors('options.x.name');

        // Gửi cùng một id hai lần thì dòng sau sẽ đè dòng trước.
        $form = $this->openGroup($topping);
        $form['options']['x'] = ['name' => 'Bản hai'] + reset($form['options']);
        $this->saveGroup($topping, $form)->assertSessionHasErrors('options.x.name');

        $form = $this->openProduct($product);
        $form['own'][$own->id]['options']['x'] = ['id' => $foreignOption, 'name' => 'Lấy trộm', 'price' => 0, 'sort_order' => 0];
        $this->saveProduct($product, $form)->assertSessionHasErrors("own.$own->id.options.x.name");

        foreach ([$foreign, $topping] as $group) {
            $form = $this->openProduct($product);
            $form['own'][$own->id]['id'] = $group->id;
            $this->saveProduct($product, $form)->assertSessionHasErrors("own.$own->id.name");
        }

        $form = $this->openProduct($product);
        $form['groups'][$foreign->id] = ['on' => '1', 'sort_order' => '5'];
        $this->saveProduct($product, $form)->assertSessionHasErrors('groups');

        $form = $this->newProduct(['own' => ['x' => ['id' => $own->id] + $this->newGroup()]]);
        $before = ['products' => $this->snapshot()['products']] + $before;
        $this->post(route('admin.products.store'), $form)->assertSessionHasErrors('own.x.name');

        $this->assertSame($before, $this->snapshot());
        // Nhóm riêng không có trang riêng, chỉ sửa trong món.
        $this->get(route('admin.option-groups.edit', $own))->assertNotFound();
        $this->delete(route('admin.option-groups.destroy', $own))->assertNotFound();
    }

    public function test_truncated_forms_are_refused_and_reopened_from_the_database(): void
    {
        $product = $this->product();
        [$topping, $own] = [$this->topping($product), $this->ownGroup($product)];
        $this->owner();
        $before = $this->snapshot();

        $form = $this->openGroup($topping);
        unset($form['form_end'], $form['options'][$topping->options()->max('id')]);
        $form['name'] = 'Tên gõ dở';
        $this->saveGroup($topping, $form)->assertRedirect(route('admin.option-groups.edit', $topping))->assertSessionHas('error', self::TRUNCATED);
        $this->assertSame($before, $this->snapshot());
        $this->get(route('admin.option-groups.edit', $topping))->assertSee(self::TRUNCATED)->assertSee('Pudding')->assertDontSee('Tên gõ dở');

        $form = $this->openProduct($product);
        unset($form['form_end'], $form['own'][$own->id]['options'][$own->options()->max('id')]);
        $form['name'] = 'Tên gõ dở';
        $this->saveProduct($product, $form)->assertRedirect(route('admin.products.edit', $product))->assertSessionHas('error', self::TRUNCATED);
        $this->assertSame($before, $this->snapshot());
        $this->get(route('admin.products.edit', $product))->assertSee(self::TRUNCATED)->assertSee('Lớn')->assertDontSee('Tên gõ dở');

        // Tạo mới cũng vậy: không có gì được lưu.
        $this->post(route('admin.option-groups.store'), array_diff_key($this->newGroup(), ['form_end' => 1]))
            ->assertRedirect(route('admin.option-groups.create'))->assertSessionHas('error', self::TRUNCATED);
        $this->post(route('admin.products.store'), ['name' => 'Trà', 'price' => 1, 'category_id' => $product->category_id])
            ->assertRedirect(route('admin.products.create'))->assertSessionHas('error', self::TRUNCATED);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_saving_right_after_a_truncated_attempt_keeps_every_option(): void
    {
        $product = $this->product();
        [$topping, $own] = [$this->topping($product), $this->ownGroup($product)];
        $this->owner();

        $form = $this->openGroup($topping);
        $cut = array_diff_key($form, ['form_end' => 1]);
        array_pop($cut['options']);
        $reopened = $this->formFields($this->followingRedirects()->from('/')->put(route('admin.option-groups.update', $topping), $cut)->getContent());
        $this->assertSame($form, $reopened);
        $this->saveGroup($topping, $reopened)->assertSessionHas('success');
        $this->assertSame(['Trân châu đen', 'Pudding'], $topping->options()->pluck('name')->all());

        $form = $this->openProduct($product);
        $cut = array_diff_key($form, ['form_end' => 1, 'own' => 1]);
        $reopened = $this->formFields($this->followingRedirects()->from('/')->put(route('admin.products.update', $product), $cut)->getContent());
        $this->assertSame($form, $reopened);
        $this->saveProduct($product, $reopened)->assertSessionHas('success');
        $this->assertSame(['Nhỏ', 'Lớn'], $own->options()->pluck('name')->all());
    }

    public function test_saving_a_group_form_opened_before_staff_marked_an_option_sold_out_is_refused(): void
    {
        $group = $this->topping($this->product());
        $pearl = $group->options()->first();
        [$owner, $staff] = [$this->user('admin'), $this->user('staff')];

        $form = $this->actingAs($owner)->openGroup($group);
        $this->actingAs($staff)->postJson(route('admin.options.availability', $pearl), ['available' => false])->assertOk();
        $this->actingAs($owner);
        foreach ([['price' => '9000'], ['price' => 'sai']] as $change) {
            $last = array_key_last($form['options']);
            $form['options'][$last] = $change + $form['options'][$last];
            $this->saveGroup($group, $form)->assertRedirect(route('admin.option-groups.edit', $group))
                ->assertSessionHas('error', 'Nhóm này '.self::STALE)->assertSessionMissing('_old_input');
        }

        $this->assertFalse($pearl->fresh()->is_available);
        $this->assertSame(7000, $group->options()->get()->last()->price);

        // Trang mở lại mang dữ liệu mới, lưu tiếp không bật lại trân châu.
        $this->saveGroup($group, $this->openGroup($group))->assertSessionHas('success');
        $this->assertFalse($pearl->fresh()->is_available);
    }

    public function test_a_validation_error_does_not_refresh_the_version_of_a_stale_form(): void
    {
        $group = $this->topping();
        $pearl = $group->options()->first();
        $this->owner();

        $form = $this->openGroup($group);
        $form['name'] = '';
        $page = $this->followingRedirects()->saveGroup($group, $form)->assertSee('Vui lòng nhập tên nhóm.');
        $refilled = $this->formFields($page->getContent());
        $this->assertSame($form['version'], $refilled['version']);
        $pearl->update(['is_available' => false]);

        $this->saveGroup($group, ['name' => 'Topping'] + $refilled)->assertSessionHas('error', 'Nhóm này '.self::STALE);
        $this->assertFalse($pearl->fresh()->is_available);
    }

    public function test_the_second_of_two_owners_editing_the_same_group_is_refused(): void
    {
        $group = $this->topping($this->product());
        $this->owner();
        $first = $second = $this->openGroup($group);

        $this->saveGroup($group, ['name' => 'Món thêm'] + $first)->assertSessionHas('success');
        $this->saveGroup($group, ['name' => 'Ăn kèm'] + $second)->assertSessionHas('error', 'Nhóm này '.self::STALE);
        $this->assertSame('Món thêm', $group->fresh()->name);

        // Người khác vừa gắn thêm món: lưu form cũ sẽ gỡ món đó ra.
        $form = $this->openGroup($group);
        $this->attachGroup($this->product('Trà'), $group);
        $this->saveGroup($group, $form)->assertSessionHas('error', 'Nhóm này '.self::STALE);
        $this->assertSame(2, $group->products()->count());

        foreach ([null, '', ['x']] as $version) {
            $this->saveGroup($group, ['version' => $version] + $this->openGroup($group))->assertSessionHas('error', 'Nhóm này '.self::STALE);
        }
    }

    public function test_stale_product_forms_are_refused(): void
    {
        $product = $this->product();
        $own = $this->ownGroup($product);
        $topping = $this->topping();
        [$owner, $staff] = [$this->user('admin'), $this->user('staff')];

        $changes = [
            'nhân viên tắt món' => fn () => $this->actingAs($staff)->postJson(route('admin.products.availability', $product), ['available' => false])->assertOk(),
            'lựa chọn riêng hết' => fn () => $own->options()->first()->update(['is_available' => false]),
            'đổi giá món' => fn () => $product->fresh()->update(['price' => 120000]),
            'gắn nhóm ở trang nhóm' => fn () => $this->attachGroup($product, $topping),
            'thêm lựa chọn riêng' => fn () => $own->options()->create(['name' => 'Vừa']),
        ];
        foreach ($changes as $what => $change) {
            $form = $this->actingAs($owner)->openProduct($product);
            $change();
            $before = $this->snapshot();
            $this->actingAs($owner)->saveProduct($product, ['name' => 'Tên mới'] + $form)
                ->assertRedirect(route('admin.products.edit', $product))
                ->assertSessionHas('error', 'Món này '.self::STALE)->assertSessionMissing('_old_input');
            $this->assertSame($before, $this->snapshot(), $what);
        }
        $this->assertFalse($product->fresh()->is_available);

        $this->saveProduct($product, array_diff_key($this->openProduct($product), ['version' => 1]))->assertSessionHas('error', 'Món này '.self::STALE);
        $this->saveProduct($product, ['name' => 'Tên mới'] + $this->openProduct($product))->assertSessionHas('success');
        $this->assertSame('Tên mới', $product->fresh()->name);
    }

    public function test_invalid_groups_report_the_right_field(): void
    {
        $this->owner();
        $option = fn (string $name) => ['name' => $name, 'price' => '0', 'is_available' => '1', 'sort_order' => '0'];
        $many = array_map(fn ($i) => $option("Vị $i"), range(1, 101));
        $cases = [
            ['options.b.name', ['options' => ['a' => $option('Pudding'), 'b' => $option('  pudding ')]]],
            ['options.b.name', ['options' => ['a' => $option('ĐẬU đỏ'), 'b' => $option('đậu  Đỏ')]]],
            ['options.b.name', ['options' => ['a' => $option('Trà'), 'b' => $option(\Normalizer::normalize('Trà', \Normalizer::FORM_D))]]],
            ['options', ['options' => []]],
            ['options', ['options' => 'x']],
            ['options', ['options' => $many]],
            ['options.a', ['options' => ['a' => 'x']]],
            ['options.a.name', ['options' => ['a' => $option('')]]],
            ['options.a.price', ['options' => ['a' => ['price' => '-1'] + $option('A')]]],
            ['options.a.price', ['options' => ['a' => ['price' => '1000000000'] + $option('A')]]],
            ['options.a.label', ['options' => ['a' => ['label' => str_repeat('a', 41)] + $option('A')]]],
            ['max_select', ['is_multiple' => '0', 'max_select' => '3']],
            ['max_select', ['is_multiple' => '1', 'max_select' => '0']],
            ['max_select', ['is_multiple' => '1', 'max_select' => '101']],
            ['name', ['name' => str_repeat('a', 61)]],
            ['default', ['default' => 'zz']],
            ['products', ['products' => [999]]],
        ];
        foreach ($cases as $i => [$field, $data]) {
            $this->post(route('admin.option-groups.store'), $data + $this->newGroup())
                ->assertSessionHasErrors($field);
            $this->get(route('admin.option-groups.create'))->assertOk();
            if ($field !== 'products') {
                $this->post(route('admin.products.store'), $this->newProduct(['own' => ['g' => $data + $this->newGroup()]]))->assertSessionHasErrors("own.g.$field");
                $this->get(route('admin.products.create'))->assertOk();
            }
        }
        $this->assertSame(0, OptionGroup::count());

        // Đúng 100 lựa chọn và phụ thu cao nhất thì lưu được.
        array_pop($many);
        $many[0]['price'] = '999999999';
        $this->post(route('admin.option-groups.store'), ['options' => $many] + $this->newGroup())->assertSessionHas('success');
        $this->assertSame(100, Option::count());
    }

    /** Thực đơn chuyển từ bản cũ có thể sẵn hai topping trùng tên; chủ quán chỉ vào để sửa giá. */
    public function test_names_already_duplicated_are_explained_at_the_row_and_keep_what_was_typed(): void
    {
        $product = $this->product();
        $topping = $this->topping($product);
        $own = $this->ownGroup($product);
        $twins = [$topping->options()->create(['name' => 'Pudding', 'price' => 8000, 'sort_order' => 30]),
            $own->options()->create(['name' => 'Lớn', 'price' => 30000, 'sort_order' => 30])];
        $this->owner();
        $before = $this->snapshot();

        $form = $this->openGroup($topping);
        $form['options'][$topping->options()->first()->id]['price'] = '6000';
        $page = $this->followingRedirects()->saveGroup($topping, $form)->getContent();
        $this->assertErrorInsideRow($page, "options[{$twins[0]->id}][name]", 'Tên "Pudding" bị trùng');
        $this->assertSame($form, $this->formFields($page));

        $form = $this->openProduct($product);
        $form['price'] = '110000';
        $form['own'][$own->id]['options'][$twins[1]->id]['price'] = '35000';
        $page = $this->followingRedirects()->saveProduct($product, $form)->getContent();
        $this->assertErrorInsideRow($page, "own[$own->id][options][{$twins[1]->id}][name]", 'Tên "Lớn" bị trùng');
        $this->assertSame($form, $this->formFields($page));
        $this->assertSame($before, $this->snapshot());

        // Đổi tên rồi lưu lại ngay trên trang đó là xong, giá đã gõ vẫn còn.
        $form['own'][$own->id]['options'][$twins[1]->id]['name'] = 'Rất lớn';
        $this->saveProduct($product, $form)->assertSessionHas('success');
        $this->assertSame(['Rất lớn', 35000], [$twins[1]->fresh()->name, $twins[1]->fresh()->price]);
        $this->assertSame(110000, $product->fresh()->price);
    }

    private function assertErrorInsideRow(string $html, string $field, string $message): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $row = (new \DOMXPath($dom))->query("//input[@name='$field']/ancestor::*[@data-option][1]")->item(0);
        $this->assertNotNull($row);
        $this->assertStringContainsString($message, $row->textContent);
        $this->assertSame(1, (new \DOMXPath($dom))->query('//*[@data-option]//*[contains(@class, "field-error")]')->length);
    }

    public function test_prices_accept_every_whole_number_the_server_accepts(): void
    {
        $product = $this->product();
        [$topping, $own] = [$this->topping($product), $this->ownGroup($product)];
        $this->owner();
        foreach ([route('admin.option-groups.edit', $topping), route('admin.products.edit', $product)] as $url) {
            preg_match_all('/<input name="[^"]*price[^"]*"[^>]*>|<input[^>]*name="price"[^>]*>/', $this->get($url)->getContent(), $inputs);
            $this->assertNotEmpty($inputs[0]);
            foreach ($inputs[0] as $input) {
                $this->assertStringContainsString('step="1"', $input);
            }
        }

        $form = $this->openProduct($product);
        $form['price'] = '30500';
        $form['own'][$own->id]['options'][$own->options()->first()->id]['price'] = '5500';
        $this->saveProduct($product, $form)->assertSessionHas('success');
        $this->assertSame([30500, 5500], [$product->fresh()->price, $own->options()->first()->price]);
    }

    /** Lần lưu sau khi sửa lỗi vẫn phải hỏi lại, nên trang mở lại phải nhớ đã bỏ những gì. */
    public function test_removed_options_are_remembered_after_a_validation_error(): void
    {
        $product = $this->product();
        [$topping, $size, $box] = [$this->topping($product), $this->ownGroup($product), $this->ownGroup($product, 'Hộp')];
        $this->owner();
        $this->get(route('admin.option-groups.edit', $topping))->assertSee('data-removed="[]"', false);

        $form = $this->openGroup($topping);
        unset($form['options'][$topping->options()->first()->id]);
        $page = $this->followingRedirects()->saveGroup($topping, ['name' => ''] + $form)->getContent();
        $this->assertSame(['Trân châu đen'], $this->removedOn($page));

        $form = $this->openProduct($product);
        unset($form['own'][$box->id], $form['own'][$size->id]['options'][$size->options()->get()->last()->id]);
        $page = $this->followingRedirects()->saveProduct($product, ['name' => ''] + $form)->getContent();
        $this->assertSame(['Lớn', 'Hộp'], $this->removedOn($page));
    }

    private function removedOn(string $html): array
    {
        $this->assertSame(1, preg_match('/data-removed="([^"]*)"/', $html, $match));

        return json_decode(html_entity_decode($match[1]), true);
    }

    public function test_attached_products_are_marked_even_when_the_form_is_refilled(): void
    {
        [$attached, $other] = [$this->product('Bánh dâu'), $this->product('Bánh xoài')];
        $group = $this->topping($attached);
        $this->owner();
        $marked = function (string $html) {
            preg_match_all('/<input type="checkbox" name="products\[\]" value="(\d+)"[^>]*data-attached/', $html, $matches);

            return array_map('intval', $matches[1]);
        };
        $this->assertSame([$attached->id], $marked($this->get(route('admin.option-groups.edit', $group))->getContent()));

        $form = ['name' => '', 'products' => [$other->id]] + $this->openGroup($group);
        $this->assertSame([$attached->id], $marked($this->followingRedirects()->saveGroup($group, $form)->getContent()));
    }

    public function test_options_that_print_the_same_text_are_refused_by_name(): void
    {
        $this->owner();
        $option = fn (string $name, ?string $label = null) => ['name' => $name, 'label' => $label, 'price' => '0', 'is_available' => '1', 'sort_order' => '0'];
        $cases = [
            [$option('Vani Pháp', 'Vani'), $option('Vani Nhật', ' VANI ')],
            [$option('Vani'), $option('Vani Nhật', 'vani')],
            [$option('Vani Nhật', 'Vani'), $option('vani')],
        ];
        foreach ($cases as [$first, $second]) {
            $message = '"'.$first['name'].'" và "'.$second['name'].'" in ra tem giống nhau. Bạn đổi chữ in trên tem của một trong hai rồi lưu lại nhé, những gì đã gõ vẫn còn.';
            $form = $this->newGroup();
            $form['options'] = ['a' => $first, 'b' => $second];
            $this->post(route('admin.option-groups.store'), $form)->assertSessionHasErrors(['options.b.label' => $message])->assertSessionDoesntHaveErrors('options.b.name');
            $page = $this->get(route('admin.option-groups.create'))->getContent();
            $this->assertErrorInsideRow($page, 'options[b][label]', $message);
            $this->assertSame($first['name'], $this->formFields($page)['options']['a']['name']);
            $this->post(route('admin.products.store'), $this->newProduct(['own' => ['g' => $form]]))->assertSessionHasErrors(['own.g.options.b.label' => $message]);
        }
        $this->assertSame(0, OptionGroup::count());

        // Trùng tên thì chỉ báo một lần, ở ô tên.
        $this->post(route('admin.option-groups.store'), ['options' => ['a' => $option('Vani'), 'b' => $option('Vani')]] + $this->newGroup())
            ->assertSessionHasErrors('options.b.name')->assertSessionDoesntHaveErrors('options.b.label');
        $this->post(route('admin.option-groups.store'), ['options' => ['a' => $option('Vani', 'V1'), 'b' => $option('Vani Nhật', 'Vani')]] + $this->newGroup())
            ->assertSessionHas('success');
    }

    public function test_limit_is_checked_again_after_the_group_is_locked(): void
    {
        $product = $this->product('Bánh cưới');
        foreach (range(1, 9) as $i) {
            $this->attachGroup($product, OptionGroup::create(['name' => "Nhóm $i"]));
        }
        $last = OptionGroup::create(['name' => 'Nhóm của người khác']);
        $group = $this->topping();
        $this->owner();
        $form = ['name' => 'Tên mới', 'products' => [$product->id]] + $this->openGroup($group);

        // Người khác gắn nhóm thứ 10 sau khi form này đã qua bước kiểm tra.
        $this->interruptAt(TransactionBeginning::class, fn () => $this->attachGroup($product, $last));
        $this->saveGroup($group, $form)
            ->assertRedirect(route('admin.option-groups.edit', $group))
            ->assertSessionHasErrors(['products' => 'Mỗi món có tối đa 10 nhóm. Đã đủ: Bánh cưới.'])->assertSessionHasInput('name', 'Tên mới');
        $this->assertSame('Topping', $group->fresh()->name);
        $this->assertSame(0, $group->products()->count());
    }

    public function test_an_attachment_made_by_someone_else_meanwhile_is_a_message_not_a_crash(): void
    {
        $product = $this->product();
        $group = $this->topping();
        $this->owner();
        $attach = fn () => DB::table('option_group_product')->insert(['product_id' => $product->id, 'option_group_id' => $group->id]);

        $form = ['products' => [$product->id]] + $this->openGroup($group);
        $this->interruptAt(QueryExecuted::class, $attach, fn ($query) => str_starts_with($this->plain($query->sql), 'select products.id') && ! str_contains($query->sql, 'order by'));
        $this->saveGroup($group, $form)->assertRedirect(route('admin.option-groups.edit', $group))->assertSessionHas('error', 'Nhóm này '.self::STALE);

        $form = ['groups' => [$group->id => ['on' => '1', 'sort_order' => '5']]] + $this->openProduct($product);
        $this->interruptAt(QueryExecuted::class, $attach, fn ($query) => str_starts_with($this->plain($query->sql), 'select * from option_group_product'));
        $this->saveProduct($product, $form)->assertRedirect(route('admin.products.edit', $product))->assertSessionHas('error', 'Món này '.self::STALE);
    }

    /** Câu SQL bỏ dấu bao tên cột, vì SQLite dùng " còn MySQL dùng `. */
    private function plain(string $sql): string
    {
        return str_replace(['"', '`'], '', $sql);
    }

    /** Chạy một lần khi sự kiện xảy ra, để giả lập người khác chen vào đúng lúc đó. */
    private function interruptAt(string $event, \Closure $action, ?\Closure $when = null): void
    {
        $done = false;
        Event::listen($event, function ($payload) use (&$done, $action, $when) {
            if (! $done && (! $when || $when($payload))) {
                $done = true;
                $action();
            }
        });
        $this->beforeApplicationDestroyed(function () use (&$done) {
            $this->assertTrue($done, 'Tình huống chen ngang chưa xảy ra, test không chứng minh được gì.');
        });
    }

    public function test_a_product_holds_at_most_ten_groups(): void
    {
        $product = $this->product('Bánh cưới');
        $groups = [];
        foreach (range(1, 10) as $i) {
            $groups[] = $group = OptionGroup::create(['name' => "Nhóm $i"]);
            $group->options()->create(['name' => 'A']);
            $this->attachGroup($product, $group);
        }
        $this->owner();

        $this->post(route('admin.option-groups.store'), $this->newGroup(['products' => [$product->id]]))
            ->assertSessionHasErrors(['products' => 'Mỗi món có tối đa 10 nhóm. Đã đủ: Bánh cưới.']);
        $this->saveProduct($product, ['own' => ['g' => $this->newGroup()]] + $this->openProduct($product))->assertSessionHasErrors('groups');
        $this->assertSame(10, $product->optionGroups()->count());

        // Nhóm đã gắn sẵn thì lưu lại được.
        $this->saveGroup($groups[0], $this->openGroup($groups[0]))->assertSessionHas('success');
        $this->saveProduct($product, $this->openProduct($product))->assertSessionHas('success');
    }

    public function test_default_is_dropped_when_the_group_cannot_have_one(): void
    {
        $this->owner();
        foreach ([['is_multiple' => '1'], ['is_required' => '0']] as $kind) {
            $this->post(route('admin.option-groups.store'), $kind + $this->newGroup(['default' => 'b']))->assertSessionHas('success');
        }
        $this->assertSame(0, Option::where('is_default', true)->count());

        $group = $this->ownGroup($this->product());
        $this->saveProduct($group->products()->first(), array_replace_recursive($this->openProduct($group->products()->first()),
            ['own' => [$group->id => ['is_multiple' => '1']]]))->assertSessionHas('success');
        $this->assertSame(0, Option::where('is_default', true)->count());
    }

    public function test_products_keep_their_own_order_when_the_group_is_saved_again(): void
    {
        [$first, $second] = [$this->product('Bánh dâu'), $this->product('Bánh xoài')];
        $group = $this->topping();
        $this->owner();

        $this->saveGroup($group, ['products' => [$first->id]] + $this->openGroup($group))->assertSessionHas('success');
        $this->assertSame(40, $first->optionGroups()->first()->pivot->sort_order);

        $this->saveGroup($group, ['sort_order' => '15', 'products' => [$first->id, $second->id]] + $this->openGroup($group))->assertSessionHas('success');
        $this->assertSame(40, $first->optionGroups()->first()->pivot->sort_order);
        $this->assertSame(15, $second->optionGroups()->first()->pivot->sort_order);

        $this->saveGroup($group, ['products' => [$second->id]] + $this->openGroup($group))->assertSessionHas('success');
        $this->assertSame([$second->id], $group->products()->pluck('products.id')->all());
    }

    public function test_an_attached_group_cannot_be_deleted(): void
    {
        [$first, $second] = [$this->product('Bánh dâu'), $this->product('Bánh xoài')];
        $group = $this->topping($first, $second);
        $this->owner();
        $this->get(route('admin.option-groups.edit', $group))->assertSee('Thay đổi này ảnh hưởng đến 2 món');

        $this->delete(route('admin.option-groups.destroy', $group))->assertSessionHas('error', fn ($message) => str_contains($message, '2 món'));
        $this->assertNotNull($group->fresh());

        $group->products()->detach();
        $this->get(route('admin.option-groups.edit', $group))->assertDontSee('Thay đổi này ảnh hưởng');
        $this->delete(route('admin.option-groups.destroy', $group))->assertSessionHas('success');
        $this->assertSame(0, OptionGroup::count() + Option::count());
    }

    public function test_staff_only_switch_shared_options(): void
    {
        $product = $this->product();
        [$group, $own] = [$this->topping($product), $this->ownGroup($product)];
        [$shared, $private] = [$group->options()->first(), $own->options()->first()];

        $this->get(route('admin.option-groups.index'))->assertRedirect(route('login'));
        foreach (['staff' => 200, 'customer' => 403] as $role => $status) {
            $this->actingAs($this->user($role));
            $this->get(route('admin.option-groups.index'))->assertStatus($status);
            $this->postJson(route('admin.options.availability', $shared), ['available' => false])->assertStatus($status);
            $this->postJson(route('admin.options.availability', $private), ['available' => false])->assertForbidden();
            $this->get(route('admin.option-groups.create'))->assertForbidden();
            $this->post(route('admin.option-groups.store'), $this->newGroup())->assertForbidden();
            $this->get(route('admin.option-groups.edit', $group))->assertForbidden();
            $this->put(route('admin.option-groups.update', $group), [])->assertForbidden();
            $this->delete(route('admin.option-groups.destroy', $group))->assertForbidden();
        }
        $this->assertFalse($shared->fresh()->is_available);
        $this->assertTrue($private->fresh()->is_available);

        $this->actingAs($this->user('staff'));
        $this->get(route('admin.option-groups.index'))->assertSee('Trân châu đen')->assertDontSee('Thêm nhóm')->assertDontSee('Dùng mẫu có sẵn')
            // Nhóm riêng chỉ hiện dạng gộp, không có công tắc của từng món.
            ->assertSee('Size · Nhỏ')->assertDontSee(route('admin.options.availability', $private));
        $this->postJson(route('admin.options.availability', $shared), [])->assertJsonValidationErrors('available');
        $this->postJson(route('admin.options.availability', $shared), ['available' => true])->assertExactJson(['is_available' => true]);

        $this->owner()->postJson(route('admin.options.availability', $private), ['available' => false])->assertOk();
    }

    public function test_presets_only_prefill_the_form(): void
    {
        $this->owner();
        $this->get(route('admin.option-groups.index'))->assertSee('?mau=size', false);
        $form = $this->formFields($this->get(route('admin.option-groups.create', ['mau' => 'size']))->assertOk()->getContent());
        $this->assertSame(0, OptionGroup::count());

        $this->post(route('admin.option-groups.store'), $form)->assertSessionHas('success');
        $group = OptionGroup::with('options')->sole();
        $this->assertSame(['Size', 10, true, false], [$group->name, $group->sort_order, $group->is_required, $group->is_multiple]);
        $this->assertSame([['Nhỏ (S)', 'Size S', 0, true], ['Vừa (M)', 'Size M', 5000, false], ['Lớn (L)', 'Size L', 10000, false]],
            $group->options->map(fn (Option $o) => [$o->name, $o->label, $o->price, $o->is_default])->all());

        foreach (['?mau=khong-co', '?mau[]=size', '?mau=size.name'] as $query) {
            $this->get(route('admin.option-groups.create').$query)->assertOk();
        }
    }

    public function test_products_save_shared_and_own_groups_together(): void
    {
        $topping = $this->topping();
        $this->owner();
        $this->post(route('admin.products.store'), $this->newProduct())->assertRedirect(route('admin.products.index'))->assertSessionHas('success');
        $product = Product::where('name', 'Trà cam')->sole();
        $this->assertSame([0, 0, 'cup', true], [$product->optionGroups()->count(), DB::table('product_sizes')->count(), $product->image_style, $product->is_featured]);

        $form = ['groups' => [$topping->id => ['on' => '1', 'sort_order' => '5']], 'own' => ['g' => $this->newGroup(['name' => 'Size', 'default' => 'b'])]] + $this->openProduct($product);
        $this->saveProduct($product, $form)->assertSessionHas('success');
        $product = $product->fresh();
        $this->assertSame([['Topping', null, 5], ['Size', $product->id, 20]],
            $product->optionGroups->map(fn ($g) => [$g->name, $g->product_id, $g->pivot->sort_order])->all());
        $this->assertSame('Vani', $product->defaultSelection()[0]['name']);
        $ids = $product->optionGroups[1]->options->modelKeys();

        $own = $product->optionGroups[1];
        $form = $this->openProduct($product);
        $form['own'][$own->id]['sort_order'] = '1';
        $form['own'][$own->id]['options'][$ids[0]]['price'] = '4000';
        $this->saveProduct($product, $form)->assertSessionHas('success');
        $product = $product->fresh();
        $this->assertSame(['Size', 'Topping'], $product->optionGroups->pluck('name')->all());
        $this->assertSame([$ids[0] => 4000, $ids[1] => 0], $own->options()->pluck('price', 'id')->all());

        $form = $this->openProduct($product);
        unset($form['own'], $form['groups'][$topping->id]['on']);
        $this->saveProduct($product, $form)->assertSessionHas('success');
        $this->assertSame(0, $product->optionGroups()->count());
        $this->assertNull($own->fresh());
        $this->assertNotNull($topping->fresh());
        $this->assertSame(0, DB::table('product_sizes')->count());

        $this->saveProduct($product, ['image_style' => 'x'] + $this->openProduct($product))->assertSessionHasErrors('image_style');
    }

    public function test_product_form_keeps_unsaved_choices_after_a_validation_error(): void
    {
        $topping = $this->topping();
        $product = $this->product();
        $this->owner();
        $form = ['name' => '', 'groups' => [$topping->id => ['on' => '1', 'sort_order' => '7']], 'image_style' => 'plate',
            'own' => ['g' => $this->newGroup(['default' => 'b'])]] + $this->openProduct($product);
        unset($form['own']['g']['form_end']);

        $refilled = $this->formFields($this->followingRedirects()->saveProduct($product, $form)->getContent());
        $this->assertSame(['on' => '1', 'sort_order' => '7'], $refilled['groups'][$topping->id]);
        $this->assertSame('plate', $refilled['image_style']);
        $this->assertSame('b', $refilled['own']['g']['default']);
        $this->assertSame(['a', 'b'], array_keys($refilled['own']['g']['options']));
        $this->assertSame('Cốt vani', $refilled['own']['g']['options']['b']['label']);
    }

    public function test_adding_an_option_opens_a_blank_row_without_javascript(): void
    {
        $group = $this->topping();
        $this->owner();
        $this->get(route('admin.option-groups.index'))->assertSee(route('admin.option-groups.edit', ['option_group' => $group, 'them' => 1]), false);

        $form = $this->formFields($this->get(route('admin.option-groups.edit', ['option_group' => $group, 'them' => 1]))->assertOk()->getContent());
        $new = array_key_last($form['options']);
        $this->assertCount(3, $form['options']);
        $form['options'][$new] = ['name' => 'Thạch', 'price' => '6000'] + $form['options'][$new];
        $this->saveGroup($group, $form)->assertSessionHas('success');
        $this->assertSame(['Trân châu đen', 'Pudding', 'Thạch'], $group->options()->pluck('name')->all());
        $this->assertTrue($group->options()->get()->last()->is_available);
    }

    public function test_product_list_names_the_blocking_group_and_keeps_its_query_count(): void
    {
        $product = $this->asDrink($this->product('Trà sữa'), ['Pudding' => 7000]);
        $this->owner();
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.products.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $one = $count();
        foreach (range(1, 14) as $i) {
            $this->asDrink($this->product("Trà $i"));
        }
        $this->assertSame($one, $count());

        $this->get(route('admin.products.index'))->assertDontSee('hết lựa chọn');
        $product->optionGroups()->where('name', 'Size')->first()->options()->update(['is_available' => false]);
        $this->get(route('admin.products.index'))->assertSee('Size: hết lựa chọn, khách chưa mua được');
    }

    public function test_old_topping_page_redirects_permanently(): void
    {
        $this->actingAs($this->user('staff'));
        $this->get('/admin/toppings')->assertStatus(301)->assertRedirect(route('admin.option-groups.index'));
    }
}
