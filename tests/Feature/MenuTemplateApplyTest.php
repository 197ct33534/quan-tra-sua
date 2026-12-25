<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\MenuTemplates;
use App\Services\OptionGroupWriter;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\PostsCartForms;
use Tests\Concerns\PostsTemplateForms;
use Tests\TestCase;

/** Tạo thực đơn từ mẫu, không đụng tới những gì quán đang có. */
class MenuTemplateApplyTest extends TestCase
{
    use PostsCartForms, PostsTemplateForms, RefreshDatabase;

    private const BUSY = 'Có người đang áp dụng mẫu. Bạn thử lại sau ít giây nhé.';

    private const TABLES = ['categories', 'products', 'option_groups', 'options', 'option_group_product'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSmallTemplates();
    }

    /** @return array<string, list<array>> */
    private function rows(): array
    {
        return array_combine(self::TABLES, array_map(fn (string $table) => DB::table($table)->get()->map(fn ($row) => (array) $row)->all(), self::TABLES));
    }

    private function assertNothingCreated(): void
    {
        $this->assertSame(array_fill_keys(self::TABLES, []), $this->rows());
    }

    private function assertRefused(TestResponse $response, string $message = self::STALE): TestResponse
    {
        return $response->assertRedirect(route('admin.menu-templates.show', 'pho'))->assertSessionHas('error', $message);
    }

    /** Nhóm dùng chung quán đang có, giống hệt nhóm trong mẫu trừ những gì `$change` sửa. */
    private function existing(string $key = 'mon-them', ?Closure $change = null): OptionGroup
    {
        $data = OptionGroupWriter::fromPreset(MenuTemplates::find('pho')['groups'][$key]);

        return app(OptionGroupWriter::class)->save(new OptionGroup, $change ? $change($data) : $data);
    }

    /** Cùng tên, thiếu một lựa chọn so với mẫu, nên chủ quán phải tự quyết định. */
    private function different(): OptionGroup
    {
        return $this->existing(change: function (array $data) {
            unset($data['options'][2]);

            return $data;
        });
    }

    private function category(string $name, bool $active = true, int $order = 0): Category
    {
        return Category::create(['name' => $name, 'slug' => uniqid(), 'is_active' => $active, 'sort_order' => $order]);
    }

    /** @return array<string, list<string>> Tên món => tên nhóm theo thứ tự khách thấy. */
    private function menu(): array
    {
        return Product::with('optionGroups')->orderBy('id')->get()->mapWithKeys(fn (Product $product) => [$product->name => $product->optionGroups->pluck('name')->all()])->all();
    }

    public function test_an_empty_shop_gets_the_whole_template(): void
    {
        $this->as('admin')->apply()->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors()->assertSessionMissing('warning')
            ->assertSessionHas('success', 'Đã tạo 3 món, 2 danh mục và 3 nhóm lựa chọn từ mẫu Phở, bún.');

        $this->assertSame([['Phở', 'pho', 'ember', 10, true], ['Bún', 'bun', 'yolk', 20, true]],
            Category::orderBy('id')->get()->map(fn (Category $c) => [$c->name, $c->slug, $c->tone, $c->sort_order, $c->is_active])->all());
        $this->assertSame([['Phở bò', 'pho-bo', 50000, 'plate', 10, false, 'Phở'], ['Phở gà', 'pho-ga', 45000, 'plate', 20, false, 'Phở'], ['Bún riêu', 'bun-rieu', 40000, 'default', 10, false, 'Bún']],
            Product::with('category')->orderBy('id')->get()->map(fn (Product $p) => [$p->name, $p->slug, $p->price, $p->image_style, $p->sort_order, $p->is_available, $p->category->name])->all());
        $this->assertSame(['Phở bò' => ['Độ cay', 'Cỡ tô', 'Món thêm'], 'Phở gà' => ['Cỡ tô'], 'Bún riêu' => ['Cỡ tô', 'Món thêm']], $this->menu());

        [$beef, $chicken, $crab] = Product::with('optionGroups.options')->orderBy('id')->get()->all();
        $this->assertSame([10, 20, 30], $beef->optionGroups->map(fn (OptionGroup $group) => (int) $group->pivot->sort_order)->all());
        $this->assertSame([$beef->id, $chicken->id, $crab->id], OptionGroup::where('name', 'Cỡ tô')->orderBy('id')->pluck('product_id')->all());
        $this->assertSame(['Độ cay', 'Món thêm'], OptionGroup::shared()->orderBy('id')->pluck('name')->all());
        $this->assertSame($beef->optionGroups[2]->id, $crab->optionGroups[1]->id);
        $this->assertSame([true, false, 3, 30], array_values($beef->optionGroups[2]->only(['is_multiple', 'is_required', 'max_select', 'sort_order'])));
        $this->assertSame([['Trứng chần', null, 5000, true, false, 10], ['Quẩy', 'Thêm quẩy', 5000, true, false, 20], ['Bò viên', null, 10000, true, false, 30]],
            $beef->optionGroups[2]->options->map(fn (Option $o) => [$o->name, $o->label, $o->price, $o->is_available, $o->is_default, $o->sort_order])->all());
        foreach ([$beef, $chicken, $crab] as $product) {
            $this->assertSame('Tô thường', $product->optionGroups->firstWhere('name', 'Cỡ tô')->defaultOption()?->name);
        }
    }

    public static function leftOut(): array
    {
        return [
            'một món' => [fn (array &$form) => $form['products']['pho-ga']['on'] = '0',
                ['Phở bò' => ['Độ cay', 'Cỡ tô', 'Món thêm'], 'Bún riêu' => ['Cỡ tô', 'Món thêm']], ['Phở', 'Bún'], ['Độ cay', 'Món thêm'], '2 món, 2 danh mục và 3 nhóm lựa chọn'],
            'cả một danh mục' => [fn (array &$form) => $form['products']['bun-rieu']['on'] = '0',
                ['Phở bò' => ['Độ cay', 'Cỡ tô', 'Món thêm'], 'Phở gà' => ['Cỡ tô']], ['Phở'], ['Độ cay', 'Món thêm'], '2 món, 1 danh mục và 3 nhóm lựa chọn'],
            'nhóm dùng chung không còn ai dùng' => [fn (array &$form) => $form['products']['pho-bo']['on'] = $form['products']['bun-rieu']['on'] = '0',
                ['Phở gà' => ['Cỡ tô']], ['Phở'], [], '1 món, 1 danh mục và 1 nhóm lựa chọn'],
            'một nhóm riêng' => [fn (array &$form) => $form['groups']['to']['use'] = 'none',
                ['Phở bò' => ['Độ cay', 'Món thêm'], 'Phở gà' => [], 'Bún riêu' => ['Món thêm']], ['Phở', 'Bún'], ['Độ cay', 'Món thêm'], '3 món, 2 danh mục và 2 nhóm lựa chọn'],
            'mọi nhóm' => [fn (array &$form) => $form['groups'] = array_fill_keys(['to', 'do-cay', 'mon-them'], ['use' => 'none']),
                ['Phở bò' => [], 'Phở gà' => [], 'Bún riêu' => []], ['Phở', 'Bún'], [], '3 món và 2 danh mục'],
        ];
    }

    #[DataProvider('leftOut')]
    public function test_what_is_left_out_is_not_created(Closure $change, array $menu, array $categories, array $shared, string $created): void
    {
        $form = $this->templateForm();
        $change($form);

        $this->as('admin')->apply($form)->assertSessionHas('success', "Đã tạo $created từ mẫu Phở, bún.");
        $this->assertSame($menu, $this->menu());
        $this->assertSame($categories, Category::orderBy('id')->pluck('name')->all());
        $this->assertSame($shared, OptionGroup::shared()->orderBy('id')->pluck('name')->all());
    }

    public function test_only_prices_can_be_changed(): void
    {
        $form = $this->templateForm();
        $form['products']['pho-bo'] = ['on' => '1', 'price' => '55000', 'name' => 'Phở đặc biệt', 'is_available' => '1'];
        $form['groups']['to']['prices']['to-lon'] = '12000';
        $form['groups']['mon-them'] = ['name' => 'Tên khác', 'label' => 'x', 'options' => [['name' => 'Lạ', 'price' => 1]]] + $form['groups']['mon-them'];
        $form['groups']['mon-them']['prices']['la'] = '1';
        $form['products']['mon-la'] = ['on' => '1', 'price' => '1'];
        $form['groups']['la'] = ['use' => 'new'];

        $this->as('admin')->apply($form)->assertSessionHas('success');
        $this->assertSame(['Phở bò' => 55000, 'Phở gà' => 45000, 'Bún riêu' => 40000], Product::orderBy('id')->pluck('price', 'name')->all());
        $this->assertSame([12000, 12000, 12000], Option::where('name', 'Tô lớn')->pluck('price')->all());
        $this->assertSame(['Độ cay', 'Món thêm'], OptionGroup::shared()->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Trứng chần', 'Quẩy', 'Bò viên'], OptionGroup::firstWhere('name', 'Món thêm')->options->pluck('name')->all());
        $this->assertFalse(Product::where('is_available', true)->exists());
    }

    public function test_nothing_the_shop_already_has_is_changed(): void
    {
        $hidden = $this->category('BÚN', active: false, order: 70);
        $kept = $this->category('Món khác')->products()->create(['name' => 'phở  gà', 'slug' => 'pho-ga', 'price' => 99000, 'is_available' => true, 'sort_order' => 5]);
        $same = $this->existing('do-cay', fn (array $data) => ['options' => [['price' => 3000] + $data['options'][0]] + $data['options']] + $data);
        $different = $this->different();
        $own = app(OptionGroupWriter::class)->save(new OptionGroup(['product_id' => $kept->id]), OptionGroupWriter::fromPreset(MenuTemplates::find('pho')['groups']['to']));
        $kept->optionGroups()->attach([$own->id => ['sort_order' => 10], $different->id => ['sort_order' => 20]]);
        DB::table('products')->update(['updated_at' => '2026-01-01 00:00:00']);
        $before = $this->rows();

        $form = $this->templateForm();
        $this->assertSame([(string) $same->id, false], [$form['groups']['do-cay']['use'], isset($form['groups']['mon-them']['use'])]);
        $form['groups']['mon-them']['use'] = 'new';
        // Đang dùng nhóm có sẵn thì mọi thứ gửi kèm cho nhóm mới đều bị bỏ qua, kể cả khi sai.
        $form['groups']['do-cay']['prices']['cay-it'] = '-1';
        $form['groups']['do-cay']['name'] = '';
        $this->as('admin')->apply($form)->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã tạo 2 món, 1 danh mục và 2 nhóm lựa chọn từ mẫu Phở, bún.');

        foreach ($before as $table => $rows) {
            $after = $this->rows()[$table];
            foreach ($rows as $row) {
                $this->assertContains($row, $after, $table);
            }
        }
        $this->assertSame(['phở  gà' => ['Cỡ tô', 'Món thêm'], 'Phở bò' => ['Độ cay', 'Cỡ tô', 'Món thêm (Phở, bún)'], 'Bún riêu' => ['Cỡ tô', 'Món thêm (Phở, bún)']], $this->menu());
        $this->assertSame($same->id, Product::firstWhere('name', 'Phở bò')->optionGroups[0]->id);
        $this->assertSame($hidden->id, Product::firstWhere('name', 'Bún riêu')->category_id);
        $this->assertSame(80, Category::firstWhere('name', 'Phở')->sort_order);
    }

    public function test_a_taken_group_name_has_three_ways_out(): void
    {
        $theirs = $this->different();
        $this->as('admin');
        foreach ([
            [['use' => (string) $theirs->id], 'Món thêm', 0],
            [['use' => 'new', 'name' => ' Món thêm cho phở '], 'Món thêm cho phở', 1],
            [['use' => 'none'], null, 0],
        ] as [$choice, $name, $created]) {
            $form = $this->templateForm();
            $form['groups']['mon-them'] = $choice + $form['groups']['mon-them'];
            $this->apply($form)->assertSessionHasNoErrors()->assertSessionHas('success');

            $groups = Product::firstWhere('name', 'Bún riêu')->optionGroups;
            $this->assertSame(array_values(array_filter(['Cỡ tô', $name])), $groups->pluck('name')->all());
            $this->assertSame($name && ! $created, $groups->contains('id', $theirs->id));
            $this->assertSame(1 + $created, OptionGroup::shared()->where('name', 'like', 'Món thêm%')->count());
            Product::query()->delete();
            Category::query()->delete();
            OptionGroup::whereKeyNot($theirs->id)->delete();
        }
    }

    public function test_an_undecided_group_is_an_error_only_when_a_product_uses_it(): void
    {
        $this->different();
        $form = $this->templateForm();
        $error = ['groups.mon-them.use' => 'Quán đã có nhóm Món thêm. Bạn chọn dùng nhóm đang có, tạo nhóm mới hoặc không dùng nhé.'];
        $this->as('admin');

        $this->apply($form)->assertRedirect(route('admin.menu-templates.show', 'pho'))->assertSessionHasErrors($error);
        $form['groups']['mon-them']['use'] = '999999';
        $this->apply($form)->assertSessionHasErrors($error);
        // Báo cùng lúc với lỗi khác, để chủ quán không phải sửa từng lượt.
        $this->apply(array_replace_recursive($form, ['products' => ['pho-ga' => ['price' => 'x']]]))->assertSessionHasErrors([...array_keys($error), 'products.pho-ga.price']);
        $this->assertSame(0, Product::count());

        $form['products']['pho-bo']['on'] = $form['products']['bun-rieu']['on'] = '0';
        $this->apply($form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['Phở gà' => ['Cỡ tô']], $this->menu());
    }

    public static function badNames(): array
    {
        return [
            'trống' => ['', 'Vui lòng nhập tên nhóm.'],
            'quá 60 ký tự' => [str_repeat('ă', 61), 'Tên nhóm có tối đa 60 ký tự.'],
            'sai kiểu' => [['x'], 'Tên nhóm phải là văn bản.'],
            'vẫn trùng nhóm đó' => ['món  THÊM', 'Tên "món  THÊM" đã có nhóm khác dùng. Bạn đặt tên khác nhé.'],
            'trùng nhóm khác của quán' => ['nước chấm', 'Tên "nước chấm" đã có nhóm khác dùng. Bạn đặt tên khác nhé.'],
            'trùng nhóm sắp tạo' => ['độ cay', 'Tên "độ cay" đã có nhóm khác dùng. Bạn đặt tên khác nhé.'],
        ];
    }

    #[DataProvider('badNames')]
    public function test_a_new_group_needs_a_name_of_its_own(mixed $name, string $error): void
    {
        $this->different();
        OptionGroup::create(['name' => 'Nước chấm']);
        $form = $this->templateForm();
        $form['groups']['mon-them'] = ['use' => 'new', 'name' => $name] + $form['groups']['mon-them'];
        $this->as('admin');

        $this->apply($form)->assertSessionHasErrors(['groups.mon-them.name' => $error]);
        $this->assertCount(1, session('errors')->get('groups.mon-them.name'));
        $this->assertSame(0, Product::count());

        // Không món nào dùng nhóm đó thì tên không cần đúng.
        $form['products']['pho-bo']['on'] = $form['products']['bun-rieu']['on'] = '0';
        $this->apply($form)->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_two_new_groups_cannot_share_a_name(): void
    {
        $this->different();
        $this->existing('do-cay', fn (array $data) => ['is_required' => false, 'default' => null] + $data);
        $form = $this->templateForm();
        foreach (['do-cay', 'mon-them'] as $key) {
            $form['groups'][$key] = ['use' => 'new', 'name' => $key === 'do-cay' ? 'Gia vị' : 'gia  vị'] + $form['groups'][$key];
        }

        $this->as('admin')->apply($form)->assertSessionHasErrors('groups.mon-them.name')->assertSessionDoesntHaveErrors('groups.do-cay.name');
        $this->assertSame(0, Product::count());
    }

    public static function badPrices(): array
    {
        return [
            'giá trống' => ['products.pho-bo.price', '', 'Vui lòng nhập giá Phở bò.'],
            'giá âm' => ['products.pho-bo.price', '-1', 'Giá Phở bò phải từ 0 trở lên.'],
            'giá là chữ' => ['products.pho-bo.price', '50k', 'Giá Phở bò chưa đúng, bạn nhập chỉ chữ số, ví dụ 55000.'],
            'giá quá lớn' => ['products.pho-bo.price', '10000000000', 'Giá Phở bò tối đa là 9999999999.'],
            'phụ thu trống' => ['groups.to.prices.to-lon', '', 'Vui lòng nhập phụ thu Tô lớn của nhóm Cỡ tô.'],
            'phụ thu âm' => ['groups.mon-them.prices.quay', '-1', 'Phụ thu Quẩy của nhóm Món thêm phải từ 0 trở lên.'],
            'phụ thu là chữ' => ['groups.to.prices.to-lon', '5.5', 'Phụ thu Tô lớn của nhóm Cỡ tô chưa đúng, bạn nhập chỉ chữ số, ví dụ 55000.'],
            'phụ thu quá lớn' => ['groups.to.prices.to-lon', '1000000000', 'Phụ thu Tô lớn của nhóm Cỡ tô tối đa là 999999999.'],
        ];
    }

    #[DataProvider('badPrices')]
    public function test_a_wrong_price_is_reported_where_it_is_and_nothing_typed_is_lost(string $field, string $value, string $error): void
    {
        $form = $this->templateForm();
        $form['products']['pho-ga'] = ['on' => '0', 'price' => '47000'];
        data_set($form, $field, $value);

        $this->as('admin')->apply($form)->assertRedirect(route('admin.menu-templates.show', 'pho'))->assertSessionHasErrors([$field => $error]);
        $this->assertCount(1, session('errors')->all());
        $this->assertSame(['on' => '0', 'price' => '47000'], session()->getOldInput('products.pho-ga'));
        $this->assertEquals($value === '' ? null : $value, session()->getOldInput($field));
        $this->assertNothingCreated();
    }

    public function test_prices_nobody_will_use_are_not_checked(): void
    {
        $form = $this->templateForm();
        $form['products']['bun-rieu'] = ['on' => '0', 'price' => 'x'];
        $form['groups']['to'] = ['use' => 'none', 'prices' => ['to-thuong' => '', 'to-lon' => 'x']];
        $form['products']['pho-bo']['on'] = '0'; // món cuối cùng dùng Độ cay và Món thêm
        $form['groups']['mon-them']['prices']['quay'] = '-5';

        $this->as('admin')->apply($form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['Phở gà' => []], $this->menu());
    }

    public function test_forms_with_nothing_chosen_or_with_missing_parts_are_refused(): void
    {
        $form = $this->templateForm();
        $this->as('admin');

        $none = $form;
        foreach ($none['products'] as &$row) {
            $row['on'] = '0';
        }
        $this->apply($none)->assertRedirect(route('admin.menu-templates.show', 'pho'))->assertSessionHasErrors(['products' => 'Bạn chưa chọn món nào.']);
        $this->assertCount(1, session('errors')->all());

        $this->assertRefused($this->apply(array_diff_key($form, ['form_end' => 1])), 'Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.')->assertSessionMissing('_old_input');
        foreach (['products', 'groups'] as $block) {
            foreach ([array_diff_key($form, [$block => 1]), [$block => 'x'] + $form] as $broken) {
                $this->assertRefused($this->apply($broken), 'Form gửi lên bị thiếu dữ liệu. Chưa có gì được lưu.')->assertSessionMissing('_old_input');
            }
        }
        $this->apply(array_replace_recursive($form, ['products' => ['pho-bo' => 'x']]))->assertSessionHasErrors('products.pho-bo.price');
        $this->assertNothingCreated();
    }

    public function test_only_the_owner_can_apply_a_template_that_exists(): void
    {
        $form = $this->templateForm();
        $this->apply($form)->assertRedirect(route('login'));
        foreach (['customer', 'staff'] as $role) {
            $this->as($role)->apply($form)->assertForbidden();
        }
        $this->as('admin');
        foreach (['la', 'pho.name'] as $key) {
            $this->post(route('admin.menu-templates.store', $key), $form)->assertNotFound();
        }
        $this->assertNothingCreated();
    }

    /** Mỗi trường hợp chỉ có đúng một thay đổi, để không trường hợp nào bị từ chối nhờ lý do của trường hợp khác. */
    public static function changesBySomeoneElse(): array
    {
        return [
            'thêm món trùng tên' => [fn (self $test) => $test->category('Khác')->products()->create(['name' => 'Phở gà', 'slug' => 'x', 'price' => 1])],
            'thêm danh mục trùng tên' => [fn (self $test) => $test->category('Bún')],
            'thêm nhóm trùng tên' => [fn (self $test) => $test->existing()],
            'mẫu vừa được cập nhật' => [function () {
                $groups = config('menu_templates.pho.groups');
                $groups['mon-them']['options'] = array_reverse($groups['mon-them']['options']);
                config()->set('menu_templates.pho.groups', $groups);
            }],
            'thiếu version' => [function (self $test, array &$form) {
                unset($form['version']);
            }],
        ];
    }

    #[DataProvider('changesBySomeoneElse')]
    public function test_a_menu_changed_by_someone_else_is_refused_and_typed_prices_are_kept(Closure $change): void
    {
        $this->as('admin');
        $form = $this->templateForm();
        $form['products']['pho-bo']['price'] = '61000';
        $form['products']['bun-rieu']['on'] = '0';
        $form['groups']['mon-them']['prices']['quay'] = '7000';
        $form['products']['pho-ga']['price'] = 'x'; // xem lại danh sách trước đã, sửa giá sau
        $change($this, $form);
        $before = $this->rows();

        $this->assertRefused($this->apply($form));
        $this->assertSame($before, $this->rows());
        $old = session()->getOldInput();
        // Mã cũ được giữ để trang mở lại biết lựa chọn nào có từ trước khi thực đơn đổi.
        $this->assertSame([$form['version'] ?? null, '61000', '0', '7000', '1'],
            [$old['version'] ?? null, $old['products']['pho-bo']['price'], $old['products']['bun-rieu']['on'], $old['groups']['mon-them']['prices']['quay'], $old['form_end']]);

        $again = $this->templateForm(old: $old);
        $again['products'] = ['pho-ga' => ['on' => '0']] + $again['products'];
        $this->apply($again)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(61000, Product::firstWhere('name', 'Phở bò')->price);
        $this->assertFalse(Product::where('name', 'Bún riêu')->exists());
    }

    /** Nhóm được chọn sẵn vì tương đương với mẫu; hết tương đương thì lựa chọn đó không còn là ý của chủ quán. */
    public function test_a_reused_group_that_changed_must_be_chosen_again(): void
    {
        $group = $this->existing();
        $this->as('admin');
        $form = $this->templateForm();
        $this->assertSame((string) $group->id, $form['groups']['mon-them']['use']);
        $group->options()->where('name', 'Bò viên')->delete();

        $this->assertRefused($this->apply($form));
        $again = $this->templateForm(old: session()->getOldInput());
        $this->assertNotSame($form['version'], $again['version']);
        $this->apply($again)->assertSessionHasErrors('groups.mon-them.use');
        $this->assertSame(0, Product::count());

        $again['groups']['mon-them']['use'] = (string) $group->id;
        $this->apply($again)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(Product::firstWhere('name', 'Bún riêu')->optionGroups->contains($group));
    }

    public function test_sending_the_same_form_twice_creates_one_menu(): void
    {
        $form = $this->templateForm();
        $this->as('admin')->apply($form)->assertSessionHas('success');
        $once = $this->rows();

        $this->assertRefused($this->apply($form));
        $this->assertSame($once, $this->rows());
        $this->apply()->assertSessionHasErrors(['products' => 'Bạn chưa chọn món nào.']);
    }

    public function test_selling_at_once_skips_what_cannot_be_ordered(): void
    {
        $this->category('Bún', active: false);
        $spicy = $this->existing('do-cay');
        $spicy->options()->where('is_default', true)->update(['is_available' => false]);
        $this->as('admin')->apply(['open' => '1'] + $this->templateForm())
            ->assertSessionHas('success', 'Đã tạo 3 món, 1 danh mục và 2 nhóm lựa chọn từ mẫu Phở, bún.')
            ->assertSessionHas('warning', '1 món chưa bán được. Bạn xem lý do ở khung bên dưới nhé.');
        $this->get(route('admin.products.index'))->assertSeeText('Bún riêu chưa bán được: danh mục Bún đang ẩn.');
        $this->assertSame(['Phở bò' => true, 'Phở gà' => true, 'Bún riêu' => false], Product::orderBy('id')->pluck('is_available', 'name')->all());

        [$beef, $chicken] = Product::orderBy('id')->take(2)->get()->all();
        $this->assertSame(['choose', 'ready'], [$beef->canQuickAdd() ? 'ready' : 'choose', $chicken->canQuickAdd() ? 'ready' : 'choose']);
        $this->post(route('cart.add'), $this->itemForm($beef, ['Cay ít']))->assertSessionHasNoErrors();
        $this->post(route('cart.add'), $this->quickForm($chicken))->assertSessionHasNoErrors();
        $this->get(route('cart.index'))->assertSeeTextInOrder(['Phở bò', 'Phở gà'])->assertSeeText('95.000đ');
    }

    public function test_blocked_products_are_counted_and_explained_even_when_not_selling_yet(): void
    {
        $spicy = $this->existing('do-cay');
        $spicy->options()->update(['is_available' => false]);
        $this->category('Phở', active: false);

        $this->as('admin')->apply()->assertSessionHas('warning', '2 món chưa bán được. Bạn xem lý do ở khung bên dưới nhé.');
        $this->get(route('admin.products.index'))->assertSeeTextInOrder(['Phở bò chưa bán được: nhóm Độ cay đã hết mọi lựa chọn.', 'Phở gà chưa bán được: danh mục Phở đang ẩn.']);
    }

    public function test_a_failure_halfway_leaves_nothing_behind(): void
    {
        $this->as('admin');
        $form = $this->templateForm();
        Product::creating(fn (Product $product) => $product->name === 'Bún riêu' ? throw new RuntimeException('hỏng') : null);

        $this->apply($form)->assertStatus(500);
        $this->assertNothingCreated();
        $this->assertNull(DB::table('settings')->where('key', 'menu_template_pending')->value('value'));
        $this->assertTrue(Cache::lock('menu-template', 5)->get());
    }

    public function test_taken_slugs_get_a_number(): void
    {
        $old = $this->category('Khác')->products()->create(['name' => 'Phố bơ', 'slug' => 'pho-bo', 'price' => 1]);
        Category::create(['name' => 'Bùn', 'slug' => 'bun']);
        config()->set('menu_templates.pho.categories.pho.products.pho-ga-2', ['name' => 'Phổ gá', 'price' => 1000, 'groups' => []]);

        $this->as('admin')->apply()->assertSessionHas('success');
        $this->assertSame(['Phở bò' => 'pho-bo-1', 'Phở gà' => 'pho-ga', 'Phổ gá' => 'pho-ga-1', 'Bún riêu' => 'bun-rieu'], Product::whereKeyNot($old->id)->orderBy('id')->pluck('slug', 'name')->all());
        $this->assertSame('bun-1', Category::latest('id')->value('slug')); // MySQL tìm "Bún" ra cả "Bùn"
    }

    /** Form món và form danh mục không lấy khóa của mẫu, nên vẫn có thể lấy mất slug giữa lúc hỏi và lúc ghi. */
    public function test_a_slug_taken_while_saving_refuses_the_whole_menu(): void
    {
        $this->as('admin');
        $form = $this->templateForm();
        $form['products']['pho-bo']['price'] = '61000';
        $this->interruptAt(QueryExecuted::class, fn () => Product::insert(['category_id' => Category::value('id'), 'name' => 'Bun rieu', 'slug' => 'bun-rieu', 'price' => 1]),
            fn (QueryExecuted $query) => str_contains($query->sql, 'exists') && in_array('bun-rieu', $query->bindings, true));

        $this->assertRefused($this->apply($form));
        $this->assertNothingCreated();
        $this->assertSame('61000', session()->getOldInput('products.pho-bo.price'));
    }

    public function test_waiting_too_long_for_another_owner_creates_nothing(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $this->as('admin');
        $form = $this->templateForm();
        $form['products']['pho-bo']['price'] = '61000';
        $lock = Cache::lock('menu-template', 30);
        $lock->get();
        $start = now();

        $this->assertRefused($this->apply($form), self::BUSY);
        $this->assertEqualsWithDelta(10, $start->diffInSeconds(now()), 1);
        $this->assertSame('61000', session()->getOldInput('products.pho-bo.price'));
        $this->assertNothingCreated();

        $lock->release();
        $this->apply($form)->assertSessionHas('success');
    }

    /** Nhả khóa trước khi giao dịch xong thì người đang chờ dựng lại thực đơn mà chưa thấy các món vừa tạo. */
    public function test_the_lock_is_held_from_before_the_transaction_until_after_it(): void
    {
        $this->as('admin');
        $form = $this->templateForm();
        $held = [];
        foreach ([TransactionBeginning::class, TransactionCommitted::class] as $event) {
            Event::listen($event, function () use (&$held, $event) {
                $probe = Cache::lock('menu-template', 30);
                $held[$event][] = ! $probe->get();
                $probe->release();
            });
        }

        $this->apply($form)->assertSessionHas('success');
        $this->assertTrue($held[TransactionBeginning::class][0], 'lúc mở giao dịch');
        $this->assertTrue(end($held[TransactionCommitted::class]), 'lúc giao dịch vừa xong');
        $this->assertTrue(Cache::lock('menu-template', 5)->get(), 'sau khi trả lời');
    }

    /** Câu đọc thường đầu tiên trong giao dịch chốt ảnh chụp dữ liệu của MySQL, và SQLite không cho thấy lỗi này. */
    public function test_reused_groups_and_categories_are_locked_before_anything_is_read(): void
    {
        $group = $this->existing();
        $category = $this->category('Phở');
        $this->as('admin');
        $form = $this->templateForm();
        $queries = null;
        Event::listen(TransactionBeginning::class, function () use (&$queries) {
            $queries ??= [];
        });
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if ($queries !== null) {
                $queries[] = [$this->plain($query->sql), $query->bindings];
            }
        });

        $this->apply($form)->assertSessionHas('success');
        $lock = DB::getDriverName() === 'mysql' ? ' lock in share mode' : ''; // SQLite không có khóa dòng
        $this->assertSame([
            ["select id from option_groups where option_groups.id in ($group->id) order by id asc$lock", []],
            ["select id from categories where categories.id in ($category->id) order by id asc$lock", []],
        ], array_slice($queries, 0, 2));
    }

    public function test_the_menu_is_read_again_after_the_lock_is_taken(): void
    {
        $this->as('admin');
        $form = $this->templateForm();
        $this->interruptAt(TransactionBeginning::class, fn () => $this->category('Khác')->products()->create(['name' => 'Phở bò', 'slug' => 'x', 'price' => 1]));

        $this->assertRefused($this->apply($form));
        $this->assertFalse(Product::where('name', 'Bún riêu')->exists());
    }

    /** Tên nhóm mới là chữ tự do nên không nằm trong mã phiên bản, phải tự kiểm tra lại. */
    public function test_a_new_group_name_taken_at_the_last_moment_is_reported(): void
    {
        $this->different();
        $this->as('admin');
        $form = $this->templateForm();
        $form['groups']['mon-them']['use'] = 'new';
        $this->interruptAt(TransactionBeginning::class, fn () => OptionGroup::create(['name' => $form['groups']['mon-them']['name']]));

        $this->apply($form)->assertRedirect(route('admin.menu-templates.show', 'pho'))->assertSessionHasErrors('groups.mon-them.name');
        $this->assertSame(0, Product::count());
        $this->assertSame('50000', session()->getOldInput('products.pho-bo.price'));
    }

    public function test_new_products_come_after_the_ones_already_in_the_category(): void
    {
        $category = $this->category('Phở');
        foreach (['Phở đặc biệt' => 0, 'Phở sốt vang' => 35] as $name => $order) {
            $category->products()->create(['name' => $name, 'slug' => uniqid(), 'price' => 1, 'sort_order' => $order]);
        }

        $this->as('admin')->apply()->assertSessionHas('success');
        $this->assertSame(['Phở đặc biệt' => 0, 'Phở sốt vang' => 35, 'Phở bò' => 45, 'Phở gà' => 55, 'Bún riêu' => 10], Product::orderBy('id')->pluck('sort_order', 'name')->all());
    }

    /** Form món và form danh mục cho nhập tới 2147483647, là hết cỡ của cột. */
    public function test_the_order_stays_in_range_when_the_last_one_is_already_at_the_limit(): void
    {
        $this->category('Phở', order: 2147483640)->products()->create(['name' => 'Phở đặc biệt', 'slug' => 'x', 'price' => 1, 'sort_order' => 2147483647]);

        $this->as('admin')->apply()->assertSessionHas('success');
        $this->assertSame(2147483647, Category::firstWhere('name', 'Bún')->sort_order);
        $this->assertSame(2147483647, Product::firstWhere('name', 'Phở bò')->sort_order);
    }
}
