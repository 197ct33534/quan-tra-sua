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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class CartOptionsTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private const CUT_SHORT = 'Trang chưa gửi đủ lựa chọn. Bạn tải lại trang rồi chọn lại giúp quán nhé.';

    private const QUICK_ADD_CHANGED = 'Giá hoặc lựa chọn của món này vừa đổi, bạn xem lại giúp quán nhé.';

    private const CUSTOMER = ['customer_name' => 'Hà', 'phone' => '0900000002', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'];

    private Product $tea;

    private CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tea = $this->asDrink($this->product('Trà đào', 25000), ['Kem' => 5000, 'Trân châu' => 7000]);
        $this->cart = app(CartService::class);
    }

    private function product(string $name, int $price): Product
    {
        return Category::firstOrCreate(['slug' => 'mon'], ['name' => 'Món'])->products()
            ->create(['name' => $name, 'slug' => str($name)->slug(), 'price' => $price, 'is_available' => true]);
    }

    private function group(string $name): OptionGroup
    {
        return $this->tea->optionGroups()->where('name', $name)->sole();
    }

    private function option(string $label): Option
    {
        return $this->tea->optionGroups()->with('options')->get()->flatMap->options->sole(fn ($option) => $option->printLabel() === $label);
    }

    /** Trà size M có Kem và Trân châu: 25.000 + 5.000 + 5.000 + 7.000 = 42.000đ. */
    private function addTea(): void
    {
        $this->cart->add($this->tea->fresh(), 1, $this->pick($this->tea, ['Size M', 'Kem', 'Trân châu']));
    }

    public function test_same_choices_in_any_order_share_a_line_and_one_difference_splits_it(): void
    {
        $form = $this->itemForm($this->tea, ['Size M', 'Kem', 'Trân châu']);
        $topping = $this->group('Topping')->id;
        $this->post('/gio-hang/them', $form)->assertRedirect(route('cart.index'));
        $form['options'][$topping] = array_reverse($form['options'][$topping]);
        $form['options'] = array_reverse($form['options'], true);
        $this->post('/gio-hang/them', $form);

        $row = array_values($this->cart->items())[0];
        $this->assertCount(1, $this->cart->items());
        $this->assertSame([2, 25000, 17000, 42000, 84000], [$row['quantity'], $row['base_price'], $row['options_fee'], $row['unit_price'], $row['line_total']]);
        $this->assertSame(['Size', 'Đường', 'Đá', 'Topping', 'Topping'], array_column($row['options'], 'group'));

        $this->post('/gio-hang/them', $this->itemForm($this->tea, ['Size M', 'Kem']));
        $this->assertCount(2, $this->cart->items());
        $this->get('/gio-hang')->assertSeeText('Size: Vừa (M) | Đường: 100% | Đá: 100% | Topping: Kem, Trân châu');
    }

    public function test_missing_required_choice_is_refused_and_old_style_forms_never_add(): void
    {
        $form = $this->itemForm($this->tea);
        unset($form['options'][$this->group('Size')->id]);
        $this->post('/gio-hang/them', $form)->assertSessionHas('error', 'Size: bạn chưa chọn.')
            ->assertSessionHasInput('options', $form['options']);

        // Trang mở từ trước khi nâng cấp.
        $old = ['product_id' => $this->tea->id, 'quantity' => 1, 'size' => 'M', 'sugar' => 50];
        $this->post('/gio-hang/them', $old)->assertSessionHas('error', self::CUT_SHORT);
        $this->post('/gio-hang/them', $old + ['form_end' => 1])->assertSessionHas('error', 'Size: bạn chưa chọn.');
        $this->assertTrue($this->cart->isEmpty());
    }

    public function test_choice_of_another_product_or_a_repeated_one_is_refused(): void
    {
        $snack = $this->asSnack($this->product('Bánh tráng', 20000));
        $form = $this->itemForm($snack, ['Cay ít']);
        $form['options'][$this->group('Topping')->id] = [$this->option('Kem')->id];
        $this->post('/gio-hang/them', $form)->assertSessionHas('error', 'Lựa chọn của món Bánh tráng vừa thay đổi. Bạn chọn lại giúp quán nhé.');

        $kem = $this->option('Kem')->id;
        $this->post('/gio-hang/them', ['options' => [1 => [$kem, $kem]]] + $this->itemForm($this->tea))->assertSessionHasErrors('options.0');
        foreach (['x', [[['1']]], ['abc']] as $bad) {
            $this->post('/gio-hang/them', ['options' => $bad] + $this->itemForm($this->tea))->assertSessionHasErrors();
        }
        $this->assertTrue($this->cart->isEmpty());
    }

    public function test_blank_choices_are_ignored(): void
    {
        $form = $this->itemForm($this->tea);
        $form['options'][$this->group('Topping')->id] = '';
        $this->post('/gio-hang/them', $form)->assertRedirect(route('cart.index'));
        $this->assertCount(3, array_values($this->cart->items())[0]['options']);
    }

    public function test_form_without_its_last_field_is_refused_without_keeping_the_partial_input(): void
    {
        $this->addTea();
        $before = $this->cart->items();
        $form = $this->itemForm($this->tea, ['Size L', 'Kem']);
        unset($form['form_end']);

        // Số lượng nằm sau các lựa chọn nên có thể mất theo; lý do báo cho khách vẫn là form bị cắt.
        foreach ([$form, array_diff_key($form, ['quantity' => 1])] as $cut) {
            $this->from('/san-pham/tra-dao')->post('/gio-hang/them', $cut)->assertRedirect('/san-pham/tra-dao')
                ->assertSessionHas('error', self::CUT_SHORT)->assertSessionHasNoErrors()->assertSessionMissing('_old_input');
            $this->postJson('/gio-hang/them', $cut)->assertStatus(422)->assertJson(['message' => self::CUT_SHORT]);
        }
        $this->assertSame($before, $this->cart->items());
    }

    public function test_quick_add_takes_the_defaults_the_customer_saw(): void
    {
        $this->postJson('/gio-hang/them', $this->quickForm($this->tea))->assertOk()->assertJson(['count' => 1, 'subtotal' => 25000]);
        $this->assertSame('Size S | 100% Đường | 100% Đá', OrderItem::variantLine(array_values($this->cart->items())[0]));
    }

    /** @return array<string, array{callable(self): mixed}> */
    public static function quickAddChanges(): array
    {
        return [
            'đổi giá món' => [fn (self $t) => $t->tea->update(['price' => 26000])],
            'đổi phụ thu mặc định' => [fn (self $t) => $t->option('Size S')->update(['price' => 1000])],
            'đổi mặc định cùng giá' => [function (self $t) {
                $t->option('100% Đường')->update(['is_default' => false]);
                $t->option('50% Đường')->update(['is_default' => true]);
            }],
            'đổi tên mặc định' => [fn (self $t) => $t->option('100% Đá')->update(['name' => 'Đá viên'])],
            'mặc định vừa hết' => [fn (self $t) => $t->option('Size S')->update(['is_available' => false])],
        ];
    }

    #[DataProvider('quickAddChanges')]
    public function test_quick_add_is_refused_when_what_the_customer_saw_changed(callable $change): void
    {
        $form = $this->quickForm($this->tea);
        $this->addTea();
        $before = $this->cart->items();
        $change($this);

        $url = route('products.show', 'tra-dao');
        $this->postJson('/gio-hang/them', $form)->assertStatus(422)->assertExactJson(['message' => self::QUICK_ADD_CHANGED, 'url' => $url]);
        $this->post('/gio-hang/them', $form)->assertRedirect($url)->assertSessionHas('error', self::QUICK_ADD_CHANGED);
        $this->assertSame($before, $this->cart->items());
    }

    /** @return array<string, array{callable(self): mixed, string}> */
    public static function brokenRows(): array
    {
        $changed = 'Lựa chọn của món Trà đào vừa thay đổi. Bạn chọn lại giúp quán nhé.';

        return [
            'gắn thêm nhóm bắt buộc' => [fn (self $t) => $t->asSnack($t->tea), 'Món Trà đào cần chọn lại. Độ cay: bạn chưa chọn.'],
            'chọn nhiều thành chọn một' => [fn (self $t) => $t->group('Topping')->update(['is_multiple' => false]), 'Món Trà đào cần chọn lại. Topping: chỉ được chọn một.'],
            'hạ tối đa' => [fn (self $t) => $t->group('Topping')->update(['max_select' => 1]), 'Món Trà đào cần chọn lại. Topping: chọn tối đa 1.'],
            'tắt lựa chọn' => [fn (self $t) => $t->option('Kem')->update(['is_available' => false]), $changed],
            'xóa lựa chọn' => [fn (self $t) => $t->option('Kem')->delete(), $changed],
            'gỡ nhóm' => [fn (self $t) => $t->tea->optionGroups()->detach($t->group('Topping')), $changed],
        ];
    }

    #[DataProvider('brokenRows')]
    public function test_owner_changes_that_break_a_row_never_become_an_order(callable $change, string $error): void
    {
        $this->addTea();
        $seen = $this->seen();
        $before = $this->cart->items();
        $change($this);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('cart.index'))->assertSessionHas('error', $error);
        $this->get('/thanh-toan')->assertRedirect(route('cart.index'));
        $this->get('/gio-hang')->assertOk()->assertSee('Topping: Kem, Trân châu')->assertSee($error);
        $this->assertSame($before, $this->cart->items());
        $this->assertDatabaseCount('orders', 0);

        $this->get('/san-pham/tra-dao?edit='.array_key_first($before))->assertOk();
    }

    public function test_broken_row_of_a_renamed_product_is_named_as_the_cart_shows_it(): void
    {
        $this->addTea();
        $this->tea->update(['name' => 'Trà vải']);
        $this->option('Kem')->delete();

        $this->assertStringContainsString('Món Trà đào cần chọn lại.', $this->cart->refresh()['error']);
    }

    /** @return array<string, array{callable(self): mixed, string}> */
    public static function renames(): array
    {
        return [
            'tên nhóm chọn nhiều' => [fn (self $t) => $t->group('Topping')->update(['name' => 'Món thêm']), 'Topping nay là Món thêm'],
            'tên lựa chọn' => [fn (self $t) => $t->option('Kem')->update(['name' => 'Pudding']), 'Kem nay là Pudding'],
            // Báo bằng chữ khách đang đọc, không phải chữ in.
            'tên lựa chọn có chữ in riêng' => [fn (self $t) => $t->option('Size M')->update(['name' => 'Chocolate']), 'Size: Vừa (M) nay là Size: Chocolate'],
            'cả tên và chữ in' => [fn (self $t) => $t->option('Size M')->update(['name' => 'Chocolate', 'label' => 'Cốt 1']), 'Size: Vừa (M) nay là Size: Chocolate'],
        ];
    }

    #[DataProvider('renames')]
    public function test_renames_are_confirmed_before_ordering(callable $change, string $notice): void
    {
        $this->addTea();
        $seen = $this->seen();
        $change($this);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.index'))
            ->assertSessionHas('error', fn ($error) => substr_count($error, $notice) === 1 && str_contains($error, 'bấm Đặt hàng lần nữa'));
        $this->assertDatabaseCount('orders', 0);
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('checkout.success'));
        $this->assertSame(42000, Order::sole()->total);
    }

    public function test_changing_only_the_short_text_does_not_ask_again(): void
    {
        $this->addTea();
        $seen = $this->seen();
        $this->option('Kem')->update(['label' => 'Kem']);
        $this->option('Size M')->update(['label' => 'Ly vừa']);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.success'));
        $this->assertSame('Ly vừa | 100% Đường | 100% Đá | Topping Kem, Trân châu', OrderItem::variantLine(OrderItem::sole()));
    }

    /** @return array<string, array{callable(self): mixed, string}> */
    public static function groupKinds(): array
    {
        return [
            'thành chọn một' => [fn (self $t) => $t->group('Topping')->update(['is_multiple' => false]), 'Topping (chọn nhiều) nay là Topping (chọn một)'],
            'thành chọn một và đổi tên' => [fn (self $t) => $t->group('Topping')->update(['is_multiple' => false, 'name' => 'Món thêm']), 'Topping (chọn nhiều) nay là Món thêm (chọn một)'],
            'thành chọn nhiều' => [fn (self $t) => $t->group('Đá')->update(['is_multiple' => true]), 'Đá (chọn một) nay là Đá (chọn nhiều)'],
        ];
    }

    #[DataProvider('groupKinds')]
    public function test_a_group_that_changes_kind_is_named_when_the_choice_still_fits(callable $change, string $notice): void
    {
        $this->cart->add($this->tea->fresh(), 1, $this->pick($this->tea, ['Size M', 'Kem']));
        $seen = $this->seen();
        $change($this);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.index'))
            ->assertSessionHas('error', fn ($error) => str_contains($error, $notice) && ! str_contains($error, 'Giỏ hàng, mã giảm giá hoặc phí giao'));
        $this->assertDatabaseCount('orders', 0);
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('checkout.success'));
    }

    public function test_quick_add_code_sent_with_choices_is_refused(): void
    {
        $this->addTea();
        $before = $this->cart->items();
        foreach ([$this->itemForm($this->tea, ['Size L']), ['options' => []]] as $choices) {
            $this->postJson('/gio-hang/them', $this->quickForm($this->tea) + $choices)->assertStatus(422)->assertExactJson(['message' => self::CUT_SHORT]);
        }
        $this->from('/menu')->post('/gio-hang/them', $this->quickForm($this->tea) + $this->itemForm($this->tea, ['Size L']))
            ->assertRedirect('/menu')->assertSessionHas('error', self::CUT_SHORT)->assertSessionMissing('_old_input');
        $this->assertSame($before, $this->cart->items());
    }

    public function test_cart_page_marks_the_row_that_needs_attention(): void
    {
        $water = $this->product('Nước suối', 10000);
        $this->cart->add($water);
        $snack = $this->asSnack($this->product('Bánh tráng', 20000));
        $this->cart->add($snack, 1, $this->pick($snack, []));
        $this->addTea();
        $old = ['name' => 'Trà cũ'] + array_diff_key(array_values($this->cart->items())[2], ['options' => 1]);
        session(['cart' => $this->cart->items() + [md5('cu') => $old]]);
        $snack->update(['is_available' => false]);
        $this->group('Topping')->update(['max_select' => 1]);

        // Mở giỏ như bình thường, chưa bấm đặt hàng.
        $page = $this->get('/gio-hang')->assertOk()->assertSessionMissing('error');
        preg_match_all('#<li>(?:(?!</li>).)*?name="row_id"#s', $page->getContent(), $rows);
        $this->assertCount(4, $rows[0]);
        $this->assertStringNotContainsString('field-error', $rows[0][0]);
        foreach ([1 => 'Món Bánh tráng hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.', 2 => 'Món Trà đào cần chọn lại. Topping: chọn tối đa 1.',
            3 => 'Lựa chọn của món Trà cũ vừa thay đổi. Bạn chọn lại giúp quán nhé.'] as $i => $error) {
            $this->assertStringContainsString("<p class=\"field-error\">$error</p>", $rows[0][$i]);
        }
        $this->assertSame('Món Bánh tráng hiện vừa hết hàng, vui lòng xóa khỏi giỏ để tiếp tục.', $this->cart->refresh()['error']);
    }

    public function test_reordering_groups_or_choices_does_not_bother_the_customer(): void
    {
        $this->addTea();
        $seen = $this->seen();
        $this->tea->optionGroups()->updateExistingPivot($this->group('Topping')->id, ['sort_order' => 1]);
        $this->option('Kem')->update(['sort_order' => 999]);

        $this->post('/thanh-toan', self::CUSTOMER + $seen)->assertRedirect(route('checkout.success'));
        $this->assertSame('Topping Trân châu, Kem | Size M | 100% Đường | 100% Đá', OrderItem::variantLine(OrderItem::sole()));
    }

    public function test_row_from_before_the_upgrade_asks_for_that_item_again(): void
    {
        $id = md5('cu');
        $row = ['product_id' => $this->tea->id, 'name' => 'Trà đào', 'image_url' => '/x.jpg', 'size' => 'M', 'sugar' => 50, 'ice' => 0, 'spice' => null,
            'size_label' => 'Vừa (M) +5.000đ', 'toppings' => [['id' => 1, 'name' => 'Kem', 'price' => 5000]],
            'base_price' => 25000, 'options_fee' => 10000, 'unit_price' => 35000, 'quantity' => 1, 'line_total' => 35000, 'note' => null];
        $this->withSession(['cart' => [$id => $row]]);

        $this->get('/gio-hang')->assertOk()->assertSee('Trà đào')->assertSee('35.000đ');
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('cart.index'))
            ->assertSessionHas('error', 'Lựa chọn của món Trà đào vừa thay đổi. Bạn chọn lại giúp quán nhé.');
        $this->assertDatabaseCount('orders', 0);

        $this->get('/san-pham/tra-dao?edit='.$id)->assertOk();
        $this->post('/gio-hang/them', ['row_id' => $id] + $this->itemForm($this->tea, ['Size M']))->assertSessionHas('success', 'Đã sửa món trong giỏ.');
        $this->assertSame([30000], array_column($this->cart->items(), 'line_total'));
    }

    private function pastOrder(array $options, ?Product $product = null, string $name = 'Trà đào'): Order
    {
        $order = Order::firstOrCreate(['order_code' => 'CU'], ['user_id' => User::factory()->create()->id, 'status' => 'completed'] + self::CUSTOMER);
        $order->items()->create(['product_id' => ($product ?? $this->tea)->id, 'product_name' => $name, 'options' => $options, 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000]);

        return $order;
    }

    private function snapshots(string ...$labels): array
    {
        return array_map(function ($label) {
            $option = $this->option($label);

            return $option->snapshot(OptionGroup::find($option->option_group_id));
        }, $labels);
    }

    public function test_reorder_uses_ids_at_current_prices_and_skips_lost_choices(): void
    {
        $order = $this->pastOrder($this->snapshots('Size M', '50% Đường', 'Không đá', 'Kem'));
        $lost = ['id' => null, 'name' => 'Thạch'] + $this->snapshots('Kem')[0];
        $this->pastOrder([...$this->snapshots('Size M', '50% Đường', 'Không đá'), $lost], name: 'Trà đào thạch');
        $this->option('Size M')->update(['price' => 6000]);

        $this->actingAs($order->user)->post('/don-hang/CU/dat-lai')->assertRedirect(route('cart.index'))
            ->assertSessionHas('success', 'Đã thêm 1 phần theo giá hiện tại.')
            ->assertSessionHas('error', 'Không thể thêm Trà đào thạch');
        $row = array_values($this->cart->items());
        $this->assertCount(1, $row);
        $this->assertSame(36000, $row[0]['unit_price']);
        $this->assertSame('Size M | 50% Đường | Không đá | Topping Kem', OrderItem::variantLine($row[0]));
    }

    public function test_reorder_names_what_was_renamed_since_that_order(): void
    {
        $order = $this->pastOrder($this->snapshots('Size M', '50% Đường', 'Không đá', 'Kem'));
        $this->option('Kem')->update(['name' => 'Pudding']);
        $this->option('Size M')->update(['label' => 'Ly vừa']);
        $this->tea->update(['name' => 'Trà vải']);

        $this->actingAs($order->user)->post('/don-hang/CU/dat-lai')->assertSessionMissing('error')
            ->assertSessionHas('success', 'Đã thêm 1 phần theo giá hiện tại. Thực đơn vừa thay đổi. Trà đào nay là Trà vải; Kem nay là Pudding.');

        // Món không thêm được thì không báo đổi tên.
        $this->cart->clear();
        $this->option('Pudding')->update(['is_available' => false]);
        $this->post('/don-hang/CU/dat-lai')->assertSessionMissing('success')->assertSessionHas('error', fn ($error) => ! str_contains($error, 'nay là'));
    }

    public function test_reorder_of_a_first_generation_order_fills_defaults_and_says_so(): void
    {
        $order = $this->pastOrder($this->snapshots('Size L'));

        $this->actingAs($order->user)->post('/don-hang/CU/dat-lai')
            ->assertSessionHas('success', 'Đã thêm 1 phần theo giá hiện tại. Bạn xem lại Trà đào trong giỏ, quán có thêm lựa chọn mới.')
            ->assertSessionMissing('error');
        $this->assertSame('Size L | 100% Đường | 100% Đá', OrderItem::variantLine(array_values($this->cart->items())[0]));
    }

    public function test_reorder_skips_an_item_whose_required_choices_cannot_be_guessed(): void
    {
        $order = $this->pastOrder($this->snapshots('Size L'));
        $this->group('Topping')->update(['is_required' => true]);
        $url = '/don-hang/CU/dat-lai';

        $this->actingAs($order->user)->post($url)->assertSessionHas('error', 'Không thể thêm Trà đào (Topping: bạn chưa chọn.)')->assertSessionMissing('success');
        $this->group('Topping')->update(['is_required' => false]);
        $this->option('100% Đá')->update(['is_available' => false]);
        $this->post($url)->assertSessionHas('error', 'Không thể thêm Trà đào (Đá: bạn chưa chọn.)');
        $this->assertTrue($this->cart->isEmpty());
    }

    public function test_product_without_groups_sells_and_prints_without_blank_lines(): void
    {
        $water = $this->product('Nước suối', 10000);
        $this->postJson('/gio-hang/them', $this->quickForm($water))->assertOk();
        $this->post('/gio-hang/them', $this->itemForm($water))->assertRedirect(route('cart.index'));
        $this->assertCount(1, $this->cart->items());
        foreach (['/gio-hang', '/thanh-toan'] as $url) {
            $this->assertNoBlankLines($this->get($url)->assertOk()->assertSee('Nước suối')->getContent());
        }
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen());

        $item = OrderItem::sole();
        $this->assertSame(['', [], null], [OrderItem::variantLine($item), $item->billLines(), $item->firstChoice()]);
        $this->assertStringContainsString("• Nước suối x2\nTổng 20.000đ", NewOrderMessage::for($item->order, 2000));
        $this->assertNoBlankLines($this->get(route('checkout.success'))->getContent());
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        foreach (['', '?view=list', "/$item->order_id", "/$item->order_id/print", "/$item->order_id/labels"] as $path) {
            $page = $this->get('/admin/orders'.$path)->assertOk()->assertSee('Nước suối');
            $this->assertNoBlankLines($page->getContent());
        }
        $this->get('/admin/orders?view=list')->assertSee('<p>2 Nước suối</p>', false);

        $item->order->update(['user_id' => auth()->id()]);
        $this->post('/don-hang/'.$item->order->order_code.'/dat-lai')->assertSessionHas('success', 'Đã thêm 2 phần theo giá hiện tại.');
    }

    private function assertNoBlankLines(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('#<(p|div|span)(\s+(data-tem-line|data-part="options"|class="(tem-line|block text-sm|text-sm text-ink-soft)"))*>\s*</\1>#', $html);
        $this->assertStringNotContainsString(' | <', $html);
    }

    public function test_bill_prints_single_choices_on_one_line_and_each_extra_below(): void
    {
        $item = new OrderItem(['options' => $this->snapshots('Size M', '100% Đường', 'Không đá', 'Kem', 'Trân châu')]);

        $this->assertSame(['Size: Vừa (M) | Đường: 100% | Không đá', '+ Kem', '+ Trân châu'], $item->billLines());
        $this->assertSame('Size M', $item->firstChoice());
        $this->assertSame(['+ Kem'], (new OrderItem(['options' => $this->snapshots('Kem')]))->billLines());
        $this->assertNull((new OrderItem(['options' => $this->snapshots('Kem', 'Size M')]))->firstChoice());
    }

    public function test_converted_old_order_without_ids_prints_every_group_apart(): void
    {
        $old = fn (string $group, bool $multiple, string $name) => ['group_id' => null, 'group' => $group, 'multiple' => $multiple, 'id' => null, 'name' => $name, 'label' => null, 'price' => 0];
        $item = new OrderItem(['options' => [
            $old('Size', false, 'Size M'), $old('Đường', false, '50% Đường'),
            $old('Topping', true, 'Trân châu đen'), $old('Topping', true, 'Kem'), $old('Phụ kiện', true, 'Nến'),
        ]]);

        // Topping giữ thứ tự lúc bán, không xếp lại theo tên.
        $this->assertSame('Size M | 50% Đường | Topping Trân châu đen, Kem | Phụ kiện Nến', OrderItem::variantLine($item));
        $this->assertSame(['Size M | 50% Đường', '+ Trân châu đen', '+ Kem', '+ Nến'], $item->billLines());
        $this->assertSame('Size M', $item->firstChoice());

        // Id nhóm có dòng có, dòng không: vẫn là một nhóm.
        $mixed = [['group_id' => 4] + $old('Topping', true, 'Kem'), $old('Topping', true, 'Thạch')];
        $this->assertSame('Topping Kem, Thạch', OrderItem::variantLine(['options' => $mixed]));
        $this->assertNull((new OrderItem(['options' => $mixed]))->firstChoice());
    }

    public function test_nameless_old_surcharge_prints_nothing(): void
    {
        $nameless = ['group_id' => null, 'group' => 'Size', 'multiple' => false, 'id' => null, 'name' => '', 'label' => null, 'price' => 5000];
        $sugar = ['group' => 'Đường', 'name' => '50% Đường'] + $nameless;
        $kem = ['group' => 'Topping', 'multiple' => true, 'name' => 'Kem'] + $nameless;
        $item = fn (array ...$options) => new OrderItem(['options' => $options]);

        $full = $item($nameless, $sugar, $kem, ['name' => ''] + $kem, ['name' => 'Thạch'] + $kem);
        $this->assertSame('50% Đường | Topping Kem, Thạch', OrderItem::variantLine($full));
        $this->assertSame(['50% Đường', '+ Kem', '+ Thạch'], $full->billLines());
        $this->assertSame('50% Đường', $full->firstChoice());

        $only = $item($nameless);
        $this->assertSame(['', [], null], [OrderItem::variantLine($only), $only->billLines(), $only->firstChoice()]);

        // Vẫn là một lựa chọn không còn trong thực đơn, nên đặt lại thì bỏ qua.
        $order = $this->pastOrder([$nameless]);
        $this->actingAs($order->user)->post('/don-hang/CU/dat-lai')->assertSessionHas('error', 'Không thể thêm Trà đào');
    }

    public function test_order_keeps_its_own_copy_of_the_choices(): void
    {
        $this->addTea();
        $this->post('/thanh-toan', self::CUSTOMER + $this->seen())->assertRedirect(route('checkout.success'));
        $item = OrderItem::sole();
        $line = 'Size M | 100% Đường | 100% Đá | Topping Kem, Trân châu';
        $this->assertSame($line, OrderItem::variantLine($item));
        $this->assertSame([17000, 42000], [$item->options_fee, $item->line_total]);
        $this->assertSame(17000, array_sum(array_column($item->options, 'price')));
        $old = (array) DB::table('order_items')->first(['size', 'sugar', 'ice', 'spice', 'toppings']);
        $this->assertSame([null], array_values(array_unique($old)));

        $this->option('Size M')->update(['name' => 'Khác', 'label' => 'Khác', 'price' => 1]);
        $this->group('Topping')->update(['name' => 'Khác', 'is_multiple' => false]);
        $this->group('Đường')->delete();
        $this->assertSame($line, OrderItem::variantLine($item->fresh()));
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $this->get('/admin/orders')->assertSee($line);
        $this->get('/admin/orders?view=list')->assertSee('1 Trà đào Size M');
        $this->get("/admin/orders/$item->order_id/labels")->assertSee($line);
        $this->get("/admin/orders/$item->order_id/print")->assertSee('Size: Vừa (M) | Đường: 100% | Đá: 100%')->assertSee('+ Kem')->assertSee('+ Trân châu');
    }

    public function test_cart_query_count_does_not_grow_with_lines(): void
    {
        $this->addTea();
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/gio-hang')->assertOk();
            $this->get('/thanh-toan')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $one = $count();
        foreach (range(1, 9) as $i) {
            $product = $this->asDrink($this->product("Trà $i", 20000));
            $this->cart->add($product, 1, $this->pick($product, ['Size L', 'Kem']));
        }
        $this->assertCount(10, $this->cart->items());
        $this->assertSame($one, $count());
    }

    public function test_adding_an_item_reads_its_choices_in_one_query(): void
    {
        $form = $this->itemForm($this->tea, ['Size M', 'Kem']);
        DB::enableQueryLog();
        $this->postJson('/gio-hang/them', $form)->assertOk();
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($query) => preg_match('/from ["`]options["`]/', $query['query'])));
    }
}
