<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\MenuDraft;
use App\Services\MenuTemplates;
use App\Services\OptionGroupWriter;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;
use Normalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $option = fn (string $name, int $price = 0, bool $default = false, ?string $label = null) => ['name' => $name, 'label' => $label, 'price' => $price, 'is_default' => $default];
        $group = fn (string $name, bool $multiple, array $options, ?int $max = null) => [
            'name' => $name, 'is_multiple' => $multiple, 'is_required' => ! $multiple, 'max_select' => $max, 'sort_order' => 10, 'options' => $options,
        ];
        config()->set('menu_templates', [
            'pizza' => [
                'name' => 'Pizza', 'sort_order' => 50,
                'groups' => [
                    'size' => ['own' => true] + $group('Size', false, [$option('Nhỏ 20 cm', 0, true), $option('Lớn 30 cm', 60000)]),
                    'de' => $group('Đế bánh', false, [$option('Đế mỏng', 5000, true), $option('Viền phô mai', 20000)]),
                ],
                'categories' => [
                    'pizza' => ['name' => 'Pizza', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
                        'pizza-bo' => ['name' => 'Pizza bò', 'price' => 90000, 'groups' => ['size', 'de']],
                        'khoai-tay' => ['name' => 'Khoai tây chiên', 'price' => 30000, 'groups' => []],
                    ]],
                ],
            ],
            'pho' => [
                'name' => 'Phở, bún', 'sort_order' => 30,
                'groups' => [
                    'to' => ['own' => true] + $group('Cỡ tô', false, [$option('Tô thường', 0, true), $option('Tô lớn', 10000)]),
                    'do-cay' => 'do-cay',
                    'mon-them' => $group('Món thêm', true, [$option('Trứng chần', 5000), $option('Quẩy', 5000, label: 'Thêm quẩy'), $option('Bò viên', 10000)], 3),
                ],
                'categories' => [
                    'pho' => ['name' => 'Phở', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
                        // Độ cay đứng trước dù khai báo sau: khách thấy theo thứ tự ghi ở món.
                        'pho-bo' => ['name' => 'Phở bò', 'price' => 50000, 'groups' => ['do-cay', 'to', 'mon-them']],
                        'pho-ga' => ['name' => 'Phở gà', 'price' => 45000, 'groups' => ['to']],
                    ]],
                    'bun' => ['name' => 'Bún', 'tone' => 'yolk', 'image_style' => 'default', 'products' => [
                        'bun-rieu' => ['name' => 'Bún riêu', 'price' => 40000, 'groups' => ['to', 'mon-them']],
                    ]],
                ],
            ],
        ]);
    }

    private function draft(?array $input = null, string $key = 'pho'): MenuDraft
    {
        return new MenuDraft($key, MenuTemplates::find($key), $input);
    }

    /** Form gửi từ trang vừa mở, chưa có gì đổi kể từ lúc đó. */
    private function submit(array $input): MenuDraft
    {
        return $this->draft($input + ['version' => $this->draft()->version()]);
    }

    private function product(MenuDraft $draft, string $key): array
    {
        return Arr::collapse(array_column($draft->categories(), 'products'))[$key];
    }

    /** Nhóm dùng chung quán đang có, giống hệt nhóm trong mẫu trừ những gì `$change` sửa. */
    private function existing(string $key = 'mon-them', ?Closure $change = null): OptionGroup
    {
        $data = OptionGroupWriter::fromPreset(MenuTemplates::find('pho')['groups'][$key]);

        return app(OptionGroupWriter::class)->save(new OptionGroup, $change ? $change($data) : $data)->load('options');
    }

    private function category(string $name, bool $active = true): Category
    {
        return Category::create(['name' => $name, 'slug' => uniqid(), 'is_active' => $active]);
    }

    private function addProduct(string $name, ?Category $category = null): Product
    {
        return ($category ?? $this->category('Khác'))->products()->create(['name' => $name, 'slug' => uniqid(), 'price' => 1000]);
    }

    public function test_presets_are_saved_available_with_exactly_one_default(): void
    {
        foreach (config('option_presets') as $preset) {
            $group = app(OptionGroupWriter::class)->save(new OptionGroup, OptionGroupWriter::fromPreset($preset));

            $this->assertSame([$preset['name'], false, true, $preset['sort_order']], [$group->name, $group->is_multiple, $group->is_required, $group->sort_order]);
            $this->assertSame(
                array_map(fn ($option, $i) => [$option['name'], $option['label'], $option['price'], $option['is_default'], true, ($i + 1) * 10], $preset['options'], array_keys($preset['options'])),
                $group->options->map(fn (Option $o) => [$o->name, $o->label, $o->price, $o->is_default, $o->is_available, $o->sort_order])->all(),
            );
            $this->assertCount(1, $group->options->where('is_default', true));
        }
    }

    public function test_default_is_found_when_only_one_option_mentions_it(): void
    {
        $data = OptionGroupWriter::fromPreset(['name' => 'Nhân', 'is_multiple' => false, 'is_required' => true, 'options' => [
            ['name' => 'Dâu', 'price' => 0], ['name' => 'Xoài', 'price' => 0, 'is_default' => true],
        ]]);

        $this->assertSame('Xoài', OptionGroupWriter::draft($data)->defaultOption()->name);
    }

    public function test_templates_are_sorted_and_named_groups_come_from_option_presets(): void
    {
        $this->assertSame(['pho', 'pizza'], array_keys(MenuTemplates::all()));
        $this->assertSame(config('option_presets')['do-cay'], MenuTemplates::find('pho')['groups']['do-cay']);
        $this->assertNull(MenuTemplates::find('pho.name'));
        config()->offsetUnset('menu_templates');
        $this->assertSame([], MenuTemplates::all());
    }

    public function test_an_empty_shop_starts_with_every_product_chosen_and_ready(): void
    {
        $draft = $this->draft();

        $this->assertSame(['to' => 'new', 'do-cay' => 'new', 'mon-them' => 'new'], array_column($draft->groups(), 'use', 'key'));
        $this->assertSame(['to' => true, 'do-cay' => false, 'mon-them' => false], array_column($draft->groups(), 'own', 'key'));
        $this->assertSame([true, true, true], array_column($draft->groups(), 'needed'));
        $this->assertSame(['pho' => 'Phở', 'bun' => 'Bún'], array_column($draft->categories(), 'name', 'key'));
        $this->assertSame([null, null], array_column($draft->categories(), 'existing'));
        foreach (['pho-bo', 'pho-ga', 'bun-rieu'] as $key) {
            $row = $this->product($draft, $key);
            $this->assertSame([$key, false, true, 'ready', 'Thêm nhanh được'], [$row['key'], $row['exists'], $row['on'], $row['state'], $row['reason']]);
            $this->assertFalse($row['product']->exists);
        }
        $pho = $this->product($draft, 'pho-bo')['product'];
        $this->assertSame(['Phở bò', 50000, 'plate', false], [$pho->name, $pho->price, $pho->image_style, $pho->is_available]);
        $this->assertSame(['do-cay' => 'Độ cay', 'to' => 'Cỡ tô', 'mon-them' => 'Món thêm'], $pho->optionGroups->map->name->all());
        $this->assertSame(['trung-chan', 'quay', 'bo-vien'], $pho->optionGroups['mon-them']->options->keys()->all());
        $this->assertSame([10, 20, 10], array_map(fn ($key) => $this->product($draft, $key)['product']->sort_order, ['pho-bo', 'pho-ga', 'bun-rieu']));
    }

    public function test_the_saved_menu_is_the_one_previewed(): void
    {
        $row = $this->product($draft = $this->draft(['groups' => ['to' => ['use' => 'new', 'prices' => ['to-lon' => '12000']]]]), 'pho-bo');
        $product = $this->category('Phở')->products()->create($row['product']->only(['name', 'price', 'image_style', 'is_available']) + ['slug' => 'pho-bo']);
        foreach ($row['product']->optionGroups->keys() as $i => $key) {
            $group = app(OptionGroupWriter::class)->save(new OptionGroup, $draft->groups()[$key]['data']);
            $product->optionGroups()->attach($group, ['sort_order' => $i]);
        }

        $product = Product::with('optionGroups.options')->sole();
        $content = fn (Product $product) => $product->optionGroups->map(fn (OptionGroup $group) => [
            $group->only(['name', 'is_multiple', 'is_required', 'max_select']),
            $group->options->map(fn (Option $o) => $o->only(['name', 'label', 'price', 'is_available', 'is_default', 'sort_order']))->values()->all(),
        ])->values()->all();
        $this->assertSame($content($row['product']), $content($product));
        $this->assertSame(12000, $product->optionGroups[1]->options[1]->price);
        $this->assertSame($row['product']->displayPrice(), $product->displayPrice());
        $this->assertSame([$row['state'], $row['reason']], array_values(MenuDraft::state($product, null)));
    }

    public static function equivalentGroups(): array
    {
        return [
            'giống hẳn' => [fn (array $data) => $data],
            'khác thứ tự' => [fn (array $data) => ['options' => array_reverse($data['options'])] + $data],
            'khác phụ thu' => [fn (array $data) => array_replace_recursive($data, ['options' => [['price' => 9000]]])],
            'khác chữ in' => [fn (array $data) => array_replace_recursive($data, ['options' => [['label' => 'Trứng']]])],
            'đang hết' => [fn (array $data) => array_replace_recursive($data, ['options' => [['is_available' => false]]])],
            'khác hoa thường' => [fn (array $data) => array_replace_recursive($data, ['name' => 'MÓN  thêm', 'options' => [['name' => 'TRỨNG chần ']]])],
            'gõ dấu kiểu khác' => [fn (array $data) => array_replace_recursive($data, [
                'name' => Normalizer::normalize('Món thêm', Normalizer::FORM_D), 'options' => [['name' => Normalizer::normalize('Trứng chần', Normalizer::FORM_D)]],
            ])],
        ];
    }

    #[DataProvider('equivalentGroups')]
    public function test_an_equivalent_group_is_chosen(Closure $change): void
    {
        $group = $this->existing(change: $change);
        $row = $this->draft()->groups()['mon-them'];

        $this->assertSame([$group->id, $group->id, []], [$row['same'], $row['use'], $row['warnings']]);
        $this->assertSame([$group->id], $row['matches']->modelKeys());
        $this->assertTrue($this->product($this->draft(), 'pho-bo')['product']->optionGroups['mon-them']->is($group));
    }

    public static function differentGroups(): array
    {
        return [
            'thừa một lựa chọn' => [fn (array $data) => array_replace_recursive($data, ['options' => [3 => ['name' => 'Thêm bánh', 'price' => 0]]])],
            'thiếu một lựa chọn' => [fn (array $data) => ['options' => array_slice($data['options'], 0, 2)] + $data],
            'khác tên một lựa chọn' => [fn (array $data) => array_replace_recursive($data, ['options' => [['name' => 'Trứng chan']]])],
            'khác kiểu chọn' => [fn (array $data) => ['is_multiple' => false] + $data, ['max_select' => 3]],
            'khác bắt buộc' => [fn (array $data) => ['is_required' => true] + $data],
            'khác số tối đa' => [fn (array $data) => ['max_select' => 1] + $data],
            'không giới hạn' => [fn (array $data) => ['max_select' => null] + $data],
        ];
    }

    /** @param  array<string, mixed>  $columns  Giữ các cột còn lại giống mẫu, để chỉ một thứ khác. */
    #[DataProvider('differentGroups')]
    public function test_a_different_group_is_left_for_the_owner_to_decide(Closure $change, array $columns = []): void
    {
        $group = $this->existing(change: $change);
        $group->update($columns);
        $draft = $this->draft();
        $row = $draft->groups()['mon-them'];

        $this->assertSame([null, null, [$group->id]], [$row['same'], $row['use'], $row['matches']->modelKeys()]);
        $this->assertCount($group->options->count(), $row['matches'][0]->options);
        $this->assertSame(['do-cay', 'to'], $this->product($draft, 'pho-bo')['product']->optionGroups->keys()->all());
    }

    public function test_a_different_preselected_option_is_warned_about_but_still_chosen(): void
    {
        $group = $this->existing('do-cay', fn (array $data) => ['default' => 2] + $data);
        $row = $this->draft()->groups()['do-cay'];
        $this->assertSame([$group->id, [$group->id => 'Nhóm này chọn sẵn Cay vừa, mẫu chọn sẵn Không cay.']], [$row['use'], $row['warnings']]);

        $group->options()->update(['is_default' => false]);
        $row = $this->draft()->groups()['do-cay'];
        $this->assertSame([$group->id, [$group->id => 'Nhóm này không chọn sẵn, khách phải tự chọn.']], [$row['use'], $row['warnings']]);

        $group->options()->where('name', 'Không cay')->update(['is_default' => true, 'is_available' => false]);
        $this->assertSame([], $this->draft()->groups()['do-cay']['warnings']);
    }

    public function test_a_different_group_is_warned_about_only_when_it_preselects_too(): void
    {
        $group = $this->existing('do-cay', fn (array $data) => ['default' => 1, 'options' => array_slice($data['options'], 0, 3)] + $data);
        $row = $this->draft()->groups()['do-cay'];
        $this->assertSame([null, [$group->id => 'Nhóm này chọn sẵn Cay ít, mẫu chọn sẵn Không cay.']], [$row['use'], $row['warnings']]);

        $group->update(['is_required' => false]); // khách được bỏ qua nên "phải tự chọn" là sai
        $this->assertSame([], $this->draft()->groups()['do-cay']['warnings']);
        $group->update(['is_required' => true, 'is_multiple' => true]);
        $this->assertSame([], $this->draft()->groups()['do-cay']['warnings']);
    }

    public function test_only_a_single_equivalent_group_is_chosen(): void
    {
        $different = $this->existing(change: fn (array $data) => ['max_select' => 1] + $data);
        $same = $this->existing();
        $row = $this->draft()->groups()['mon-them'];
        $this->assertSame([$same->id, $same->id, [$different->id, $same->id]], [$row['same'], $row['use'], $row['matches']->modelKeys()]);

        $twin = $this->existing(change: fn (array $data) => array_replace_recursive($data, ['options' => [['price' => 9000]]]));
        $row = $this->draft()->groups()['mon-them'];
        $this->assertSame([null, null, [$different->id, $same->id, $twin->id]], [$row['same'], $row['use'], $row['matches']->modelKeys()]);
        $this->assertSame($twin->id, $this->submit(['groups' => ['mon-them' => ['use' => (string) $twin->id]]])->groups()['mon-them']['use']);
    }

    public function test_groups_owned_by_a_product_never_match(): void
    {
        $product = $this->addProduct('Mì');
        $this->existing()->update(['product_id' => $product->id]);
        $this->existing('to'); // nhóm dùng chung trùng tên với nhóm riêng của mẫu

        foreach (['to', 'mon-them'] as $key) {
            $row = $this->draft()->groups()[$key];
            $this->assertSame(['new', null, []], [$row['use'], $row['same'], $row['matches']->all()]);
        }
    }

    public static function unusableChoices(): array
    {
        return [
            'id lạ' => [fn () => '999'],
            'nhóm riêng của món' => [fn (self $test) => (string) tap($test->existing())->update(['product_id' => $test->addProduct('Mì')->id])->id],
            'nhóm tên khác' => [fn (self $test) => (string) $test->existing('do-cay')->id],
            'mảng' => [fn () => ['new']],
            'chữ lạ' => [fn () => 'New'],
            'trống' => [fn () => null],
        ];
    }

    #[DataProvider('unusableChoices')]
    public function test_an_unusable_choice_means_undecided(Closure $use): void
    {
        $this->existing();
        $choice = $use($this);
        $draft = $this->submit(['groups' => ['mon-them' => ['use' => $choice]]]);

        $this->assertNull($draft->groups()['mon-them']['use']);
        $this->assertSame(['to'], $this->product($draft, 'bun-rieu')['product']->optionGroups->keys()->all());
    }

    public function test_the_owner_can_reuse_create_or_skip_a_group(): void
    {
        $group = $this->existing(change: fn (array $data) => ['max_select' => 1] + $data);
        $attached = fn (array $row) => $this->product($this->submit(['groups' => ['mon-them' => $row]]), 'bun-rieu')['product']->optionGroups->get('mon-them');

        $this->assertTrue($attached(['use' => (string) $group->id])->is($group));
        $this->assertNull($attached(['use' => 'none']));
        $this->assertSame([false, 'Đồ thêm', 3], [($new = $attached(['use' => 'new', 'name' => 'Đồ thêm']))->exists, $new->name, $new->max_select]);

        $row = $this->draft(['groups' => ['mon-them' => ['use' => 'new', 'name' => 'Đồ thêm']]])->groups()['mon-them'];
        $this->assertSame(['Đồ thêm', 'Đồ thêm', 'Món thêm'], [$row['name'], $row['data']['name'], $row['group']->name]);
    }

    public function test_a_new_name_is_suggested_only_when_the_name_is_taken(): void
    {
        $name = fn (array $row = []) => $this->draft(['groups' => ['mon-them' => ['use' => 'none'] + $row]])->groups()['mon-them']['name'];
        $this->assertSame('Món thêm', $name(['name' => 'Tên gửi kèm']));

        $this->existing();
        $this->assertSame('Món thêm (Phở, bún)', $name());
        $this->assertSame('', $name(['name' => null]));
        $this->assertSame('Món thêm (Phở, bún)', $name(['name' => ['x']]));
        OptionGroup::create(['name' => 'món thêm (phở, bún)']);
        $this->assertSame('Món thêm (Phở, bún 2)', $name());

        config()->set('menu_templates.pho.groups.mon-them.name', $long = str_repeat('Đ', 60));
        OptionGroup::create(['name' => $long]);
        $this->assertSame(str_repeat('Đ', 49).' (Phở, bún)', $name());
    }

    /** Ô tên chỉ có khi trùng tên, nên thiếu nó là lúc mở form chưa có gì để hỏi. */
    public function test_a_clash_that_appeared_after_the_form_opened_is_asked_again(): void
    {
        $input = ['groups' => ['mon-them' => ['use' => 'new', 'prices' => ['quay' => '7000']]]];
        $this->assertSame('new', $this->draft($input)->groups()['mon-them']['use']);

        $this->existing(change: fn (array $data) => ['max_select' => 1] + $data);
        $row = $this->draft($input)->groups()['mon-them'];
        $this->assertSame([null, '7000'], [$row['use'], $row['prices']['quay']]);
        $this->assertSame('new', $this->draft(array_replace_recursive($input, ['groups' => ['mon-them' => ['name' => 'Đồ thêm']]]))->groups()['mon-them']['use']);
    }

    public static function changesToAPreselectedGroup(): array
    {
        return [
            'đổi nội dung' => [fn (self $test, OptionGroup $group) => $group->options()->create(['name' => 'Thêm bánh'])],
            'thêm nhóm tương đương' => [fn (self $test) => $test->existing()],
        ];
    }

    /** Form gửi cùng một id dù máy chọn sẵn hay chủ quán tự chọn, nên nhóm đã khác đi thì phải hỏi lại. */
    #[DataProvider('changesToAPreselectedGroup')]
    public function test_a_preselected_group_that_changed_after_the_form_opened_is_asked_again(Closure $change): void
    {
        $group = $this->existing();
        $opened = $this->draft();
        $form = ['version' => $opened->version(), 'groups' => ['mon-them' => ['use' => (string) $opened->groups()['mon-them']['use'], 'name' => 'Món thêm (Phở, bún)', 'prices' => ['quay' => '7000']]]];
        $this->assertSame($group->id, $this->draft($form)->groups()['mon-them']['use']);

        $change($this, $group);
        $row = $this->draft($form)->groups()['mon-them'];
        $this->assertSame([null, '7000'], [$row['use'], $row['prices']['quay']]);
        $this->assertNull($this->draft(Arr::except($form, 'version'))->groups()['mon-them']['use']);
    }

    public function test_a_group_that_is_still_equivalent_stays_chosen_when_something_else_changed(): void
    {
        $group = $this->existing();
        $form = ['version' => $this->draft()->version(), 'groups' => ['mon-them' => ['use' => (string) $group->id], 'do-cay' => ['use' => 'none']]];
        $this->addProduct('Phở gà');

        $this->assertSame([$group->id, 'none'], [$this->draft($form)->groups()['mon-them']['use'], $this->draft($form)->groups()['do-cay']['use']]);
    }

    public function test_a_different_group_picked_by_hand_is_kept_until_the_page_changes(): void
    {
        $group = $this->existing(change: fn (array $data) => ['max_select' => 1] + $data);
        $form = ['version' => $this->draft()->version(), 'products' => ['pho-ga' => ['on' => '1', 'price' => 'abc']], 'groups' => ['mon-them' => ['use' => (string) $group->id]]];
        $this->assertSame($group->id, $this->draft($form)->groups()['mon-them']['use']);

        $group->options()->where('name', 'Quẩy')->update(['price' => 9000]);
        $this->assertNull($this->draft($form)->groups()['mon-them']['use']);
        $this->assertNull($this->draft(['version' => ['x']] + $form)->groups()['mon-them']['use']);
    }

    public function test_existing_categories_and_products_are_recognised_by_name(): void
    {
        $hidden = $this->category('PHỞ', active: false);
        $this->addProduct(Normalizer::normalize('phở  BÒ', Normalizer::FORM_D));
        $draft = $this->draft(['products' => ['pho-bo' => ['on' => '1', 'price' => '60000']]]);

        $this->assertSame([$hidden->id, null], [$draft->categories()['pho']['existing']->id, $draft->categories()['bun']['existing']]);
        $this->assertSame([true, false], [$this->product($draft, 'pho-bo')['exists'], $this->product($draft, 'pho-bo')['on']]);
        $this->assertSame([false, true], [$this->product($draft, 'pho-ga')['exists'], $this->product($draft, 'pho-ga')['on']]);

        $active = $this->category('Phở');
        $this->category('phở', active: false);
        $this->category('PHỞ');
        $this->assertSame($active->id, $this->draft()->categories()['pho']['existing']->id);
    }

    public function test_typed_prices_follow_their_option_when_the_template_changes(): void
    {
        $input = [
            'products' => ['pho-bo' => ['on' => '1', 'price' => '55000'], 'pho-chay' => ['on' => '1', 'price' => '1']],
            'groups' => ['mon-them' => ['use' => 'new', 'prices' => ['trung-chan' => '6000', 'quay' => '7000', 'bo-vien' => '8000']]],
        ];
        $options = config('menu_templates.pho.groups.mon-them.options');
        config()->set('menu_templates.pho.groups.mon-them.options', [$options[1], ['name' => 'Thêm bánh', 'label' => null, 'price' => 4000, 'is_default' => false], $options[0]]);
        config()->set('menu_templates.pho.categories.pho.products', array_reverse(config('menu_templates.pho.categories.pho.products')) + [
            'pho-tai' => ['name' => 'Phở tái', 'price' => 52000, 'groups' => ['to']],
        ]);
        $draft = $this->draft($input);

        $this->assertSame(['quay' => '7000', 'them-banh' => '4000', 'trung-chan' => '6000'], $draft->groups()['mon-them']['prices']);
        $this->assertSame(['Quẩy' => 7000, 'Thêm bánh' => 4000, 'Trứng chần' => 6000], $draft->groups()['mon-them']['group']->options->pluck('price', 'name')->all());
        $this->assertSame(['pho-ga' => 45000, 'pho-bo' => 55000, 'pho-tai' => 52000], array_map(fn ($row) => $row['product']->price, $draft->categories()['pho']['products']));
        $this->assertTrue($this->product($draft, 'pho-tai')['on']);
    }

    public function test_an_unticked_product_stays_unticked_with_its_price(): void
    {
        $draft = $this->draft(['products' => ['pho-bo' => ['on' => '0', 'price' => '55000'], 'pho-ga' => ['price' => '46000'], 'bun-rieu' => ['on' => '1', 'price' => '41000']]]);

        $this->assertSame([false, false, true], array_map(fn ($key) => $this->product($draft, $key)['on'], ['pho-bo', 'pho-ga', 'bun-rieu']));
        $this->assertSame(['55000', '46000'], array_column($draft->categories()['pho']['products'], 'price'));
        $this->assertSame(['to' => true, 'do-cay' => false, 'mon-them' => true], array_column($draft->groups(), 'needed', 'key'));
    }

    public function test_a_group_only_used_by_an_existing_product_is_not_needed(): void
    {
        $this->addProduct('Phở bò');

        $this->assertSame(['to' => true, 'do-cay' => false, 'mon-them' => true], array_column($this->draft()->groups(), 'needed', 'key'));
    }

    public static function badPrices(): array
    {
        return ['trống' => [null, ''], 'chữ' => ['abc', 'abc'], 'âm' => ['-5', '-5'], 'có dấu chấm' => ['50.000', '50.000'], 'quá lớn' => ['99999999999999999999', '99999999999999999999'], 'tràn khi cộng' => ['9223372036854775807', '9223372036854775807']];
    }

    #[DataProvider('badPrices')]
    public function test_a_wrong_price_is_kept_as_typed_and_counted_as_zero(?string $typed, string $kept): void
    {
        $draft = $this->draft([
            'products' => ['pho-ga' => ['on' => '1', 'price' => $typed]],
            'groups' => ['to' => ['use' => 'new', 'prices' => ['to-lon' => $typed, 'to-thuong' => '3000']]],
        ]);
        $row = $this->product($draft, 'pho-ga');

        $this->assertSame([$kept, 0, 3000], [$row['price'], $row['product']->price, $row['product']->displayPrice()]);
        $this->assertSame([$kept, 0], [$draft->groups()['to']['prices']['to-lon'], $draft->groups()['to']['group']->options['to-lon']->price]);
        $this->assertSame([3000, 0], array_column($row['prices'], 'total'));
    }

    /** Giá sai được tính là 0, nên phải có chỗ cho biết con số đang hiện không dùng được. */
    #[DataProvider('badPrices')]
    public function test_a_product_with_a_wrong_price_of_its_own_or_of_a_new_group_is_not_priced(?string $typed): void
    {
        $priced = fn (array $input) => array_map(fn (string $key) => $this->product($this->draft($input), $key)['priced'], ['pho-bo', 'pho-ga', 'bun-rieu']);
        $this->assertSame([true, true, true], $priced([]));
        $this->assertSame([true, false, true], $priced(['products' => ['pho-ga' => ['on' => '1', 'price' => $typed]]]));
        $this->assertSame([true, false, true], $priced(['products' => ['pho-ga' => ['on' => '0', 'price' => $typed]]]));

        $extra = fn (string $use) => ['groups' => ['mon-them' => ['use' => $use, 'name' => 'Đồ thêm', 'prices' => ['quay' => $typed]]]];
        $this->assertSame([false, true, false], $priced($extra('new')));
        $this->assertSame([true, true, true], $priced($extra('none')));
        $this->assertSame([true, true, true], $priced($extra((string) $this->existing()->id)));
    }

    /** Cùng mức với form món và form nhóm, là mức bước lưu cho qua. */
    public function test_the_highest_price_that_can_be_saved_is_still_priced(): void
    {
        $priced = fn (string $price, string $extra) => $this->product($this->draft([
            'products' => ['pho-ga' => ['on' => '1', 'price' => $price]], 'groups' => ['to' => ['use' => 'new', 'prices' => ['to-lon' => $extra]]],
        ]), 'pho-ga')['priced'];

        $this->assertTrue($priced('9999999999', '999999999'));
        $this->assertFalse($priced('10000000000', '0'));
        $this->assertFalse($priced('0', '1000000000'));
    }

    public function test_malformed_input_is_treated_as_not_entered(): void
    {
        $this->existing();
        $facts = fn (MenuDraft $draft) => [
            array_map(fn ($row) => [$row['use'], $row['name'], $row['prices'], $row['needed']], $draft->groups()),
            array_map(fn ($category) => array_map(fn ($row) => [$row['on'], $row['price'], $row['state'], $row['prices']], $category['products']), $draft->categories()),
        ];
        $initial = $facts($this->draft());

        foreach ([[], ['products' => 'x', 'groups' => 5], ['products' => ['pho-bo' => 'x', 'pho-ga' => null], 'groups' => ['to' => 'x', 'mon-them' => true, 'la' => ['use' => 'new']]]] as $input) {
            $this->assertSame($initial, $facts($this->draft($input)));
        }
        $deep = $this->draft([
            'products' => ['pho-bo' => ['on' => ['1'], 'price' => ['50000']]],
            'groups' => ['to' => ['use' => 'new', 'prices' => 'x'], 'mon-them' => ['use' => 'new', 'name' => ['x'], 'prices' => ['quay' => ['1'], 'bo-vien' => new \stdClass]]],
        ]);
        $this->assertSame([false, '50000'], [$this->product($deep, 'pho-bo')['on'], $this->product($deep, 'pho-bo')['price']]);
        $this->assertSame([$initial[0]['to'][2], $initial[0]['mon-them'][2]], [$deep->groups()['to']['prices'], $deep->groups()['mon-them']['prices']]);
    }

    public function test_state_tells_why_a_product_cannot_be_sold_yet(): void
    {
        $group = $this->existing('do-cay');
        $state = fn (?array $input = null) => array_values(Arr::only($this->product($this->draft($input), 'pho-bo'), ['state', 'reason']));
        $this->assertSame(['ready', 'Thêm nhanh được'], $state());

        $group->options()->where('is_default', true)->update(['is_available' => false]);
        $this->assertSame(['choose', 'Khách cần tự chọn Độ cay'], $state());

        $group->options()->update(['is_available' => false]);
        $this->assertSame(['blocked', 'Chưa bán được: nhóm Độ cay đã hết mọi lựa chọn'], $state());
        $this->assertSame(['ready', 'Thêm nhanh được'], $state(['groups' => ['do-cay' => ['use' => 'none']]]));

        $group->options()->update(['is_available' => true]);
        $category = $this->category('phở', active: false);
        $this->assertSame(['blocked', 'Chưa bán được: danh mục phở đang ẩn'], $state());
        $this->assertSame('ready', $this->product($this->draft(), 'bun-rieu')['state']);
        $category->update(['is_active' => true]);
        $this->assertSame(['ready', 'Thêm nhanh được'], $state());
    }

    public function test_a_category_created_a_moment_ago_is_not_mistaken_for_a_hidden_one(): void
    {
        $category = Category::create(['name' => 'Phở', 'slug' => 'pho']); // chưa nạp lại nên chưa có is_active

        $this->assertSame('ready', MenuDraft::state($this->product($this->draft(), 'pho-bo')['product'], $category)['state']);
    }

    public function test_prices_list_what_the_customer_pays(): void
    {
        $this->assertSame([['name' => 'Tô thường', 'total' => 50000, 'from' => false], ['name' => 'Tô lớn', 'total' => 60000, 'from' => false]], $this->product($this->draft(), 'pho-bo')['prices']);

        $pizza = $this->product($draft = $this->draft(key: 'pizza'), 'pizza-bo');
        $this->assertSame([['name' => 'Nhỏ 20 cm', 'total' => 95000, 'from' => false], ['name' => 'Lớn 30 cm', 'total' => 155000, 'from' => false]], $pizza['prices']);
        $this->assertSame(95000, $pizza['product']->displayPrice());
        $this->assertSame([['name' => null, 'total' => 30000, 'from' => false]], $this->product($draft, 'khoai-tay')['prices']);

        $draft = $this->draft(['groups' => ['size' => ['use' => 'none']]], 'pizza');
        $this->assertSame([['name' => 'Đế mỏng', 'total' => 95000, 'from' => false], ['name' => 'Viền phô mai', 'total' => 110000, 'from' => false]], $this->product($draft, 'pizza-bo')['prices']);
    }

    public function test_a_surcharge_the_customer_may_skip_is_not_a_price(): void
    {
        $row = $this->product($this->draft(['groups' => ['to' => ['use' => 'none']]]), 'bun-rieu');

        $this->assertSame(['mon-them'], $row['product']->optionGroups->keys()->all());
        $this->assertSame([['name' => null, 'total' => 40000, 'from' => false]], $row['prices']);
    }

    public function test_prices_are_a_starting_point_when_another_group_has_no_default(): void
    {
        $group = $this->existing('do-cay', fn (array $data) => ['default' => null] + array_replace_recursive($data, ['options' => [['price' => 1000], ['price' => 2000], ['price' => 1000], ['price' => 1000]]]));
        // Đang liệt kê chính nhóm chưa có lựa chọn chọn sẵn thì mỗi dòng đã là giá đúng.
        $this->assertSame([[51000, false], [52000, false], [51000, false], [51000, false]], $this->totals('pho-bo'));

        $group->options()->update(['price' => 0]);
        $this->assertSame([[50000, true], [60000, true]], $this->totals('pho-bo'));
        $this->assertSame([[50000, true]], $this->totals('pho-bo', ['groups' => ['to' => ['use' => 'none']]]));
        $this->assertSame([[45000, false], [55000, false]], $this->totals('pho-ga'));
    }

    /** @return list<array{int, bool}> */
    private function totals(string $key, ?array $input = null): array
    {
        return array_map(fn (array $row) => [$row['total'], $row['from']], $this->product($this->draft($input), $key)['prices']);
    }

    public function test_prices_skip_what_an_existing_group_has_run_out_of(): void
    {
        $group = $this->existing('do-cay', fn (array $data) => array_replace_recursive($data, ['options' => [1 => ['price' => 1000], 3 => ['price' => 3000, 'is_available' => false]]]));
        $this->assertSame(['Không cay' => 50000, 'Cay ít' => 51000, 'Cay vừa' => 50000], array_column($this->product($this->draft(), 'pho-bo')['prices'], 'total', 'name'));

        $group->options()->where('price', 1000)->update(['price' => 0]);
        $this->assertSame(['Tô thường', 'Tô lớn'], array_column($this->product($this->draft(), 'pho-bo')['prices'], 'name'));
    }

    public static function visibleChanges(): array
    {
        return [
            'nội dung mẫu' => [fn () => config()->set('menu_templates.pho.categories.pho.products.pho-bo.price', 51000)],
            'mẫu nhóm được nhắc tới' => [fn () => config()->set('option_presets.do-cay.options.0.price', 1000)],
            'đổi tên danh mục' => [fn () => Category::where('name', 'Phở')->update(['name' => 'Phở bò'])],
            'viết hoa tên danh mục' => [fn () => Category::where('name', 'Phở')->update(['name' => 'PHỞ'])],
            'ẩn danh mục' => [fn () => Category::where('name', 'Phở')->update(['is_active' => false])],
            'thêm danh mục' => [fn (self $test) => $test->category('Bún')],
            'thêm món' => [fn (self $test) => $test->addProduct('Phở gà')],
            'thêm nhóm' => [fn (self $test) => $test->existing('do-cay')],
            'đổi tên nhóm' => [fn () => OptionGroup::where('name', 'Món thêm')->update(['name' => 'món thêm'])],
            'kiểu chọn' => [fn () => OptionGroup::where('name', 'Món thêm')->update(['is_multiple' => false])],
            'bắt buộc' => [fn () => OptionGroup::where('name', 'Món thêm')->update(['is_required' => true])],
            'số chọn tối đa' => [fn () => OptionGroup::where('name', 'Món thêm')->update(['max_select' => 2])],
            'tên lựa chọn' => [fn () => Option::where('name', 'Quẩy')->update(['name' => 'Quẩy giòn'])],
            'thêm lựa chọn' => [fn () => OptionGroup::where('name', 'Món thêm')->sole()->options()->create(['name' => 'Bánh'])],
            'phụ thu' => [fn () => Option::where('name', 'Quẩy')->update(['price' => 6000])],
            'hết lựa chọn' => [fn () => Option::where('name', 'Quẩy')->update(['is_available' => false])],
            'chọn sẵn' => [fn () => Option::where('name', 'Quẩy')->update(['is_default' => true])],
        ];
    }

    private function clashingMenu(): void
    {
        $this->existing();
        $this->addProduct('Phở bò', $this->category('Phở'));
        $this->addProduct('Trà đào', $this->category('Trà'));
        OptionGroup::create(['name' => 'Topping'])->options()->create(['name' => 'Kem']);
    }

    #[DataProvider('visibleChanges')]
    public function test_version_changes_with_anything_the_page_shows(Closure $change): void
    {
        $this->clashingMenu();
        $before = $this->draft()->version();
        $change($this);

        $this->assertNotSame($before, $this->draft()->version());
    }

    public function test_version_ignores_unrelated_changes_and_what_was_typed(): void
    {
        $this->clashingMenu();
        $before = $this->draft()->version();

        foreach ([
            fn () => Product::where('name', 'Trà đào')->update(['name' => 'Trà vải', 'price' => 5]),
            fn () => Product::where('name', 'Phở bò')->update(['is_available' => false, 'price' => 5]),
            fn () => Category::where('name', 'Trà')->update(['name' => 'Trà trái cây', 'is_active' => false]),
            fn () => Option::where('name', 'Kem')->update(['price' => 5, 'is_available' => false]),
            fn () => OptionGroup::where('name', 'Topping')->update(['name' => 'Thêm']),
            fn () => $this->addProduct('Cà phê')->optionGroups()->attach(OptionGroup::where('name', 'Món thêm')->sole()),
        ] as $i => $change) {
            $change();
            $this->assertSame($before, $this->draft()->version(), "Thay đổi thứ $i");
        }
        $this->assertSame($before, $this->draft(['products' => ['pho-ga' => ['on' => '0', 'price' => '1']], 'groups' => ['mon-them' => ['use' => 'none']]])->version());
        $this->assertNotSame($before, (new MenuDraft('khac', MenuTemplates::find('pho')))->version());
    }

    public function test_reading_a_long_menu_takes_the_same_queries_and_writes_nothing(): void
    {
        $category = $this->category('Phở');
        $this->existing();
        $this->existing('do-cay');
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $draft = $this->draft();
            $draft->groups();
            $draft->categories();
            $draft->version();
            DB::disableQueryLog();

            return array_column(DB::getQueryLog(), 'query');
        };
        $add = fn (int $from, int $to) => array_map(function (int $i) use ($category) {
            $this->addProduct("Món $i", $category)->optionGroups()->attach($group = OptionGroup::create(['name' => "Nhóm $i"]));
            $group->options()->create(['name' => 'A']);
        }, range($from, $to));
        $add(1, 3);
        $few = $queries();
        $add(4, 60);

        $this->assertSame(60, Product::count());
        $this->assertCount(4, $few);
        $this->assertSame($few, $queries());
        $this->assertSame([], array_filter($few, fn (string $sql) => ! str_starts_with($sql, 'select')));
    }

    public function test_options_that_cannot_be_told_apart_are_a_template_error(): void
    {
        config()->set('menu_templates.pho.groups.mon-them.options.0.name', 'Quầy');

        $this->expectException(LogicException::class);
        $this->draft();
    }
}
