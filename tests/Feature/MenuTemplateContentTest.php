<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuTemplateContentTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['tra-sua', 'ca-phe', 'pho-bun', 'banh-mi', 'pizza', 'banh-kem'];

    public static function templates(): array
    {
        return array_combine(self::KEYS, array_map(fn (string $key) => [$key], self::KEYS));
    }

    private function template(string $key): array
    {
        $template = config("menu_templates.$key");
        $this->assertIsArray($template, "Chưa có mẫu $key.");
        // Nhóm ghi bằng chuỗi là mẫu cùng khóa trong option_presets.
        foreach ($template['groups'] as $groupKey => $group) {
            if (is_string($group)) {
                $this->assertSame($groupKey, $group);
                $this->assertArrayHasKey($group, config('option_presets'));
                $template['groups'][$groupKey] = config("option_presets.$group");
            }
        }

        return $template;
    }

    private function products(array $template): array
    {
        return array_merge(...array_values(array_column($template['categories'], 'products')));
    }

    private static function same(string $text): string
    {
        return mb_strtolower(Str::squish($text));
    }

    public function test_there_are_six_templates_in_the_agreed_order(): void
    {
        $sorted = collect(config('menu_templates'))->sortBy('sort_order');

        $this->assertSame(self::KEYS, $sorted->keys()->all());
        $this->assertSame(['Trà sữa', 'Cà phê', 'Phở, bún', 'Bánh mì', 'Pizza', 'Bánh kem'], $sorted->pluck('name')->all());
    }

    /** So cả khóa lẫn thứ tự: trang nhóm lựa chọn và dữ liệu mẫu đều dựa vào đúng mảng này. */
    public function test_option_presets_keep_every_value_key_and_order(): void
    {
        $option = fn (string $name, ?string $label, int $price, bool $default) => ['name' => $name, 'label' => $label, 'price' => $price, 'is_default' => $default];
        $single = fn (string $name, int $sort, array $options) => ['name' => $name, 'is_multiple' => false, 'is_required' => true, 'max_select' => null, 'sort_order' => $sort, 'options' => $options];

        $this->assertSame([
            'size' => $single('Size', 10, [
                $option('Nhỏ (S)', 'Size S', 0, true), $option('Vừa (M)', 'Size M', 5000, false), $option('Lớn (L)', 'Size L', 10000, false),
            ]),
            'duong' => $single('Đường', 20, [
                $option('100%', '100% Đường', 0, true), $option('70%', '70% Đường', 0, false), $option('50%', '50% Đường', 0, false),
                $option('30%', '30% Đường', 0, false), $option('Không đường', null, 0, false),
            ]),
            'da' => $single('Đá', 30, [
                $option('100%', '100% Đá', 0, true), $option('70%', '70% Đá', 0, false), $option('50%', '50% Đá', 0, false), $option('Không đá', null, 0, false),
            ]),
            'do-cay' => $single('Độ cay', 10, [
                $option('Không cay', null, 0, true), $option('Cay ít', null, 0, false), $option('Cay vừa', null, 0, false), $option('Cay nhiều', null, 0, false),
            ]),
        ], config('option_presets'));
    }

    #[DataProvider('templates')]
    public function test_keys_groups_and_looks_are_consistent(string $key): void
    {
        $template = $this->template($key);
        $products = $this->products($template);
        $slug = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

        $this->assertGreaterThanOrEqual(5, count($products));
        $this->assertLessThanOrEqual(12, count($products));
        $this->assertSame(count($products), array_sum(array_map(fn ($category) => count($category['products']), $template['categories'])), 'Khóa món bị trùng giữa hai danh mục.');
        foreach ([...array_keys($template['groups']), ...array_keys($template['categories']), ...array_keys($products)] as $itemKey) {
            $this->assertMatchesRegularExpression($slug, $itemKey);
        }

        $used = [];
        foreach ($products as $product) {
            $this->assertLessThanOrEqual(OptionGroup::MAX_PER_PRODUCT, count($product['groups']));
            $this->assertSame([], array_diff($product['groups'], array_keys($template['groups'])), $product['name']);
            $order = array_map(fn ($group) => $template['groups'][$group]['sort_order'], $product['groups']);
            $sorted = $order;
            sort($sorted);
            $this->assertSame($sorted, $order, "{$product['name']}: nhóm phải xếp theo sort_order.");
            $this->assertSame(count($order), count(array_unique($order)), $product['name']);
            $this->assertSame(0, $product['price'] % 1000, $product['name']);
            $used = [...$used, ...$product['groups']];
        }
        $this->assertSame([], array_diff(array_keys($template['groups']), $used), 'Có nhóm không món nào dùng.');

        foreach ($template['categories'] as $category) {
            $this->assertArrayHasKey($category['tone'], Category::TONES);
            $this->assertArrayHasKey($category['image_style'], Product::IMAGE_STYLES);
        }
        $tones = array_column($template['categories'], 'tone');
        $this->assertSame(count($tones), count(array_unique($tones)), 'Hai danh mục cùng mẫu trùng màu.');

        // Hai nhóm trong mẫu được cùng tên khi không món nào dùng cả hai và nhiều nhất một nhóm là dùng chung.
        $shared = array_filter($template['groups'], fn ($group) => ! ($group['own'] ?? false));
        $asked = array_map(fn ($product) => array_map(fn ($group) => $template['groups'][$group]['name'], $product['groups']), array_values($products));
        foreach ([array_column($products, 'name'), array_column($shared, 'name'), ...$asked] as $names) {
            $this->assertSame(count($names), count(array_unique(array_map(self::same(...), $names))), implode(', ', $names));
        }
    }

    #[DataProvider('templates')]
    public function test_options_have_one_default_where_needed_and_stable_keys(string $key): void
    {
        foreach ($this->template($key)['groups'] as $group) {
            $defaults = array_filter($group['options'], fn ($option) => $option['is_default']);
            $this->assertCount(! $group['is_multiple'] && $group['is_required'] ? 1 : 0, $defaults, $group['name']);
            foreach ($defaults as $default) {
                $this->assertSame(0, $default['price'], $group['name']);
            }

            $slugs = array_map(fn ($option) => Str::slug($option['name']), $group['options']);
            $this->assertNotContains('', $slugs, $group['name']);
            $this->assertSame(count($slugs), count(array_unique($slugs)), $group['name']);
            foreach ($group['options'] as $option) {
                $this->assertSame(0, $option['price'] % 1000, $option['name']);
            }
        }
    }

    /** Tem không in tên nhóm chọn một, nên trong một món hai nhóm không được in ra chữ giống nhau. */
    #[DataProvider('templates')]
    public function test_groups_of_one_product_never_print_the_same_words(string $key): void
    {
        $template = $this->template($key);
        foreach ($this->products($template) as $product) {
            $prints = [];
            foreach ($product['groups'] as $group) {
                foreach ($template['groups'][$group]['options'] as $option) {
                    $print = self::same($option['label'] ?? $option['name']);
                    $this->assertArrayNotHasKey($print, $prints, "{$product['name']}: \"$print\" có ở hai nhóm.");
                    $prints[$print] = true;
                }
            }
        }
    }

    /**
     * Tên món đã hứa gì thì chọn sẵn phải có cái đó và không tính thêm tiền: đặt bánh kem socola không được ra cốt vani.
     * Phụ thu cho thứ có trong tên món phải nói rõ là thêm.
     */
    #[DataProvider('templates')]
    public function test_defaults_keep_what_the_product_name_promises(string $key): void
    {
        $template = $this->template($key);
        foreach ($this->products($template) as $product) {
            $name = self::same($product['name']);
            $promised = $kept = [];
            foreach ($product['groups'] as $groupKey) {
                $group = $template['groups'][$groupKey];
                foreach ($group['options'] as $option) {
                    $plain = preg_replace('/^thêm /u', '', self::same($option['name']));
                    if (! str_contains($name, $plain)) {
                        continue;
                    }
                    if ($group['is_multiple']) {
                        $this->assertMatchesRegularExpression('/thêm|topping|không lấy/u', self::same("{$group['name']} {$option['name']}"), "{$product['name']}: {$option['name']} phải ghi rõ là thêm.");
                    } else {
                        $promised[] = $plain;
                        if ($option['is_default'] && $option['price'] === 0) {
                            $kept[] = $plain;
                        }
                    }
                }
            }
            $this->assertSame([], array_diff($promised, $kept), "{$product['name']}: chọn sẵn không đúng với tên món.");
        }
    }

    public function test_the_chocolate_cake_is_chocolate_and_the_fruit_cake_has_fruit(): void
    {
        $template = $this->template('banh-kem');
        $products = $this->products($template);
        $defaults = fn (string $product) => collect($products[$product]['groups'])
            ->map(fn ($group) => collect($template['groups'][$group]['options'])->firstWhere('is_default', true))->filter()
            ->map(fn ($option) => $option['label'] ?? $option['name'])->values()->all();

        $this->assertSame(['16 cm', 'Cốt vani', 'Nhân dâu', 'Kem tươi'], $defaults('banh-kem-sinh-nhat'));
        $this->assertSame(['16 cm', 'Cốt socola', 'Nhân dâu', 'Kem tươi'], $defaults('banh-kem-socola'));
        $this->assertStringContainsString('trái cây', $products['banh-kem-trai-cay']['description']);
        $this->assertContains('Thêm trái cây', array_column($template['groups']['trang-tri']['options'], 'name'));
    }

    public function test_birthday_cake_tells_the_sponge_from_the_filling(): void
    {
        $groups = $this->template('banh-kem')['groups'];
        $print = fn (string $group) => collect($groups[$group]['options'])->firstWhere('name', 'Socola')['label'];

        $this->assertSame('Cốt socola', $print('cot-banh'));
        $this->assertSame('Nhân socola', $print('nhan'));
    }

    public function test_shared_groups_with_the_same_name_are_identical_across_templates(): void
    {
        $seen = [];
        foreach (self::KEYS as $key) {
            foreach ($this->template($key)['groups'] as $group) {
                if ($group['own'] ?? false) {
                    continue;
                }
                $name = self::same($group['name']);
                $this->assertSame($seen[$name] ??= $group, $group, "$key: nhóm {$group['name']} khác với mẫu trước.");
            }
        }
        $this->assertArrayHasKey('đường', $seen);
    }

    /** Gửi thật qua form thêm nhóm và thêm món, để mẫu lọt đúng những quy tắc chủ quán đang chịu. */
    #[DataProvider('templates')]
    public function test_every_group_and_product_passes_the_admin_forms(string $key): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $template = $this->template($key);

        $shared = [];
        foreach ($template['groups'] as $groupKey => $group) {
            if ($group['own'] ?? false) {
                continue;
            }
            $this->post(route('admin.option-groups.store'), $this->groupForm($group) + ['form_end' => '1'])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
            $shared[$groupKey] = OptionGroup::shared()->where('name', $group['name'])->sole()->id;
        }

        foreach ($template['categories'] as $categoryKey => $category) {
            $model = Category::create(['name' => $category['name'], 'slug' => $categoryKey, 'tone' => $category['tone']]);
            foreach ($category['products'] as $product) {
                $groups = $own = [];
                foreach ($product['groups'] as $groupKey) {
                    $group = $template['groups'][$groupKey];
                    if (isset($shared[$groupKey])) {
                        $groups[$shared[$groupKey]] = ['on' => '1', 'sort_order' => $group['sort_order']];
                    } else {
                        $own[$groupKey] = $this->groupForm($group);
                    }
                }
                $this->post(route('admin.products.store'), [
                    'name' => $product['name'], 'category_id' => $model->id, 'description' => $product['description'] ?? null, 'price' => $product['price'],
                    'image_style' => $category['image_style'], 'is_available' => '1', 'groups' => $groups, 'own' => $own, 'form_end' => '1',
                ])->assertSessionHasNoErrors()->assertSessionHas('success');

                $saved = Product::with('optionGroups.options')->where('name', $product['name'])->sole();
                $this->assertSame(
                    array_map(fn ($groupKey) => $template['groups'][$groupKey]['name'], $product['groups']),
                    $saved->optionGroups->pluck('name')->all(),
                );
                $this->assertTrue($saved->canQuickAdd(), "{$product['name']} không thêm nhanh được.");
            }
        }

        $this->assertFalse(Option::where('is_available', false)->exists());
    }

    /** Như OptionGroupController dựng form từ mẫu: ô "Chọn sẵn" trỏ theo dòng, lựa chọn nào cũng còn bán. */
    private function groupForm(array $group): array
    {
        $options = [];
        foreach ($group['options'] as $i => $option) {
            $options[$i] = $option + ['is_available' => '1', 'sort_order' => ($i + 1) * 10];
        }
        $default = array_search(true, array_column($options, 'is_default'), true);

        return ['options' => $options, 'default' => $default === false ? '' : (string) $default]
            + array_diff_key($group, ['own' => true]);
    }

    /** Chạy ở tiến trình riêng và ghi ra file riêng, để không đổi cấu hình của các phần test đang chạy song song. */
    public function test_config_can_be_cached_with_the_templates(): void
    {
        $cache = 'bootstrap/cache/config-menu-test-'.getmypid().'.php';
        try {
            $result = Process::path(base_path())->env(['APP_CONFIG_CACHE' => $cache])->run([PHP_BINARY, 'artisan', 'config:cache']);
            $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
            $cached = require base_path($cache);
            $this->assertSame(config('menu_templates'), $cached['menu_templates']);
            $this->assertSame(config('option_presets'), $cached['option_presets']);
            $this->assertCount(6, $cached['menu_templates']);
        } finally {
            @unlink(base_path($cache));
        }
    }
}
