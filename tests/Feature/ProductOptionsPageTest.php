<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\CartService;
use App\Services\ShopSettings;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class ProductOptionsPageTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private const REQUIRED = ['is_required' => true];

    private function product(string $name = 'Bánh kem', int $price = 200000, array $extra = []): Product
    {
        return Category::firstOrCreate(['slug' => 'mon'], ['name' => 'Món'])->products()
            ->create($extra + ['name' => $name, 'slug' => str($name)->slug(), 'price' => $price, 'is_available' => true]);
    }

    /** @param  array<string, array|int>  $options  Tên => phụ thu, hoặc tên => các cột của lựa chọn. */
    private function group(Product $product, string $name, array $options, array $columns = self::REQUIRED): OptionGroup
    {
        $group = OptionGroup::create($columns + ['name' => $name, 'product_id' => $product->id]);
        $order = 0;
        foreach ($options as $option => $data) {
            $group->options()->create((is_array($data) ? $data : ['price' => $data]) + ['name' => $option, 'sort_order' => ++$order]);
        }
        $product->optionGroups()->attach($group, ['sort_order' => $product->optionGroups()->count()]);

        return $group;
    }

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    private function page(Product $product, string $query = ''): DOMXPath
    {
        return $this->dom($this->get("/san-pham/$product->slug$query")->assertOk()->getContent());
    }

    /** @return list<string> Tên của các ô đang được chọn, "" là ô "Không chọn". */
    private function checked(DOMXPath $page): array
    {
        return array_map(fn (DOMElement $input) => $input->getAttribute('data-name'), iterator_to_array($page->query('//form[@id="product-form"]//fieldset//input[@checked]')));
    }

    private function text(DOMXPath $page, string $query): string
    {
        return trim(preg_replace('/\s+/u', ' ', $page->query($query)->item(0)?->textContent ?? ''));
    }

    public function test_cake_only_asks_its_own_question(): void
    {
        $cake = $this->product();
        $this->group($cake, 'Cốt bánh', ['Chocolate' => 0, 'Vani' => ['is_default' => true, 'label' => 'Cốt vani']]);

        $page = $this->page($cake);
        $this->assertSame(1, $page->query('//fieldset')->length);
        $this->assertSame('Cốt bánh', $this->text($page, '//legend'));
        // Mặc định được chọn sẵn dù không đứng đầu.
        $this->assertSame(['Vani'], $this->checked($page));
        $this->assertSame('Cốt bánh: Vani', $this->text($page, '//*[@data-tem-line]'));
        $form = mb_strtolower($page->query('//form[@id="product-form"]')->item(0)->textContent);
        foreach (['cay', 'đường ', 'đá', 'size', 'topping'] as $word) {
            $this->assertStringNotContainsString($word, str_replace('đường dẫn', '', $form));
        }
    }

    public function test_product_without_groups_or_with_nothing_optional_on_sale_asks_nothing(): void
    {
        $water = $this->product('Nước suối', 10000);
        $soda = $this->product('Soda', 12000);
        $this->group($soda, 'Topping', [], ['is_multiple' => true]);
        $this->group($soda, 'Kem', ['Kem tươi' => ['is_available' => false]], ['is_multiple' => true]);
        $this->group($soda, 'Lát chanh', ['Có' => ['is_available' => false]], []);

        foreach ([$water, $soda] as $product) {
            $page = $this->page($product);
            $this->assertSame(0, $page->query('//fieldset')->length);
            $this->assertSame(0, $page->query('//legend')->length);
            $this->assertSame(0, $page->query('//*[@data-tem-line]')->length);
            $this->assertSame(0, $page->query('//form[@id="product-form"]//button[@disabled]')->length);
            $this->post('/gio-hang/them', $this->itemForm($product))->assertRedirect(route('cart.index'));
            $this->postJson('/gio-hang/them', $this->quickForm($product))->assertOk();
        }
        $this->assertSame(44000, app(CartService::class)->subtotal());
    }

    public function test_customer_must_choose_when_there_is_no_default_on_sale(): void
    {
        $cake = $this->product();
        $this->group($cake, 'Cốt', ['Vani' => 0, 'Dâu' => 10000]);
        $size = $this->group($cake, 'Size', ['20 cm' => ['is_default' => true, 'is_available' => false], '24 cm' => 50000]);

        $page = $this->page($cake);
        $this->assertSame([], $this->checked($page));
        $this->assertSame($page->query('//fieldset//input')->length, $page->query('//fieldset//input[@type="radio"][@required]')->length);
        $this->assertSame(1, $page->query("//input[@name='options[$size->id]']")->length);
        $this->assertStringNotContainsString('20 cm', $page->document->textContent);
        $this->assertStringContainsString('từ 250.000đ', $this->text($page, '//button[contains(@class, "btn-go")]'));
    }

    public function test_button_never_shows_a_price_nobody_can_buy_at(): void
    {
        $cake = $this->product();
        $size = $this->group($cake, 'Size', ['Nhỏ' => 5000, 'Lớn' => 50000]);
        $price = fn (DOMXPath $page) => trim($page->query('//*[@data-total]')->item(0)->textContent);

        $this->assertSame('từ 205.000đ', $price($this->page($cake)));
        $this->assertStringContainsString('Bánh kem giá từ 205.000đ', $this->page($cake)->query('//meta[@name="description"]')->item(0)->getAttribute('content'));

        $size->options()->where('name', 'Lớn')->update(['is_default' => true]);
        $this->assertSame('250.000đ', $price($this->page($cake)));
    }

    public function test_optional_single_choice_starts_at_none(): void
    {
        $cake = $this->product();
        $group = $this->group($cake, 'Nến', ['Nến số' => 5000], []);

        $page = $this->page($cake);
        $this->assertSame(['', '5000'], array_map(fn ($input) => $input->getAttribute('data-fee'), iterator_to_array($page->query("//input[@name='options[$group->id]']"))));
        $this->assertSame([''], $this->checked($page));
        $this->assertSame('', $page->query('//fieldset//input[@checked]')->item(0)->getAttribute('value'));
        $this->assertStringContainsString('Không chọn', $this->text($page, '//fieldset'));
        $this->assertSame(0, $page->query('//fieldset//input[@required]')->length);
        // Gửi đúng ô "Không chọn" như trình duyệt.
        $this->post('/gio-hang/them', ['options' => [$group->id => '']] + $this->itemForm($cake))->assertRedirect(route('cart.index'));
        $this->assertSame(200000, app(CartService::class)->subtotal());
    }

    /** @return array<string, array{array, string}> */
    public static function hints(): array
    {
        return [
            'tùy ý' => [[], '(chọn bao nhiêu cũng được)'],
            'có tối đa' => [['max_select' => 3], '(tối đa 3)'],
            'bắt buộc' => [self::REQUIRED, '(chọn ít nhất 1)'],
            'bắt buộc, có tối đa' => [self::REQUIRED + ['max_select' => 3], '(chọn 1 đến 3)'],
            'bắt buộc đúng một' => [self::REQUIRED + ['max_select' => 1], '(chọn 1)'],
        ];
    }

    #[DataProvider('hints')]
    public function test_multiple_choice_says_how_many(array $columns, string $hint): void
    {
        $cake = $this->product();
        $group = $this->group($cake, 'Trang trí', ['Hoa' => 0, 'Dâu' => 9000], $columns + ['is_multiple' => true]);

        $page = $this->page($cake);
        $this->assertSame("Trang trí $hint", $this->text($page, '//legend'));
        $this->assertSame(2, $page->query("//input[@type='checkbox'][@name='options[$group->id][]']")->length);
        $fieldset = $page->query('//fieldset')->item(0);
        $this->assertTrue($fieldset->hasAttribute('data-multiple'));
        $this->assertSame((string) ($columns['max_select'] ?? ''), $fieldset->getAttribute('data-max'));
    }

    public function test_required_group_with_nothing_on_sale_blocks_the_product(): void
    {
        $cake = $this->product();
        $this->group($cake, 'Size', ['Nhỏ' => ['is_default' => true, 'is_available' => false, 'price' => 5000]]);

        $page = $this->page($cake);
        $this->assertStringContainsString('Món này tạm chưa có lựa chọn cho Size. Bạn gọi quán giúp nhé.', $page->document->textContent);
        $this->assertSame(0, $page->query('//fieldset')->length);
        $this->assertSame(1, $page->query('//form[@id="product-form"]//button[contains(@class, "btn-go")][@disabled]')->length);
        foreach (array_keys(config('themes')) as $theme) {
            app(ShopSettings::class)->save(compact('theme'));
            $this->get('/menu')->assertSee('Bánh kem')->assertDontSee('data-quick-add', false)->assertDontSee('data-choose', false)->assertDontSee('Từ 200.000đ')->assertSee('200.000đ');
        }
    }

    public function test_form_end_is_the_last_field_of_the_form(): void
    {
        $tea = $this->asDrink($this->product('Trà', 25000), ['Kem' => 5000]);

        $fields = $this->page($tea)->query('//form[@id="product-form"]//*[@name]');
        $last = $fields->item($fields->length - 1);
        $this->assertSame(['form_end', '1'], [$last->getAttribute('name'), $last->getAttribute('value')]);
        $this->assertSame('quantity', $fields->item($fields->length - 2)->getAttribute('name'));
    }

    public function test_editing_and_failed_forms_keep_exactly_what_was_chosen(): void
    {
        $tea = $this->asDrink($this->product('Trà', 25000), ['Kem' => 5000, 'Thạch' => 6000]);
        $this->post('/gio-hang/them', $this->itemForm($tea, ['Size L', '50% Đường', 'Không đá', 'Kem'], 3));
        $edit = '?edit='.array_key_first(session('cart'));

        $page = $this->page($tea, $edit);
        $this->assertSame(['Lớn (L)', '50%', 'Không đá', 'Kem'], $this->checked($page));
        $this->assertSame('Size: Lớn (L) | Đường: 50% | Không đá | Topping: Kem', $this->text($page, '//*[@data-tem-line]'));
        $this->assertStringContainsString('Lưu thay đổi, 120.000đ', $this->text($page, '//button[contains(@class, "btn-go")]'));

        // Bỏ hết topping, đổi size rồi gửi sai số lượng: hiện lại đúng lần gửi này, không phải dòng trong giỏ.
        $this->from("/san-pham/tra$edit")->post('/gio-hang/them', ['quantity' => 99] + $this->itemForm($tea, ['Size M', '30% Đường', '70% Đá']))->assertSessionHasErrors('quantity');
        $this->assertSame(['Vừa (M)', '30%', '70%'], $this->checked($this->page($tea, $edit)));

        // Bỏ trống một nhóm bắt buộc: để trống, không tự điền mặc định.
        $form = $this->itemForm($tea, ['Size M', 'Thạch']);
        array_shift($form['options']);
        $this->from('/san-pham/tra')->post('/gio-hang/them', $form)->assertSessionHas('error');
        $this->assertNotContains('Nhỏ (S)', $this->checked($this->page($tea)));
    }

    public function test_editing_a_row_whose_choice_sold_out_leaves_it_open(): void
    {
        $tea = $this->asDrink($this->product('Trà', 25000), ['Kem' => 5000]);
        $this->post('/gio-hang/them', $this->itemForm($tea, ['Size L', 'Kem']));
        Option::where('label', 'Size L')->update(['is_available' => false]);

        $this->assertSame(['100%', '100%', 'Kem'], $this->checked($this->page($tea, '?edit='.array_key_first(session('cart')))));
    }

    public function test_after_a_cut_form_the_page_starts_over(): void
    {
        $tea = $this->asDrink($this->product('Trà', 25000), ['Kem' => 5000]);
        $form = $this->itemForm($tea, ['Size L', 'Kem']);
        unset($form['form_end']);

        $this->from('/san-pham/tra')->post('/gio-hang/them', $form)->assertRedirect('/san-pham/tra');
        $this->assertSame(['Nhỏ (S)', '100%', '100%'], $this->checked($this->page($tea)));
    }

    public static function themes(): array
    {
        $keys = array_keys(require __DIR__.'/../../config/themes.php');

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    #[DataProvider('themes')]
    public function test_every_theme_shows_the_display_price_and_the_right_button(string $theme): void
    {
        app(ShopSettings::class)->save(compact('theme'));
        $ready = $this->product('Bánh sẵn', 100000);
        $this->group($ready, 'Size', ['Lớn' => 90000, 'Nhỏ' => ['price' => 7000, 'is_default' => true]]);
        $choose = $this->product('Bánh chọn', 200000, ['is_featured' => true]);
        $this->group($choose, 'Cốt', ['Dâu' => 9000, 'Vani' => 4000]);

        $page = $this->dom($this->get('/menu')->assertOk()->getContent());
        $card = fn (string $name) => "//article[.//h3[contains(., '$name')]]";
        $this->assertStringContainsString('107.000đ', $this->text($page, $card('Bánh sẵn')));
        $this->assertStringNotContainsString('Từ', $this->text($page, $card('Bánh sẵn')));
        $this->assertSame($ready->fresh()->quickAddDigest(), $page->query($card('Bánh sẵn').'//form[@data-quick-add]//input[@name="defaults"]')->item(0)->getAttribute('value'));
        $this->assertSame(0, $page->query($card('Bánh sẵn').'//a[@data-choose]')->length);

        $this->assertStringContainsString('Từ 204.000đ', $this->text($page, $card('Bánh chọn')));
        $this->assertSame(0, $page->query($card('Bánh chọn').'//form')->length);
        $link = $page->query($card('Bánh chọn').'//a[@data-choose]')->item(0);
        $this->assertSame(['Chọn', route('products.show', 'banh-chon')], [trim($link->textContent), $link->getAttribute('href')]);

        // Nút "Chọn" thay luôn link "Tùy chọn".
        $this->assertSame(0, $page->query($card('Bánh chọn').'//a[contains(., "Tùy chọn")]')->length);

        // Trang chủ: món nổi bật và mọi thẻ món đều ghi giá theo cùng cách, không nơi nào còn giá gốc.
        $home = $this->get('/')->assertOk()->assertSee('107.000đ')->assertDontSee('100.000đ')->assertDontSee('200.000đ')->getContent();
        $this->assertSame(substr_count($home, '204.000đ'), preg_match_all('/từ 204\.000đ/iu', strip_tags(preg_replace('/chỉ từ<\/span>\s*<span[^>]*>/u', 'chỉ từ ', $home))));
    }

    public function test_search_data_and_share_title_use_the_display_price(): void
    {
        $cake = $this->product();
        $group = $this->group($cake, 'Cốt', ['Dâu' => 9000, 'Vani' => 4000]);
        $offer = function () use ($cake) {
            $html = $this->get("/san-pham/$cake->slug")->getContent();
            preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match);
            preg_match('~<meta property="og:title" content="([^"]*)"~', $html, $title);

            return [json_decode($match[1], true)['@graph'][1]['offers']['price'] ?? null, $title[1]];
        };

        $this->assertSame([204000, 'Bánh kem — Từ 204.000đ'], $offer());
        $group->options()->where('name', 'Dâu')->update(['is_default' => true]);
        $this->assertSame([209000, 'Bánh kem — 209.000đ'], $offer());
        $group->options()->update(['is_available' => false]);
        $this->assertSame([null, 'Bánh kem — 200.000đ'], $offer());
        $this->get('/')->assertDontSee('tùy chỉnh topping');
    }

    /** @return array<string, array{string}> */
    public static function themesWithSizeNote(): array
    {
        return ['tem' => ['tem'], 'nang-pho' => ['nang-pho']];
    }

    #[DataProvider('themesWithSizeNote')]
    public function test_note_under_the_price_follows_the_first_paid_default(string $theme): void
    {
        app(ShopSettings::class)->save(compact('theme'));
        $tea = $this->product('Trà', 25000);
        $this->group($tea, 'Đường', ['Ít' => ['is_default' => true]]);
        $this->group($tea, 'Size', ['Vừa (M)' => ['label' => 'Size M', 'is_default' => true], 'Lớn' => 5000]);
        $snack = $this->asSnack($this->product('Bánh tráng', 20000));
        $extra = $this->product('Bánh mì', 15000);
        $this->group($extra, 'Thêm', ['Trứng' => 5000], ['is_multiple' => true]);

        $page = $this->dom($this->get('/menu')->getContent());
        $card = fn (string $name) => "//article[.//h3[.='$name']]";
        $this->assertSame('Size: Vừa (M)', $this->text($page, $card('Trà').'//small'));
        $this->assertSame([0, 0], [$page->query($card('Bánh tráng').'//small')->length, $page->query($card('Bánh mì').'//small')->length]);
        $customize = fn (string $name) => $page->query($card($name)."//a[@aria-label='Tùy chọn $name']")->length;
        $this->assertSame([1, 0, 1], [$customize('Trà'), $customize('Bánh tráng'), $customize('Bánh mì')]);
        $this->assertNotNull($snack);
    }

    public function test_image_style_decides_how_themes_show_the_picture(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(8, 8);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 9, 9, 9, 127));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        foreach (['cup', 'plate', 'default'] as $style) {
            foreach (range(1, 4) as $i) {
                Storage::disk('public')->put("$style$i.png", $png);
                $this->product("$style $i", 10000, ['image' => "$style$i.png", 'image_style' => $style]);
            }
        }

        app(ShopSettings::class)->save(['theme' => 'nang-pho']);
        $page = $this->dom($this->get('/menu')->getContent());
        $scene = fn (string $name) => $page->query("//article[.//h3[.='$name']]//div[contains(@class, 'scene')]")->item(0);
        $this->assertSame('scene', trim($scene('cup 1')->getAttribute('class')));
        $this->assertSame('scene top', $scene('plate 1')->getAttribute('class'));
        $this->assertSame('scene plain', $scene('default 1')->getAttribute('class'));
        $this->assertStringContainsString('h-full w-full object-cover', $page->query('.//img', $scene('default 1'))->item(0)->getAttribute('class'));

        foreach (['nang-pho', 'kem-tuyet', 'hong-tra'] as $theme) {
            app(ShopSettings::class)->save(compact('theme'));
            $hero = $this->dom($this->get('/')->getContent())->query('//main//section[1]//img');
            $this->assertGreaterThan(1, $hero->length);
            foreach ($hero as $img) {
                $this->assertStringContainsString('cup', $img->getAttribute('src'), $theme);
            }
        }
    }

    public function test_burst_theme_only_mentions_groups_the_menu_has(): void
    {
        app(ShopSettings::class)->save(['theme' => 'tran-chau-no']);
        $cake = $this->product();
        $this->group($cake, 'Cốt', ['Vani' => 0]);
        $intro = fn () => $this->text($this->dom($this->get('/')->getContent()), '//main//section[1]//h1/following-sibling::p');
        $steps = fn () => $this->text($this->dom($this->get('/')->getContent()), '//main//ol');

        $this->assertStringEndsWith('Chọn đúng ý bạn, quán làm đúng vậy.', $intro());
        $this->assertStringContainsString('Chỉnh theo ý', $steps());
        $this->assertStringContainsString('Chọn thêm nếu thích', $steps());
        $this->assertDoesNotMatchRegularExpression('/size|đường|đá|topping/iu', $intro().$steps());

        $this->group($cake, 'Size', ['Nhỏ' => 0]);
        $this->assertStringEndsWith('Size, bạn chỉnh sao quán pha vậy.', $intro());
        $this->assertStringContainsString('Size theo ý bạn', $steps());
        $this->assertStringNotContainsString('topping', mb_strtolower($steps()));

        $this->asDrink($this->product('Trà', 25000), ['Kem' => 5000]);
        $this->assertStringEndsWith('Size, đường, đá, topping, bạn chỉnh sao quán pha vậy.', $intro());
        foreach (['Chỉnh vị', 'Size, đường, đá theo ý bạn', 'Thêm topping', 'Thêm bao nhiêu cũng được'] as $text) {
            $this->assertStringContainsString($text, $steps());
        }
    }

    public function test_label_theme_prints_the_real_defaults_of_the_hero(): void
    {
        $tea = $this->asDrink($this->product('Trà', 25000, ['is_featured' => true]));
        $this->assertSame('Size: Nhỏ (S) | Đường: 100% | Đá: 100%', $this->text($this->dom($this->get('/')->getContent()), '//*[@data-tem-line]'));
        $tea->optionGroups()->detach();
        $this->assertSame(0, $this->dom($this->get('/')->getContent())->query('//*[@data-tem-line]')->length);
    }

    public function test_home_and_menu_queries_do_not_grow_with_products(): void
    {
        $count = function (string $url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $add = fn (int $from, int $to) => array_map(fn ($i) => $this->asDrink($this->product("Trà $i", 20000), ['Kem' => 5000]), range($from, $to));
        $add(1, 5);
        $five = [];
        foreach (array_keys(config('themes')) as $theme) {
            app(ShopSettings::class)->save(compact('theme'));
            $five[$theme] = [$count('/'), $count('/menu')];
        }
        $add(6, 50);
        foreach ($five as $theme => $before) {
            app(ShopSettings::class)->save(compact('theme'));
            $this->assertSame($before, [$count('/'), $count('/menu')], $theme);
        }
        $this->assertSame($count('/san-pham/tra-1'), $count('/san-pham/tra-2'));
    }
}
