<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\NewOrderMessage;
use App\Services\ShopSettings;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

/** Khách luôn đọc tên đầy đủ kèm tên nhóm, chữ in ngắn chỉ dành cho nhân viên. Mã xác nhận đi theo những gì khách đọc. */
class CustomerTextTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private const CUSTOMER = ['customer_name' => 'Hà', 'phone' => '0900000002', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];

    private const MENU_CHANGED = 'Thực đơn vừa thay đổi lúc bạn đang chọn. Bạn xem lại món trong giỏ trước khi đặt nhé.';

    private function product(string $name, int $price, array $extra = []): Product
    {
        return Category::firstOrCreate(['slug' => 'mon'], ['name' => 'Món'])->products()
            ->create($extra + ['name' => $name, 'slug' => str($name)->slug(), 'price' => $price, 'is_available' => true]);
    }

    private function tea(): Product
    {
        return $this->asDrink($this->product('Trà đào', 25000), ['Kem' => 5000]);
    }

    /** Bò viên in là BV và được chọn sẵn; Trứng chần in là TC. */
    private function pho(): Product
    {
        $pho = $this->product('Phở', 50000, ['is_featured' => true]);
        $meat = $pho->optionGroups()->create(['name' => 'Loại thịt', 'product_id' => $pho->id, 'is_required' => true], ['sort_order' => 1]);
        $meat->options()->create(['name' => 'Bò viên', 'label' => 'BV', 'is_default' => true]);
        $meat->options()->create(['name' => 'Tái nạm', 'label' => 'TN', 'price' => 10000]);
        $extra = $pho->optionGroups()->create(['name' => 'Thêm', 'product_id' => $pho->id, 'is_multiple' => true], ['sort_order' => 2]);
        $extra->options()->create(['name' => 'Trứng chần', 'label' => 'TC', 'price' => 8000]);

        return $pho;
    }

    private static function group(string $name): OptionGroup
    {
        return OptionGroup::where('name', $name)->sole();
    }

    private static function option(string $group, string $name): Option
    {
        return self::group($group)->options()->where('name', $name)->sole();
    }

    private function assertFullNames(string $html, string ...$texts): void
    {
        $html = html_entity_decode($html, ENT_QUOTES);
        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/\b(BV|TN|TC)\b/', $html);
    }

    public function test_every_shared_case_reads_full_for_customers_and_short_for_staff(): void
    {
        $lines = json_decode(file_get_contents(base_path('tests/fixtures/choice-lines.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($lines);
        foreach ($lines as ['options' => $options, 'customer' => $customer, 'label' => $label]) {
            foreach ([['options' => $options], new OrderItem(['options' => $options])] as $item) {
                $this->assertSame([$customer, $label], [OrderItem::customerLine($item), OrderItem::variantLine($item)]);
            }
        }
    }

    public function test_customers_read_full_names_while_staff_print_the_short_text(): void
    {
        $pho = $this->pho();
        $line = 'Loại thịt: Bò viên | Thêm: Trứng chần';
        $this->assertFullNames($this->get('/san-pham/pho')->assertOk()->getContent(), 'Loại thịt: Bò viên', 'data-name="Trứng chần"');

        $this->actingAs($customer = User::factory()->create());
        $this->post('/gio-hang/them', $this->itemForm($pho, ['BV', 'TC']));
        $row = array_key_first(session('cart'));
        $this->assertFullNames($this->get("/san-pham/pho?edit=$row")->assertOk()->getContent(), $line);
        // Giỏ hàng tách từng lựa chọn ra một thẻ, nên so phần chữ khách đọc được.
        $this->assertFullNames(strip_tags($this->get('/gio-hang')->assertOk()->getContent()), $line);
        $this->assertFullNames($this->get('/thanh-toan')->assertOk()->getContent(), $line);

        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertSessionHas('success');
        $order = Order::sole();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertFullNames($this->get("/don-hang/$order->order_code")->assertOk()->getContent(), $line);
        $order->update(['status' => 'completed', 'completed_at' => now()]);
        $this->assertFullNames(strip_tags($this->get('/don-hang')->assertOk()->getContent()), 'Loại thịt: Bò viên', 'Thêm: Trứng chần');
        $order->update(['status' => 'pending', 'completed_at' => null]);
        $this->assertFullNames($this->get(route('checkout.success'))->assertOk()->getContent(), $line);
        $this->post(route('track.store'), ['order_code' => $order->order_code, 'phone' => $order->phone])->assertRedirect(route('track.result'));
        $this->assertFullNames($this->get(route('track.result'))->assertOk()->getContent(), $line);

        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $this->assertFullNames($this->get("/admin/orders/$order->id")->assertOk()->getContent(), $line);
        $this->assertFullNames($this->get("/admin/orders/$order->id/print")->assertOk()->getContent(), 'Loại thịt: Bò viên', '+ Trứng chần');

        $this->get("/admin/orders/$order->id/labels")->assertSee('BV | Thêm TC')->assertDontSee('Bò viên');
        $this->get('/admin/orders')->assertSee('BV | Thêm TC')->assertDontSee('Bò viên');
        $this->get('/admin/orders?view=list')->assertSee('1 Phở BV')->assertDontSee('Bò viên');
        $this->assertStringContainsString("• Phở x1\n  BV | Thêm TC\n", NewOrderMessage::for($order, 2000));
    }

    /** @return array<string, array{string}> */
    public static function themes(): array
    {
        $keys = array_keys(require __DIR__.'/../../config/themes.php');

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    #[DataProvider('themes')]
    public function test_no_theme_shows_the_short_text(string $theme): void
    {
        app(ShopSettings::class)->save(compact('theme'));
        $this->pho();
        $this->product('Nước suối', 10000);

        $this->assertFullNames($this->get('/')->assertOk()->getContent(), 'Phở');
        $this->assertFullNames($this->get('/menu')->assertOk()->getContent(), 'title="Thêm nhanh, Loại thịt: Bò viên"');
    }

    public function test_product_page_gives_the_script_the_same_text_as_the_server(): void
    {
        $dish = $this->product('Cá', 50000);
        $sauce = $dish->optionGroups()->create(['name' => 'Nước "chấm" & <rau>', 'product_id' => $dish->id, 'is_required' => true], ['sort_order' => 1]);
        $sauce->options()->create(['name' => '<b>Mắm: gừng | tỏi</b>', 'label' => 'MG', 'is_default' => true]);

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get('/san-pham/ca')->assertOk()->assertDontSee('<b>Mắm', false)->getContent());
        $page = new DOMXPath($dom);
        $this->assertSame($sauce->name, $page->evaluate('string(//fieldset/@data-group)'));
        $this->assertSame('<b>Mắm: gừng | tỏi</b>', $page->evaluate('string(//fieldset//input/@data-name)'));
        $this->assertSame('Nước "chấm" & <rau>: <b>Mắm: gừng | tỏi</b>', $page->evaluate('string(//*[@data-tem-line])'));
    }

    public function test_changing_only_the_short_text_never_asks_the_customer_again(): void
    {
        $tea = $this->tea();
        $cart = app(CartService::class);
        $fill = fn () => $cart->add($tea->fresh(), 1, $this->optionIds($tea, ['Size' => 'Vừa (M)', 'Topping' => 'Kem']));
        $fill();
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('checkout.success'));

        // Trang đặt hàng, thực đơn và trang món đều đang mở.
        $fill();
        $seen = $this->seen();
        $quick = $this->quickForm($tea);
        $form = $this->itemForm($tea, ['Size M', 'Kem']) + ['menu' => $tea->fresh()->pageDigest()];
        foreach ([['Size', 'Nhỏ (S)', 'Ly nhỏ'], ['Size', 'Vừa (M)', 'Ly vừa'], ['Đường', '100%', null], ['Topping', 'Kem', 'K']] as [$group, $name, $label]) {
            self::option($group, $name)->update(['label' => $label]);
        }

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.success'))->assertSessionMissing('error');
        $this->assertSame(['Size M | 100% Đường | 100% Đá | Topping Kem', 'Ly vừa | 100% | 100% Đá | Topping K'],
            OrderItem::orderBy('id')->get()->map(OrderItem::variantLine(...))->all());

        $this->postJson('/gio-hang/them', $quick)->assertOk()->assertJson(['message' => 'Đã thêm Trà đào vào giỏ.']);
        $this->post('/gio-hang/them', $form)->assertRedirect(route('cart.index'))
            ->assertSessionHas('success', 'Đã thêm "Trà đào" vào giỏ hàng.')->assertSessionMissing('error');

        // Dòng đang nằm trong giỏ nhận chữ in mới mà không báo gì, cả khi mở giỏ lẫn khi thêm tiếp.
        self::option('Size', 'Vừa (M)')->update(['label' => 'M']);
        $this->get('/gio-hang')->assertOk()->assertDontSee('nay là');
        $this->assertSame('M | 100% | 100% Đá | Topping K', OrderItem::variantLine(array_values($cart->items())[1]));
        self::option('Size', 'Vừa (M)')->update(['label' => null]);
        $this->assertSame([], $fill());
        $this->assertSame('Vừa (M) | 100% | 100% Đá | Topping K', OrderItem::variantLine(array_values($cart->items())[1]));
    }

    /**
     * @param  array<string, string>  $choices  Tên nhóm => tên lựa chọn, nhóm bắt buộc không nêu thì lấy mặc định.
     * @return list<int>
     */
    private function optionIds(Product $product, array $choices): array
    {
        return $product->optionGroups()->with('options')->get()->map(fn (OptionGroup $group) => isset($choices[$group->name])
            ? $group->options->firstWhere('name', $choices[$group->name])->id
            : $group->defaultOption()?->id)->filter()->values()->all();
    }

    /** @return array<string, array{callable(): mixed, string, bool}> Thay đổi, câu báo, và món thêm nhanh có đổi theo không. */
    public static function readableChanges(): array
    {
        return [
            'tên lựa chọn, chọn một' => [fn () => self::option('Đường', '100%')->update(['name' => '90%']), 'Đường: 100% nay là Đường: 90%', true],
            'tên nhóm, chọn một' => [fn () => self::group('Đường')->update(['name' => 'Độ ngọt']), 'Đường: 100% nay là Độ ngọt: 100%', true],
            'tên nhóm và tên lựa chọn, chọn một' => [function () {
                self::option('Đường', '100%')->update(['name' => 'Đậm']);
                self::group('Đường')->update(['name' => 'Trà']);
            }, 'Đường: 100% nay là Trà: Đậm', true],
            'tên lựa chọn có sẵn tên nhóm' => [fn () => self::option('Đá', '100%')->update(['name' => 'Nhiều đá']), 'Đá: 100% nay là Nhiều đá', true],
            'tên nhóm, chọn nhiều' => [fn () => self::group('Topping')->update(['name' => 'Món thêm']), 'Topping nay là Món thêm', false],
            'tên lựa chọn, chọn nhiều' => [fn () => self::option('Topping', 'Kem')->update(['name' => 'Pudding']), 'Kem nay là Pudding', false],
            'chọn một thành chọn nhiều' => [fn () => self::group('Đá')->update(['is_multiple' => true]), 'Đá (chọn một) nay là Đá (chọn nhiều)', true],
            'chọn nhiều thành chọn một' => [fn () => self::group('Topping')->update(['is_multiple' => false]), 'Topping (chọn nhiều) nay là Topping (chọn một)', false],
        ];
    }

    #[DataProvider('readableChanges')]
    public function test_what_the_customer_reads_is_confirmed_on_every_open_page(callable $change, string $notice, bool $changesQuickAdd): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Topping' => 'Kem']));
        $seen = $this->seen();
        $quick = $this->quickForm($tea);
        $form = $this->itemForm($tea, ['Size L']) + ['menu' => $tea->fresh()->pageDigest()];
        $change();

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.index'))
            ->assertSessionHas('error', "Thực đơn vừa thay đổi. $notice. Tổng tiền là 30.000đ. Bạn xem lại rồi bấm Đặt hàng lần nữa.");
        $this->assertDatabaseCount('orders', 0);

        $this->postJson('/gio-hang/them', $quick)->assertStatus($changesQuickAdd ? 422 : 200);
        $this->post('/gio-hang/them', $form)->assertSessionHas('success')->assertSessionHas('error', self::MENU_CHANGED);
        $this->assertContains('Lớn (L)', collect(session('cart'))->flatMap->options->pluck('name'));

        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('checkout.success'));
    }

    public function test_swapped_group_names_are_both_announced(): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Đường' => '50%', 'Đá' => '70%']));
        $seen = $this->seen();
        [$sugar, $ice] = [self::group('Đường'), self::group('Đá')];
        $sugar->update(['name' => 'Đá']);
        $ice->update(['name' => 'Đường']);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'Đường: 50% nay là Đá: 50%; Đá: 70% nay là Đường: 70%. '));
        $this->assertDatabaseCount('orders', 0);
    }

    /** Tên lựa chọn chứa cả tên nhóm cũ lẫn mới: dòng chữ không đổi nhưng câu hỏi trên trang món thì đổi. */
    public function test_group_rename_hidden_by_the_choice_name_is_still_explained(): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Đá' => 'Không đá']));
        $seen = $this->seen();
        self::group('Đá')->update(['name' => 'Không']);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertSessionHas('error', fn ($error) => str_contains($error, 'Thực đơn vừa thay đổi. Đá nay là Không. '));
    }

    public function test_reordering_alone_never_asks_again(): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Topping' => 'Kem']));
        $seen = $this->seen();
        $quick = $this->quickForm($tea);
        $tea->optionGroups()->updateExistingPivot(self::group('Đá')->id, ['sort_order' => 1]);
        self::option('Size', 'Nhỏ (S)')->update(['sort_order' => 999]);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.success'));
        $this->assertSame('Đá: 100% | Size: Nhỏ (S) | Đường: 100% | Topping: Kem', OrderItem::customerLine(OrderItem::sole()));
        $this->postJson('/gio-hang/them', $quick)->assertOk();
    }

    public function test_reorder_says_how_a_renamed_single_choice_group_reads_now(): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Đường' => '50%', 'Topping' => 'Kem']));
        $this->actingAs(User::factory()->create())->post('/thanh-toan', self::CUSTOMER + $this->seen());
        self::group('Đường')->update(['name' => 'Độ ngọt']);
        self::group('Topping')->update(['name' => 'Món thêm']);
        self::option('Size', 'Nhỏ (S)')->update(['label' => 'Ly nhỏ']);

        $this->post('/don-hang/'.Order::sole()->order_code.'/dat-lai')
            ->assertSessionHas('success', 'Đã thêm 1 phần theo giá hiện tại. Thực đơn vừa thay đổi. Đường: 50% nay là Độ ngọt: 50%; Topping nay là Món thêm.');
    }

    public function test_bill_lists_single_choices_on_one_line_then_each_extra(): void
    {
        $tea = $this->tea();
        app(CartService::class)->add($tea->fresh(), 1, $this->optionIds($tea, ['Size' => 'Vừa (M)', 'Đường' => '50%', 'Đá' => 'Không đá', 'Topping' => 'Kem']));
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen());

        $this->assertSame(['Size: Vừa (M) | Đường: 50% | Không đá', '+ Kem'], OrderItem::sole()->billLines());
    }

    public function test_cart_row_from_before_the_upgrade_keeps_its_old_words(): void
    {
        $row = ['size_label' => 'Vừa (M) +5.000đ', 'sugar_label' => '50% đường', 'ice_label' => 'Không đá', 'spice_label' => null, 'toppings' => [['name' => 'Kem'], ['name' => 'Thạch']]];

        $this->assertSame('Vừa (M) +5.000đ | 50% đường | Không đá | Kem, Thạch', CartService::rowLine($row));
    }

    public function test_owner_is_told_who_reads_the_short_text(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/admin/option-groups/create')->assertOk()
            ->assertSee('Để trống thì tem in tên lựa chọn. Chỉ nhân viên thấy chữ này; khách luôn thấy tên đầy đủ.')
            ->assertDontSee('Khách cũng thấy chữ này');
    }
}
