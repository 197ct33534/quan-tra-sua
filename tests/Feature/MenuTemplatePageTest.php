<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\MenuDraft;
use App\Services\MenuTemplates;
use App\Services\OptionGroupWriter;
use App\Support\Preset;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

/** Trang chọn mẫu theo ngành và xem trước. Lưu nằm ở MenuTemplateApplyTest. */
class MenuTemplatePageTest extends TestCase
{
    use ReadsForms, RefreshDatabase;

    /** Sáu mẫu thật. Các test khác dùng mẫu nhỏ bên dưới, để sửa giá trong config không làm hỏng test. */
    private array $real;

    protected function setUp(): void
    {
        parent::setUp();
        $this->real = config('menu_templates');
        config()->set('menu_templates', ['pho' => [
            'name' => 'Phở, bún', 'sort_order' => 30,
            'groups' => [
                'to' => ['own' => true] + Preset::single('Cỡ tô', 10, [Preset::option('Tô thường', default: true), Preset::option('Tô lớn', price: 10000)]),
                'thit' => Preset::single('Loại thịt', 20, [Preset::option('Tái', default: true), Preset::option('Chín')]),
                'mon-them' => Preset::multiple('Món thêm', 30, [Preset::option('Trứng chần', price: 5000), Preset::option('Quẩy', price: 5000)], 3),
            ],
            'categories' => [
                'pho' => ['name' => 'Phở', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
                    'pho-bo' => ['name' => 'Phở bò', 'price' => 50000, 'groups' => ['to', 'thit', 'mon-them']],
                    'pho-ga' => ['name' => 'Phở gà', 'price' => 45000, 'groups' => ['to']],
                ]],
                'bun' => ['name' => 'Bún', 'tone' => 'yolk', 'image_style' => 'plate', 'products' => [
                    'bun-rieu' => ['name' => 'Bún riêu', 'price' => 40000, 'groups' => ['mon-them']],
                ]],
            ],
        ]]);
        $this->as('admin');
    }

    private function as(string $role): static
    {
        return $this->actingAs(User::factory()->create(compact('role')));
    }

    private function open(string $key = 'pho'): DOMXPath
    {
        return $this->dom($this->get(route('admin.menu-templates.show', $key))->assertOk());
    }

    private function preview(array $input, array $headers = []): TestResponse
    {
        return $this->post(route('admin.menu-templates.preview', 'pho'), $input + ['form_end' => '1'], $headers);
    }

    private function dom(TestResponse $response): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());

        return new DOMXPath($dom);
    }

    private function text(DOMXPath $page, string $query): string
    {
        $nodes = $page->query($query);
        $this->assertSame(1, $nodes->length, $query);

        return trim(preg_replace('/\s+/u', ' ', $nodes->item(0)->textContent));
    }

    private function row(DOMXPath $page, string $product): string
    {
        return $this->text($page, "//*[@data-result='$product']");
    }

    /** Chữ của khung một nhóm. */
    private function group(DOMXPath $page, string $key): string
    {
        return $this->text($page, "//*[@id='nhom-$key']");
    }

    private function field(DOMXPath $page, string $name, ?string $value = null, bool $hidden = false): DOMElement
    {
        $nodes = $page->query("//*[@name='$name']".($hidden ? '' : "[not(@type='hidden')]").($value === null ? '' : "[@value='$value']"));
        $this->assertSame(1, $nodes->length, $name);

        return $nodes->item(0);
    }

    /** Lời nhắc chọn cách xử lý nhóm trùng tên có đang hiện không. */
    private function asks(DOMXPath $page, string $group): bool
    {
        $note = $page->query("//*[@data-ask='$group']");
        $this->assertSame(1, $note->length);
        $this->assertSame('Bạn chọn một cách nhé.', trim($note->item(0)->textContent));

        return ! $note->item(0)->hasAttribute('hidden');
    }

    /** Nhóm dùng chung quán đang có, giống mẫu trừ những gì `$change` sửa. */
    private function existing(string $key, array $change = []): OptionGroup
    {
        $data = OptionGroupWriter::fromPreset(MenuTemplates::find('pho')['groups'][$key]);

        return app(OptionGroupWriter::class)->save(new OptionGroup, array_replace_recursive($data, $change));
    }

    private function category(string $name, bool $active = true): Category
    {
        return Category::create(['name' => $name, 'slug' => uniqid(), 'is_active' => $active]);
    }

    private function version(): string
    {
        return (new MenuDraft('pho', MenuTemplates::find('pho')))->version();
    }

    public function test_the_picker_lists_the_six_templates(): void
    {
        config()->set('menu_templates', $this->real);
        $page = $this->dom($this->get(route('admin.menu-templates.index'))->assertOk());

        $cards = [];
        foreach ($page->query('//a[starts-with(@href, "'.route('admin.menu-templates.index').'/")]') as $card) {
            $cards[basename($card->getAttribute('href'))] = trim(preg_replace('/\s+/u', ' ', $card->textContent));
        }
        $this->assertSame(['tra-sua', 'ca-phe', 'pho-bun', 'banh-mi', 'pizza', 'banh-kem'], array_keys($cards));
        foreach (MenuTemplates::all() as $key => $template) {
            $products = array_merge(...array_values(array_column($template['categories'], 'products')));
            $this->assertStringContainsString($template['name'], $cards[$key]);
            $this->assertStringContainsString(count($products).' món', $cards[$key]);
            $this->assertStringContainsString(implode(', ', array_column($template['groups'], 'name')), $cards[$key]);
        }
    }

    public function test_every_real_template_opens(): void
    {
        config()->set('menu_templates', $this->real);
        foreach (MenuTemplates::all() as $key => $template) {
            $page = $this->open($key);
            $this->assertSame("Mẫu {$template['name']}", $this->text($page, '//h1'));
            foreach ($template['categories'] as $category) {
                foreach (array_keys($category['products']) as $product) {
                    $this->assertStringContainsString('Thêm nhanh được', $this->row($page, $product));
                }
            }
        }
    }

    public function test_only_the_owner_finds_and_opens_templates(): void
    {
        $urls = [['get', route('admin.menu-templates.index')], ['get', route('admin.menu-templates.show', 'pho')], ['post', route('admin.menu-templates.preview', 'pho')]];
        $link = 'href="'.$urls[0][1].'"';
        $this->get(route('admin.products.index'))->assertSee($link, false)->assertSee('Dùng mẫu theo ngành');
        foreach (['staff', 'customer'] as $role) {
            $this->as($role);
            foreach ($urls as [$method, $url]) {
                $this->$method($url)->assertForbidden();
            }
        }
        $this->as('staff')->get(route('admin.products.index'))->assertOk()->assertDontSee($link, false);
    }

    public function test_the_dashboard_offers_templates_only_while_the_menu_is_empty(): void
    {
        $link = 'href="'.route('admin.menu-templates.index').'"';
        $category = $this->category('Phở');
        $this->get(route('admin.dashboard'))->assertSee('Quán chưa có món nào')->assertSee($link, false);

        $category->products()->create(['name' => 'Phở bò', 'slug' => 'pho-bo', 'price' => 1000, 'is_available' => false]);
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Quán chưa có món nào')->assertDontSee($link, false);
    }

    public function test_an_unknown_template_is_not_found(): void
    {
        foreach (['la', 'pho.name'] as $key) {
            $this->get(route('admin.menu-templates.show', $key))->assertNotFound();
            $this->post(route('admin.menu-templates.preview', $key))->assertNotFound();
        }
    }

    public function test_the_products_menu_item_is_highlighted_on_template_pages(): void
    {
        foreach ([route('admin.menu-templates.index'), route('admin.menu-templates.show', 'pho')] as $url) {
            $page = $this->dom($this->get($url));
            $this->assertSame('Món', $this->text($page, '//*[@id="admin-sidebar"]//a[@aria-current="page"]'));
        }
    }

    public function test_an_empty_shop_submits_every_documented_field_with_form_end_last(): void
    {
        $response = $this->get(route('admin.menu-templates.show', 'pho'))->assertOk();
        $pairs = $this->formPairs($response->getContent());
        $fields = $this->parseFields($pairs);
        unset($fields['_token']);

        $this->assertSame(['form_end', '1'], end($pairs));
        $this->assertEquals([
            'groups' => [
                'to' => ['use' => 'new', 'prices' => ['to-thuong' => '0', 'to-lon' => '10000']],
                'thit' => ['use' => 'new', 'prices' => ['tai' => '0', 'chin' => '0']],
                'mon-them' => ['use' => 'new', 'prices' => ['trung-chan' => '5000', 'quay' => '5000']],
            ],
            'products' => ['pho-bo' => ['on' => '1', 'price' => '50000'], 'pho-ga' => ['on' => '1', 'price' => '45000'], 'bun-rieu' => ['on' => '1', 'price' => '40000']],
            'open' => '0',
            'template' => 'pho',
            'version' => $this->version(),
            'form_end' => '1',
        ], $fields);

        $page = $this->dom($response);
        $this->assertSame(route('admin.menu-templates.store', 'pho'), $page->query('//form[@data-menu-template]')->item(0)->getAttribute('action'));
        $button = $page->query('//*[contains(@class, "save-actions")]//button[not(ancestor::*[@hidden])]')->item(0);
        $this->assertSame('Xem lại giá và tình trạng', trim($button->textContent));
        $this->assertSame(route('admin.menu-templates.preview', 'pho'), strtok($button->getAttribute('formaction'), '#'));
        $this->assertSame('Tạo các món đã chọn', $this->text($page, '//button[@data-create]'));
    }

    /** Ô ẩn đi trước để bỏ chọn vẫn gửi lên, khác với chưa gửi gì. */
    public function test_unticked_boxes_still_submit_a_value(): void
    {
        $page = $this->open();
        foreach (['products[pho-bo][on]' => '0', 'groups[to][use]' => 'none', 'open' => '0'] as $name => $value) {
            $boxes = $page->query("//input[@name='$name']");
            $this->assertSame(['hidden', $value, 'checkbox'], [$boxes->item(0)->getAttribute('type'), $boxes->item(0)->getAttribute('value'), $boxes->item(1)->getAttribute('type')]);
        }
    }

    public function test_products_show_what_customers_are_asked_and_pay(): void
    {
        $page = $this->open();

        $this->assertSame('Cỡ tô, Loại thịt, Món thêm Khách trả: Tô thường 50.000đ · Tô lớn 60.000đ Thêm nhanh được', $this->row($page, 'pho-bo'));
        $this->assertSame('Món thêm Khách trả: 40.000đ Thêm nhanh được', $this->row($page, 'bun-rieu'));
        $this->assertStringContainsString('Chọn một · bắt buộc · riêng từng món', $this->group($page, 'to'));
        $this->assertStringContainsString('Chọn nhiều, tối đa 3 · dùng chung', $this->group($page, 'mon-them'));
        $this->assertStringContainsString('Tô thường (chọn sẵn), Tô lớn +10.000đ', $this->group($page, 'to'));
    }

    public function test_every_price_box_has_a_name_of_its_own_for_screen_readers(): void
    {
        $page = $this->open();
        $names = [];
        foreach ($page->query('//input[@type="number"]') as $input) {
            $names[$input->getAttribute('name')] = $this->text($page, "//label[@for='{$input->getAttribute('id')}']");
        }
        $this->assertSame('Tô lớn, phụ thu của nhóm Cỡ tô', $names['groups[to][prices][to-lon]']);
        $this->assertSame('Giá Phở bò', $names['products[pho-bo][price]']);
        $this->assertCount(9, array_unique($names));
    }

    public function test_each_selling_state_has_its_own_words_and_colour(): void
    {
        $meat = $this->existing('thit');
        $this->category('Bún', active: false);
        $badge = fn (string $product) => $this->open()->query("//*[@data-result='$product']//*[@data-state]")->item(0);
        $state = fn (string $product) => [trim($badge($product)->textContent), $badge($product)->getAttribute('class')];

        $meat->options()->where('is_default', true)->update(['is_available' => false]);
        [$choose, $chooseClass] = $state('pho-bo');
        $this->assertSame('Khách cần tự chọn Loại thịt', $choose);
        $this->assertStringContainsString('bg-yolk', $chooseClass);

        $meat->options()->update(['is_available' => false]);
        [$blocked, $blockedClass] = $state('pho-bo');
        $this->assertSame('Chưa bán được: nhóm Loại thịt đã hết mọi lựa chọn', $blocked);
        $this->assertStringContainsString('bg-[#ffe1d9]', $blockedClass);

        $this->assertSame('Chưa bán được: danh mục Bún đang ẩn', $state('bun-rieu')[0]);
        $this->assertStringContainsString('bg-matcha', $state('pho-ga')[1]);
    }

    public function test_an_equivalent_group_is_chosen_with_its_own_content_shown(): void
    {
        $group = $this->existing('thit', ['default' => 1, 'options' => [['price' => 3000, 'is_available' => false]]]);
        $page = $this->open();

        $this->assertTrue($this->field($page, 'groups[thit][use]', (string) $group->id)->hasAttribute('checked'));
        $this->assertFalse($this->field($page, 'groups[thit][use]', 'new')->hasAttribute('checked'));
        $this->assertFalse($this->field($page, 'groups[thit][use]', 'none')->hasAttribute('checked'));
        $this->assertFalse($this->asks($page, 'thit'));
        $text = $this->group($page, 'thit');
        $this->assertStringContainsString('Quán đã có nhóm cùng tên, nội dung giống mẫu', $text);
        $this->assertStringContainsString('Dùng nhóm đang có: Tái +3.000đ (hết), Chín (chọn sẵn)', $text);
        $this->assertStringContainsString('Nhóm này chọn sẵn Chín, mẫu chọn sẵn Tái.', $text);
        $described = $this->field($page, 'groups[thit][use]', (string) $group->id)->getAttribute('aria-describedby');
        $this->assertStringContainsString('Nhóm này chọn sẵn Chín, mẫu chọn sẵn Tái.', $this->text($page, "//*[@id='$described']"));
    }

    public function test_a_different_group_waits_for_a_decision(): void
    {
        $group = $this->existing('mon-them', ['max_select' => 1]);
        $response = $this->get(route('admin.menu-templates.show', 'pho'));
        $page = $this->dom($response);
        $fields = $this->formFields($response->getContent());

        // Tên phải gửi kèm dù chưa chọn gì: thiếu nó thì bước lưu coi như chủ quán chưa được hỏi.
        $this->assertSame(['name' => 'Món thêm (Phở, bún)', 'prices' => ['trung-chan' => '5000', 'quay' => '5000']], $fields['groups']['mon-them']);
        $this->assertSame(0, $page->query('//input[@name="groups[mon-them][use]"][@type="hidden"]')->length);
        $this->assertTrue($this->asks($page, 'mon-them'));
        $text = $this->group($page, 'mon-them');
        $this->assertStringContainsString('Quán đã có nhóm cùng tên, nội dung khác mẫu', $text);
        $this->assertStringContainsString('Dùng nhóm đang có: Trứng chần +5.000đ, Quẩy +5.000đ Chọn nhiều, tối đa 1', $text);
        $this->assertSame('Cỡ tô, Loại thịt Khách trả: Tô thường 50.000đ · Tô lớn 60.000đ Thêm nhanh được', $this->row($page, 'pho-bo'));

        foreach ([(string) $group->id, 'new', 'none'] as $use) {
            $sent = ['groups' => ['mon-them' => ['use' => $use] + $fields['groups']['mon-them']]] + $fields;
            $page = $this->dom($this->preview($sent));
            $this->assertTrue($this->field($page, 'groups[mon-them][use]', $use)->hasAttribute('checked'), $use);
            $this->assertFalse($this->asks($page, 'mon-them'), $use);
            $this->assertEquals($sent['groups']['mon-them'], $this->parseFields($this->formPairs($page->document->saveHTML()))['groups']['mon-them']);
        }
    }

    public function test_two_groups_of_the_same_name_are_both_offered(): void
    {
        $first = $this->existing('mon-them');
        $second = $this->existing('mon-them', ['options' => [['price' => 9000]]]);
        $page = $this->open();

        $this->assertStringContainsString('Quán đã có 2 nhóm cùng tên', $this->group($page, 'mon-them'));
        $this->assertStringContainsString('Trứng chần +9.000đ', $this->group($page, 'mon-them'));
        $this->assertFalse($this->field($page, 'groups[mon-them][use]', (string) $first->id)->hasAttribute('checked'));
        $this->assertFalse($this->field($page, 'groups[mon-them][use]', (string) $second->id)->hasAttribute('checked'));
    }

    public function test_a_group_nobody_uses_needs_no_decision(): void
    {
        $this->existing('mon-them', ['max_select' => 1]);
        $page = $this->dom($this->preview(['products' => ['pho-bo' => ['on' => '0', 'price' => '1'], 'bun-rieu' => ['on' => '0', 'price' => '1']]]));

        $this->assertFalse($this->asks($page, 'mon-them'));
        $this->assertSame('', $page->query('//*[@data-undecided]')->item(0)->getAttribute('data-undecided'));
        $this->assertSame('mon-them', $this->open()->query('//*[@data-undecided]')->item(0)->getAttribute('data-undecided'));
    }

    /** Bấm Xem lại thì trang nhảy tới danh sách món, còn nhóm bị hỏi lại nằm phía trên. */
    public function test_undecided_groups_are_linked_from_the_top_of_the_products(): void
    {
        $note = '//*[@id="cac-mon"]//*[@data-asks]';
        $this->assertTrue($this->open()->query($note)->item(0)->hasAttribute('hidden'));

        $this->existing('mon-them', ['max_select' => 1]);
        $this->existing('thit', ['options' => [2 => ['name' => 'Nạm', 'price' => 0]]]);
        foreach ([$this->get(route('admin.menu-templates.show', 'pho')), $this->preview([]), $this->preview([], ['X-Requested-With' => 'XMLHttpRequest'])] as $response) {
            $page = $this->dom($response);
            $shown = $page->query('//*[@data-asks]')->item(0);
            $this->assertFalse($shown->hasAttribute('hidden'));
            $this->assertSame('Bạn cần chọn cách dùng nhóm: Loại thịt, Món thêm.', trim(preg_replace('/\s+/u', ' ', $shown->textContent)));
            $links = iterator_to_array($page->query('.//a', $shown));
            $this->assertSame(['#nhom-thit', '#nhom-mon-them'], array_map(fn ($link) => $link->getAttribute('href'), $links));
        }
        $this->assertTrue($this->dom($this->preview(['groups' => ['thit' => ['use' => 'none'], 'mon-them' => ['use' => 'none']]]))->query($note)->item(0)->hasAttribute('hidden'));
    }

    /** Trình duyệt khôi phục nút tròn theo thứ tự chứ không theo giá trị: có thêm nhóm trùng tên thì lùi lại sẽ chọn nhầm nhóm đó. */
    public function test_browsers_do_not_restore_how_a_group_is_used(): void
    {
        $this->existing('mon-them', ['max_select' => 1]);
        $boxes = $this->open()->query('//input[starts-with(@name, "groups[") and contains(@name, "[use]")]');
        $this->assertSame(7, $boxes->length);
        foreach ($boxes as $box) {
            $this->assertSame('off', $box->getAttribute('autocomplete'));
        }
        $this->assertSame(0, $this->open()->query('//form[@data-menu-template][@autocomplete] | //input[@type="number"][@autocomplete]')->length);
    }

    public function test_a_wrong_price_is_said_instead_of_a_free_product(): void
    {
        $page = $this->dom($this->preview(['products' => ['pho-ga' => ['on' => '1', 'price' => '55.000']]]));
        $this->assertSame('Cỡ tô Giá chưa đúng, bạn nhập chỉ chữ số, ví dụ 55000.', $this->row($page, 'pho-ga'));
        $this->assertStringContainsString('Thêm nhanh được', $this->row($page, 'pho-bo'));
    }

    public function test_a_failed_recalculation_has_a_notice_waiting(): void
    {
        $page = $this->open();
        $this->assertSame('Chưa tính lại được giá. Bạn bấm Xem lại giá và tình trạng nhé.', $this->text($page, '//*[contains(@class, "save-actions")]//*[@data-failed][@hidden]'));
    }

    /** Nhóm đang chọn vừa bị đổi tên: hiện ô bỏ trống thì gửi lại là âm thầm bỏ câu hỏi. */
    public function test_a_chosen_group_that_disappeared_is_asked_again(): void
    {
        $page = $this->dom($this->preview(['groups' => ['mon-them' => ['use' => '999', 'name' => 'Đồ thêm', 'prices' => ['quay' => '7000']]]]));

        $this->assertTrue($this->asks($page, 'mon-them'));
        $fields = $this->parseFields($this->formPairs($page->document->saveHTML()));
        $this->assertArrayNotHasKey('use', $fields['groups']['mon-them']);
        $this->assertSame('radio', $this->field($page, 'groups[mon-them][use]', 'new')->getAttribute('type'));

        $page = $this->dom($this->preview(['groups' => ['mon-them' => ['use' => 'new'] + $fields['groups']['mon-them']]]));
        $this->assertSame(['checkbox', true], [($box = $this->field($page, 'groups[mon-them][use]'))->getAttribute('type'), $box->hasAttribute('checked')]);
    }

    public function test_existing_products_and_categories_are_named_and_not_offered(): void
    {
        $this->category('phở')->products()->create(['name' => 'Phở Gà', 'slug' => 'pho-ga', 'price' => 1000]);
        $this->category('Bún', active: false)->products()->create(['name' => 'Bún riêu', 'slug' => 'bun-rieu', 'price' => 1000]);
        $response = $this->get(route('admin.menu-templates.show', 'pho'));
        $page = $this->dom($response);

        $this->assertSame(['pho-bo'], array_keys($this->formFields($response->getContent())['products']));
        $this->assertSame('Quán đã có món này', $this->row($page, 'pho-ga'));
        $this->assertStringContainsString('Quán đã có danh mục này', $this->text($page, '//*[@id="danh-muc-pho"]'));
        $this->assertStringNotContainsString('đang ẩn', $this->text($page, '//*[@id="danh-muc-pho"]'));
        $this->assertStringContainsString('Quán đã có danh mục này, đang ẩn', $this->text($page, '//*[@id="danh-muc-bun"]'));
        // Danh mục không còn món nào chọn được thì không có ô chọn cả danh mục.
        $this->assertSame(1, $page->query('//input[@data-check-all]')->length);
        $this->assertSame(1, $page->query('//*[@data-category]')->length);
    }

    /** Những gì chủ quán đã sửa so với lúc mở trang. */
    private function edited(): array
    {
        return [
            'groups' => [
                'to' => ['use' => 'new', 'prices' => ['to-thuong' => '0', 'to-lon' => '12000']],
                'thit' => ['use' => 'none', 'prices' => ['tai' => '0', 'chin' => '']],
                'mon-them' => ['use' => 'new', 'prices' => ['trung-chan' => '6000', 'quay' => '4000']],
            ],
            'products' => ['pho-bo' => ['on' => '1', 'price' => '55000'], 'pho-ga' => ['on' => '0', 'price' => '46000'], 'bun-rieu' => ['on' => '1', 'price' => '-5']],
            'open' => '1', 'template' => 'pho', 'version' => 'cu', 'form_end' => '1',
        ];
    }

    public function test_the_preview_button_recalculates_and_keeps_everything_typed(): void
    {
        $response = $this->preview($this->edited())->assertOk();
        $fields = $this->formFields($response->getContent());
        unset($fields['_token']);

        $this->assertEquals(['version' => $this->version()] + $this->edited(), $fields);
        $this->assertSame('Cỡ tô, Món thêm Khách trả: Tô thường 55.000đ · Tô lớn 67.000đ Thêm nhanh được', $this->row($this->dom($response), 'pho-bo'));
        $response->assertSee('</html>', false);
    }

    public function test_scripts_get_only_the_products(): void
    {
        foreach ([['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'], ['Accept' => 'application/json']] as $headers) {
            $response = $this->preview($this->edited(), $headers)->assertOk()->assertDontSee('<html', false)->assertDontSee('form_end', false);
            $this->assertStringContainsString('Tô lớn 67.000đ', $this->row($this->dom($response), 'pho-bo'));
        }
    }

    /** Danh sách đổi giữa chừng thì script phải biết, để không hiện giá của một danh sách chủ quán chưa nhìn thấy. */
    public function test_scripts_can_tell_that_the_list_changed_under_the_page(): void
    {
        $open = $this->open();
        $sent = $this->field($open, 'version', null, true)->getAttribute('value');
        $seen = fn () => $this->dom($this->preview(['version' => $sent] + $this->edited(), ['X-Requested-With' => 'XMLHttpRequest']))
            ->query('//*[@data-version]')->item(0)->getAttribute('data-version');
        $this->assertSame($sent, $seen());
        $this->existing('mon-them');
        $this->assertNotSame($sent, $seen());

        $notice = $open->query('//*[@data-stale]')->item(0);
        $this->assertTrue($notice->hasAttribute('hidden'));
        $this->assertSame('Danh sách vừa thay đổi. Bấm Xem lại, giá bạn đã nhập vẫn còn.', $this->text($open, '//*[@data-stale]'));
        $this->assertSame(route('admin.menu-templates.preview', 'pho'), strtok($open->query('.//button', $notice)->item(0)->getAttribute('formaction'), '#'));
    }

    public function test_a_price_that_is_only_a_minimum_says_from_like_the_menu_does(): void
    {
        $meat = $this->existing('thit');
        $meat->options()->where('is_default', true)->update(['is_available' => false]);
        $page = $this->open();
        $this->assertStringContainsString('Khách trả: Tô thường từ 50.000đ · Tô lớn từ 60.000đ', $this->row($page, 'pho-bo'));
        $this->assertStringNotContainsString('từ ', $this->row($page, 'pho-ga'));

        // Không còn gì để chọn thì trang bán hàng cũng không ghi "Từ".
        $meat->options()->update(['is_available' => false]);
        $this->assertStringContainsString('Khách trả: Tô thường 50.000đ · Tô lớn 60.000đ', $this->row($this->open(), 'pho-bo'));
    }

    public function test_previewing_writes_nothing_and_survives_broken_input(): void
    {
        $this->existing('mon-them', ['max_select' => 1]);
        $dump = fn () => array_map(fn ($table) => DB::table($table)->get()->toJson(), ['categories', 'products', 'option_groups', 'options', 'option_group_product', 'settings']);
        $before = $dump();
        foreach ([
            $this->edited(), ['groups' => 'x', 'products' => 'x', 'open' => ['x']],
            ['groups' => ['to' => 'x', 'thit' => ['use' => ['x'], 'prices' => 'x'], 'mon-them' => ['use' => 'new', 'name' => ['x'], 'prices' => ['quay' => ['x']]]],
                'products' => ['pho-bo' => 'x', 'pho-ga' => ['on' => ['x'], 'price' => ['x']], 'la' => ['on' => '1']]],
        ] as $i => $input) {
            $this->assertSame(200, $this->preview($input + ['form_end' => '1'])->status(), "Trường hợp $i");
        }
        $this->assertSame($before, $dump());
    }

    /** Dòng bị cắt mất mà vẽ lại thì món đã bỏ được chọn lại với giá mẫu, và form mới lại có `form_end` nên bước lưu không biết. */
    public function test_a_truncated_form_is_never_redrawn(): void
    {
        $cut = $this->edited();
        unset($cut['products']['bun-rieu'], $cut['form_end']);

        $send = fn (array $headers = []) => $this->post(route('admin.menu-templates.preview', 'pho'), $cut, $headers);
        $send()->assertStatus(422)->assertSee('Form quá dài nên máy chủ chưa nhận đủ')
            ->assertSee('những giá đã nhập vẫn còn')->assertDontSee('name="products', false)->assertDontSee('form_end', false);
        foreach ([['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'], ['Accept' => 'application/json']] as $headers) {
            $send($headers)->assertStatus(422)->assertDontSee('data-result', false)->assertDontSee('<html', false);
        }
        $this->assertStringContainsString('Những gì đã nhập vẫn còn trên trang.', $this->text($this->open(), '//*[contains(@class, "save-actions")]//*[@data-truncated][@hidden]'));
    }

    /** Địa chỉ xem lại nằm trên thanh trình duyệt sau khi bấm nút. */
    public function test_opening_the_preview_address_directly_leads_to_the_template(): void
    {
        $this->withSession(['error' => 'Báo từ lần gửi trước', '_flash' => ['new' => [], 'old' => ['error']]])
            ->get(route('admin.menu-templates.preview', 'pho'))->assertRedirect(route('admin.menu-templates.show', 'pho'));
        $this->get(route('admin.menu-templates.show', 'pho'))->assertSee('Báo từ lần gửi trước');
        $this->get(route('admin.menu-templates.preview', 'la'))->assertNotFound();
    }

    /** @param  array<string, string>  $errors  Như lúc bước lưu từ chối. */
    private function refuse(array $input, array $errors): void
    {
        $this->withSession(['_old_input' => $input, 'errors' => (new ViewErrorBag)->put('default', new MessageBag($errors)), '_flash' => ['new' => [], 'old' => ['_old_input', 'errors']]]);
    }

    public static function refusals(): array
    {
        return [
            'giá món' => ['products.pho-bo.price', 'products[pho-bo][price]'],
            'phụ thu' => ['groups.to.prices.to-lon', 'groups[to][prices][to-lon]'],
            'tên nhóm mới' => ['groups.mon-them.name', 'groups[mon-them][name]'],
            'cách dùng nhóm trùng tên' => ['groups.mon-them.use', 'groups[mon-them][use]', 3],
            'cách dùng nhóm không trùng tên' => ['groups.to.use', 'groups[to][use]'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_each_error_sits_next_to_its_field(string $key, string $name, int $count = 1): void
    {
        $this->existing('mon-them', ['max_select' => 1]);
        $this->refuse($this->edited(), [$key => 'Câu báo lỗi ở ô này.']);
        $page = $this->open();

        $fields = $page->query("//*[@name='$name'][not(@type='hidden')]");
        $this->assertSame($count, $fields->length);
        foreach ($fields as $field) {
            $this->assertSame('true', $field->getAttribute('aria-invalid'));
            $described = array_map(fn (string $id) => $page->query("//*[@id='$id']")->item(0)?->textContent, explode(' ', $field->getAttribute('aria-describedby')));
            $this->assertStringContainsString('Câu báo lỗi ở ô này.', implode(' ', $described));
        }
        $this->assertSame(1, $page->query('//form[@data-menu-template]//*[contains(@class, "field-error")]')->length);
        $this->assertGreaterThan(1, $page->query('//form[@data-menu-template]//input[@aria-describedby][not(@aria-invalid)]')->length);
    }

    public function test_choosing_nothing_is_reported_above_the_products(): void
    {
        $this->refuse($this->edited(), ['products' => 'Bạn chưa chọn món nào.']);

        $this->assertSame('Bạn chưa chọn món nào.', $this->text($this->open(), '//*[@id="cac-mon"]//*[contains(@class, "field-error")]'));
    }

    public function test_a_refused_form_reopens_with_what_was_typed_and_a_fresh_version(): void
    {
        $this->refuse($this->edited(), ['products.bun-rieu.price' => 'Giá sai.']);
        $fields = $this->formFields($this->get(route('admin.menu-templates.show', 'pho'))->getContent());
        unset($fields['_token']);
        $this->assertEquals(['version' => $this->version()] + $this->edited(), $fields);
    }

    /** Nhóm khác nội dung do chủ quán tự chọn chỉ được giữ khi mã phiên bản đã gửi còn đúng, nên mã đó phải tới được MenuDraft. */
    public function test_a_refused_form_keeps_the_group_chosen_by_hand_until_the_list_changes(): void
    {
        $group = $this->existing('mon-them', ['max_select' => 1]);
        $form = array_replace_recursive($this->edited(), ['version' => $this->version(), 'groups' => ['mon-them' => ['use' => (string) $group->id, 'name' => 'Đồ thêm']]]);
        $reopen = function () use ($form, $group) {
            $this->refuse($form, ['products.bun-rieu.price' => 'Giá sai.']);
            $page = $this->open();

            return [$this->field($page, 'groups[mon-them][use]', (string) $group->id)->hasAttribute('checked'), $this->asks($page, 'mon-them')];
        };
        $this->assertSame([true, false], $reopen());

        $group->options()->update(['price' => 1000]);
        $this->assertSame([false, true], $reopen());
    }

    /** Form khác, hay mẫu khác, vừa báo lỗi ở tab bên cạnh cũng để lại dữ liệu cũ. */
    public function test_leftovers_of_another_form_or_template_are_ignored(): void
    {
        foreach ([['template' => null], ['template' => 'pizza'], ['template' => ['pho']]] as $other) {
            $this->refuse($other + $this->edited(), []);
            $fields = $this->formFields($this->get(route('admin.menu-templates.show', 'pho'))->getContent());
            $this->assertSame(['50000', '0'], [$fields['products']['pho-bo']['price'], $fields['open']]);
        }
    }

    /** Gửi đúng form của trang tới bước lưu thật, qua cả hai đường từ chối: báo lỗi ô nhập và danh sách vừa đổi. */
    public function test_both_ways_of_refusing_reopen_the_page_with_what_was_typed(): void
    {
        $url = route('admin.menu-templates.show', 'pho');
        $form = array_replace_recursive($this->formFields($this->get($url)->getContent()), ['products' => ['pho-bo' => ['price' => '55000'], 'pho-ga' => ['on' => '0']], 'groups' => ['to' => ['prices' => ['to-lon' => '12000']]]]);
        $typed = function () use ($url) {
            $fields = $this->formFields($this->get($url)->getContent());

            return [$fields['products']['pho-bo']['price'], $fields['products']['pho-ga']['on'], $fields['groups']['to']['prices']['to-lon']];
        };

        $this->post(route('admin.menu-templates.store', 'pho'), array_replace_recursive($form, ['products' => ['bun-rieu' => ['price' => '40.000']]]))
            ->assertRedirect($url)->assertSessionHasErrors('products.bun-rieu.price');
        $this->assertSame(['55000', '0', '12000'], $typed());

        $this->existing('thit');
        $this->post(route('admin.menu-templates.store', 'pho'), $form)->assertRedirect($url)->assertSessionHas('error');
        $this->assertSame(['55000', '0', '12000'], $typed());
        $this->assertSame(0, Product::count());
    }

    /** Vừa gõ xong đã bấm Tạo thì yêu cầu xem trước có thể chen vào giữa lúc báo lỗi và lúc mở lại trang. */
    public function test_a_preview_in_between_does_not_swallow_a_refused_form(): void
    {
        $this->refuse($this->edited(), ['products.bun-rieu.price' => 'Giá món này sai.']);
        $this->preview($this->edited(), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $page = $this->open();
        $this->assertSame('55000', $this->field($page, 'products[pho-bo][price]')->getAttribute('value'));
        $this->assertStringContainsString('Giá món này sai.', $page->document->textContent);
    }

    public function test_names_from_the_shop_and_the_owner_are_escaped(): void
    {
        $nasty = '<b>Kem</b> & "sữa" \'tươi\'';
        $group = $this->existing('mon-them', ['max_select' => 1]);
        $group->options()->where('name', 'Quẩy')->update(['name' => $nasty]);
        $response = $this->preview(['groups' => ['mon-them' => ['use' => 'new', 'name' => $nasty]]])->assertDontSee('<b>Kem', false);
        $page = $this->dom($response);

        $this->assertStringContainsString($nasty, $this->group($page, 'mon-them'));
        $this->assertSame($nasty, $this->field($page, 'groups[mon-them][name]')->getAttribute('value'));
        $this->assertStringContainsString($nasty, $this->row($page, 'pho-bo'));
    }

    public function test_a_longer_menu_takes_the_same_number_of_queries(): void
    {
        $category = $this->category('Phở');
        $this->existing('mon-them');
        $add = function (int $from, int $to) use ($category) {
            foreach (range($from, $to) as $i) {
                $category->products()->create(['name' => "Món $i", 'slug' => "mon-$i", 'price' => 1000])
                    ->optionGroups()->attach(OptionGroup::create(['name' => "Nhóm $i"]));
            }
        };
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->open();
            $this->preview($this->edited())->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $add(1, 3);
        $count(); // lần đầu có thêm truy vấn nạp cài đặt quán
        $few = $count();
        $add(4, 60);

        $this->assertSame(60, Product::count());
        $this->assertSame($few, $count());
    }
}
