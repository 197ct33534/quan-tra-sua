<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Services\PendingProducts;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\PostsTemplateForms;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

/** Khung "Bật bán N món" ở trang Món: chỉ món vừa tạo từ mẫu và chưa ai từng bật. */
class PendingProductsTest extends TestCase
{
    use PostsTemplateForms, ReadsForms, RefreshDatabase;

    private const PANEL = 'đang tắt bán:';

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSmallTemplates();
    }

    private function product(string $name): Product
    {
        return Product::where('name', $name)->sole();
    }

    /** @return array<string, bool> */
    private function states(): array
    {
        return Product::orderBy('id')->pluck('is_available', 'name')->all();
    }

    /** Mã phiên bản nằm trong khung của trang Món đang mở. */
    private function version(): string
    {
        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="version" value="([0-9a-f]{64})"/', $html, $match), 'Trang Món không có khung.');

        return $match[1];
    }

    private function open(string $version): TestResponse
    {
        return $this->post(route('admin.menu-templates.open'), compact('version'));
    }

    private function toggle(string $name, bool $on): void
    {
        $this->postJson(route('admin.products.availability', $this->product($name)), ['available' => $on])->assertOk()->assertExactJson(['is_available' => $on]);
    }

    /** Mở form món rồi lưu, chỉ sửa những ô nêu trong `$change`. */
    private function saveForm(string $name, array $change): void
    {
        $product = $this->product($name);
        $form = $this->formFields($this->get(route('admin.products.edit', $product))->getContent());
        $this->put(route('admin.products.update', $product), $change + $form)->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_new_products_are_offered_with_prices_until_they_are_all_on_sale(): void
    {
        Category::create(['name' => 'Khác', 'slug' => 'khac'])->products()->create(['name' => 'Món cũ', 'slug' => 'x', 'price' => 1, 'is_available' => false]);
        $this->as('admin')->apply();

        $page = $this->get(route('admin.products.index'))->assertOk()
            ->assertSeeText('3 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở bò 50.000đ, Phở gà 45.000đ, Bún riêu 40.000đ.')
            ->assertSeeText('Bạn xem lại giá và ảnh trước nhé.')->assertSeeText('Bật bán 3 món')->assertSeeText('Để sau');
        // Script của form nhóm nhận form của nó bằng ô này.
        $this->assertStringNotContainsString('form_end', $page->getContent());

        $this->toggle('Phở gà', true);
        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở bò 50.000đ, Bún riêu 40.000đ.')->assertSeeText('Bật bán 2 món');
        $this->product('Phở bò')->delete();
        $this->get(route('admin.products.index'))->assertSeeText('1 món vừa tạo từ mẫu Phở, bún đang tắt bán: Bún riêu 40.000đ.');

        DB::table('products')->update(['updated_at' => '2026-01-01 00:00:00']);
        $this->open($this->version())->assertRedirect(route('admin.products.index'))->assertSessionHas('success', 'Đã bật bán 1 món: Bún riêu.');
        $this->assertSame(['Món cũ' => false, 'Phở gà' => true, 'Bún riêu' => true], $this->states());
        $this->assertSame(['Bún riêu'], Product::where('updated_at', '!=', '2026-01-01 00:00:00')->pluck('name')->all());
        $this->get(route('admin.products.index'))->assertDontSeeText(self::PANEL);
    }

    public function test_products_put_on_sale_at_once_are_never_offered(): void
    {
        Category::create(['name' => 'Bún', 'slug' => 'x', 'is_active' => false]);
        $this->as('admin')->apply(['open' => '1'] + $this->templateForm());

        $this->get(route('admin.products.index'))->assertSeeText('1 món vừa tạo từ mẫu Phở, bún đang tắt bán: Bún riêu 40.000đ.');
        $this->toggle('Phở bò', false);
        $this->get(route('admin.products.index'))->assertSeeText('1 món vừa tạo từ mẫu Phở, bún đang tắt bán: Bún riêu 40.000đ.');
    }

    public function test_blocked_products_stay_off_and_are_counted_again_once_fixed(): void
    {
        $this->as('admin')->apply();
        $category = Category::firstWhere('name', 'Bún');
        $category->update(['is_active' => false]);
        $group = OptionGroup::firstWhere('name', 'Độ cay');
        $group->options()->update(['is_available' => false]);

        $this->get(route('admin.products.index'))->assertSeeText('3 món vừa tạo')->assertSeeText('Bật bán 1 món')
            ->assertSeeText('Phở bò chưa bán được: nhóm Độ cay đã hết mọi lựa chọn.')->assertSeeText('Bún riêu chưa bán được: danh mục Bún đang ẩn.');
        $this->open($this->version())->assertSessionHas('success', 'Đã bật bán 1 món: Phở gà.');
        $this->assertSame(['Phở bò' => false, 'Phở gà' => true, 'Bún riêu' => false], $this->states());

        // Không còn món nào bật được thì không có nút, và gửi thẳng cũng không bật gì.
        $this->as('admin');
        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo')->assertDontSeeText('Bật bán')->assertSeeText('Để sau');
        $this->open($this->version())->assertSessionHas('error', self::STALE);
        $this->assertSame(['Phở bò' => false, 'Phở gà' => true, 'Bún riêu' => false], $this->states());

        $category->update(['is_active' => true]);
        $group->options()->where('is_default', false)->update(['is_available' => true]); // khách phải tự chọn, vẫn bán được
        $this->get(route('admin.products.index'))->assertSeeText('Bật bán 2 món')->assertDontSeeText('chưa bán được');
        $this->open($this->version())->assertSessionHas('success', 'Đã bật bán 2 món: Phở bò, Bún riêu.');
        $this->assertNotContains(false, $this->states());
    }

    public function test_later_hides_the_offer_and_products_can_still_be_switched_on_one_by_one(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $this->post(route('admin.menu-templates.open'), ['dismiss' => '1', 'version' => $version])->assertRedirect(route('admin.products.index'))->assertSessionMissing('error');

        $this->assertNotContains(true, $this->states());
        $this->get(route('admin.products.index'))->assertDontSeeText(self::PANEL);
        $this->open($version)->assertSessionHas('error', self::STALE);
        $this->toggle('Phở bò', true);
        $this->assertSame(['Phở bò' => true, 'Phở gà' => false, 'Bún riêu' => false], $this->states());
    }

    /** Khung mở từ trước không có món của mẫu vừa áp dụng, nên bỏ cả danh sách là bỏ thứ chưa ai thấy. */
    public function test_later_from_an_old_page_does_not_drop_products_nobody_saw(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $this->apply(key: 'banh-mi');

        $later = fn (array $data) => $this->post(route('admin.menu-templates.open'), ['dismiss' => '1'] + $data);
        $later(['version' => $version])->assertSessionHas('error', self::STALE);
        $later([])->assertSessionHas('error', self::STALE);
        $this->get(route('admin.products.index'))->assertSeeText('5 món vừa tạo từ mẫu Phở, bún và Bánh mì');

        $version = $this->version();
        $later(['version' => $version])->assertSessionMissing('error');
        $later(['version' => $version])->assertSessionMissing('error'); // bấm hai lần
        $this->get(route('admin.products.index'))->assertDontSeeText(self::PANEL);
    }

    public function test_a_second_template_joins_the_offer_and_names_of_finished_ones_leave(): void
    {
        $this->as('admin')->apply();
        $this->apply(key: 'banh-mi');
        $this->get(route('admin.products.index'))
            ->assertSeeText('5 món vừa tạo từ mẫu Phở, bún và Bánh mì đang tắt bán: Phở bò 50.000đ, Phở gà 45.000đ, Bún riêu 40.000đ, Bánh mì thịt 20.000đ, Bánh mì trứng 15.000đ.');

        // Bật hết món của mẫu đầu thì tên mẫu đó rời khung.
        array_map(fn (string $name) => $this->toggle($name, true), ['Phở bò', 'Phở gà', 'Bún riêu']);
        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Bánh mì đang tắt bán:');

        // Cả lượt trước đã bị xóa hết chứ không được bật, nên danh sách vẫn còn id cũ.
        Product::query()->delete();
        $this->get(route('admin.products.index'))->assertDontSeeText(self::PANEL);
        $this->apply(key: 'banh-mi');
        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Bánh mì đang tắt bán:');
    }

    public function test_long_lists_are_shortened(): void
    {
        $products = [];
        foreach (range(1, 10) as $i) {
            $products["mon-$i"] = ['name' => "Món $i", 'price' => 1000 * $i, 'groups' => []];
        }
        config()->set('menu_templates.pho.categories', ['pho' => ['products' => $products] + config('menu_templates.pho.categories.pho')]);
        $this->as('admin')->apply();

        $this->get(route('admin.products.index'))->assertSeeText('Món 7 7.000đ, Món 8 8.000đ và 2 món nữa.');
        $this->open($this->version())->assertSessionHas('success', 'Đã bật bán 10 món: Món 1, Món 2, Món 3, Món 4, Món 5, Món 6, Món 7, Món 8 và 2 món nữa.');
    }

    public function test_names_are_escaped(): void
    {
        config()->set('menu_templates.pho.name', 'Phở <b>&</b>');
        config()->set('menu_templates.pho.categories.pho.products.pho-bo.name', 'Phở <i>bò</i>');
        $this->as('admin')->apply();

        $this->get(route('admin.products.index'))->assertSee('từ mẫu Phở &lt;b&gt;&amp;&lt;/b&gt;', false)->assertDontSee('<i>bò', false);
    }

    /** Cách một món được bật rồi tắt, trong lúc chủ quán đang mở trang có khung. */
    public static function switchedOnThenOff(): array
    {
        return [
            'chủ quán bật thử, nhân viên tắt' => [function (self $test) {
                $test->toggle('Phở bò', true);
                $test->as('staff')->toggle('Phở bò', false);
            }],
            'bật bằng form món, nhân viên tắt bằng công tắc' => [function (self $test) {
                $test->saveForm('Phở bò', ['is_available' => '1']);
                $test->as('staff')->toggle('Phở bò', false);
            }],
            'nhân viên bật rồi tắt' => [function (self $test) {
                $test->as('staff')->toggle('Phở bò', true);
                $test->toggle('Phở bò', false);
            }],
            // Bấm tắt được là trang của họ từng thấy món đang bán.
            'nhân viên bấm tắt khi món đã tắt' => [fn (self $test) => $test->as('staff')->toggle('Phở bò', false)],
            'bật thẳng trong cơ sở dữ liệu, nhân viên tắt' => [function (self $test) {
                $test->product('Phở bò')->update(['is_available' => true]);
                $test->as('staff')->toggle('Phở bò', false);
            }],
            'bật thẳng trong cơ sở dữ liệu, chủ quán tắt bằng form món' => [function (self $test) {
                $test->product('Phở bò')->update(['is_available' => true]);
                $test->saveForm('Phở bò', ['is_available' => '0']);
            }],
        ];
    }

    #[DataProvider('switchedOnThenOff')]
    public function test_a_product_someone_switched_off_is_never_switched_on_again(Closure $change): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $change($this);
        $off = ['Phở bò' => false, 'Phở gà' => false, 'Bún riêu' => false];
        $this->assertSame($off, $this->states());

        $this->as('admin')->open($version)->assertRedirect(route('admin.products.index'))->assertSessionHas('error', self::STALE);
        $this->assertSame($off, $this->states());

        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở gà 45.000đ, Bún riêu 40.000đ.');
        $this->open($this->version())->assertSessionHas('success', 'Đã bật bán 2 món: Phở gà, Bún riêu.');
        $this->assertSame(['Phở bò' => false, 'Phở gà' => true, 'Bún riêu' => true], $this->states());
    }

    /** Bật thẳng trong cơ sở dữ liệu thì món còn trong danh sách cho tới khi có người tắt nó. */
    public function test_products_already_on_sale_are_not_counted(): void
    {
        $this->as('admin')->apply();
        $this->product('Phở bò')->update(['is_available' => true]);

        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở gà 45.000đ, Bún riêu 40.000đ.');
        $this->open($this->version())->assertSessionHas('success', 'Đã bật bán 2 món: Phở gà, Bún riêu.');
    }

    public function test_editing_a_product_without_switching_it_on_keeps_it_in_the_offer(): void
    {
        $this->as('admin')->apply();
        $this->saveForm('Phở bò', ['price' => '52000']);

        $this->get(route('admin.products.index'))->assertSeeText('3 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở bò 52.000đ');
        $this->open($this->version())->assertSessionHas('success');
        $this->assertNotContains(false, $this->states());
    }

    /** Mỗi trường hợp chỉ có đúng một thay đổi. */
    public static function changesToTheOffer(): array
    {
        return [
            'tên' => [fn (Product $beef) => $beef->update(['name' => 'Phở bò tái'])],
            'giá' => [fn (Product $beef) => $beef->update(['price' => 1])],
            'phụ thu của lựa chọn chọn sẵn' => [fn () => Option::where('name', 'Không cay')->update(['price' => 1000])],
            'danh mục' => [fn (Product $beef) => $beef->update(['category_id' => Category::firstWhere('name', 'Bún')->id])],
            'chuyển sang phải tự chọn' => [fn () => Option::where('name', 'Không cay')->update(['is_available' => false])],
            'danh mục bị ẩn' => [fn () => Category::where('name', 'Bún')->update(['is_active' => false])],
            'món bị xóa' => [fn (Product $beef) => $beef->delete()],
        ];
    }

    #[DataProvider('changesToTheOffer')]
    public function test_an_offer_that_changed_since_the_page_was_opened_is_refused(Closure $change): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $change($this->product('Phở bò'));

        $this->open($version)->assertRedirect(route('admin.products.index'))->assertSessionHas('error', self::STALE);
        $this->assertNotContains(true, $this->states());
        $this->open($this->version())->assertSessionHas('success');
        $this->assertContains(true, $this->states());
    }

    public function test_another_template_applied_since_the_page_was_opened_is_refused(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $this->apply(key: 'banh-mi');

        $this->open($version)->assertSessionHas('error', self::STALE);
        $this->assertNotContains(true, $this->states());
    }

    public function test_the_browser_cannot_choose_which_products_to_switch_on(): void
    {
        $other = Category::create(['name' => 'Khác', 'slug' => 'khac'])->products()->create(['name' => 'Món cũ', 'slug' => 'x', 'price' => 1, 'is_available' => false]);
        $this->as('admin')->apply();
        foreach ([[], ['version' => ''], ['version' => ['x']]] as $form) {
            $this->post(route('admin.menu-templates.open'), $form)->assertSessionHas('error', self::STALE);
        }
        $this->assertNotContains(true, $this->states());

        $this->post(route('admin.menu-templates.open'), ['version' => $this->version(), 'ids' => [$other->id], 'products' => [$other->id]])->assertSessionHas('success');
        $this->assertFalse($other->fresh()->is_available);
    }

    public function test_only_the_owner_sees_and_uses_the_offer(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        foreach (['staff', 'customer'] as $role) {
            $this->as($role)->open($version)->assertForbidden();
            $this->post(route('admin.menu-templates.open'), ['dismiss' => '1'])->assertForbidden();
        }
        $this->as('staff')->get(route('admin.products.index'))->assertOk()->assertDontSeeText(self::PANEL);
        $this->as('admin')->open($version)->assertSessionHas('success');
    }

    public function test_the_shop_settings_page_is_not_affected(): void
    {
        $this->as('admin')->apply();
        $pending = fn () => DB::table('settings')->where('key', 'menu_template_pending')->value('value');
        $before = $pending();
        $this->assertNotNull($before);

        $this->get(route('admin.settings.edit'))->assertOk()->assertDontSee('menu_template_pending');
        $this->put(route('admin.settings.theme'), ['theme' => 'tem', 'menu_template_pending' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame($before, $pending());
    }

    #[TestWith(['5'])]
    #[TestWith(['"x"'])]
    #[TestWith(['true'])]
    #[TestWith(['[["a"]]'])]
    #[TestWith(['{"names":["a"],"ids":[1]}'])]
    #[TestWith(['{"1":'])]
    public function test_a_damaged_list_only_loses_the_offer(string $value): void
    {
        $this->as('admin')->apply();
        DB::table('settings')->where('key', 'menu_template_pending')->update(['value' => $value]);

        $this->get(route('admin.products.index'))->assertOk()->assertDontSeeText(self::PANEL);
        $this->toggle('Phở bò', true);
        $this->apply(key: 'banh-mi')->assertSessionHas('success');
        $this->get(route('admin.products.index'))->assertSeeText('2 món vừa tạo từ mẫu Bánh mì đang tắt bán:');
    }

    /** Món đã bật mà danh sách chưa kịp gỡ thì lần bật cùng lúc sau có thể bật lại món nhân viên đã tắt. */
    public function test_a_product_is_not_switched_when_the_list_cannot_be_updated(): void
    {
        $this->as('admin')->apply();
        $this->partialMock(PendingProducts::class, fn ($mock) => $mock->shouldReceive('forget')->andThrow(new RuntimeException('hỏng')));

        $this->postJson(route('admin.products.availability', $this->product('Phở bò')), ['available' => true])->assertStatus(500);
        $this->assertFalse($this->product('Phở bò')->is_available);
    }

    /**
     * Mọi nơi bật món đều khóa dòng món rồi mới tới danh sách chờ, nên không khóa chéo nhau. Câu đọc thường đầu tiên trong
     * giao dịch chốt ảnh chụp dữ liệu của MySQL, nên hai câu khóa phải đứng trước.
     */
    public function test_products_are_locked_before_the_list_and_before_anything_is_read(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $queries = null;
        Event::listen(TransactionBeginning::class, function () use (&$queries) {
            $queries ??= [];
        });
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if ($queries !== null) {
                $queries[] = $this->plain($query->sql);
            }
        });
        $this->open($version)->assertSessionHas('success');

        $lock = DB::getDriverName() === 'mysql' ? ' for update' : ''; // SQLite không có khóa dòng
        $ids = Product::orderBy('id')->pluck('id')->join(', ');
        $this->assertSame([
            "select id from products where products.id in ($ids) order by id asc$lock",
            "select value from settings where key = ? limit 1$lock",
        ], array_slice($queries, 0, 2));
    }

    /** Bấm tắt đúng lúc chủ quán bật cùng lúc: món phải tắt thật, không chỉ trả lời là đã tắt. */
    public function test_switching_off_wins_over_a_turn_on_that_slipped_in(): void
    {
        $this->as('admin')->apply();
        $this->interruptAt(TransactionBeginning::class, fn () => Product::where('name', 'Phở bò')->update(['is_available' => true]));
        $this->as('staff')->toggle('Phở bò', false);
        $this->assertFalse($this->product('Phở bò')->is_available);
    }

    public function test_changes_made_while_the_offer_is_being_locked_are_seen(): void
    {
        $this->as('admin')->apply();
        $version = $this->version();
        $id = $this->product('Phở bò')->id;

        // Nhân viên bật rồi tắt Phở bò ngay sau khi danh sách được đọc: mọi thứ trong khung vẫn như cũ, trừ danh sách chờ.
        $this->interruptAt(TransactionBeginning::class, fn () => app(PendingProducts::class)->forget($id));
        $this->open($version)->assertSessionHas('error', self::STALE);
        $this->assertNotContains(true, $this->states());

        $this->interruptAt(QueryExecuted::class, fn () => Product::where('name', 'Phở gà')->update(['price' => 1]),
            fn (QueryExecuted $query) => str_starts_with($this->plain($query->sql), 'select id from products where products.id in'));
        $this->open($this->version())->assertSessionHas('error', self::STALE);
        $this->assertNotContains(true, $this->states());
    }

    /** @return list<string> */
    private function queries(Closure $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return array_map($this->plain(...), array_column(DB::getQueryLog(), 'query'));
    }

    public function test_switching_a_product_costs_one_read_when_nothing_is_waiting(): void
    {
        $product = Category::create(['name' => 'Khác', 'slug' => 'khac'])->products()->create(['name' => 'Món cũ', 'slug' => 'x', 'price' => 1, 'is_available' => false]);
        $this->as('staff');
        $switch = fn (bool $on) => $this->queries(fn () => $this->postJson(route('admin.products.availability', $product), ['available' => $on])->assertOk());

        $on = $switch(true);
        $this->assertCount(4, $on, implode("\n", $on));
        $this->assertStringStartsWith('update products set is_available', $on[2]);
        $this->assertSame('select value from settings where key = ? limit 1', $on[3]);
        $this->assertCount(4, $switch(false));
    }

    public function test_the_products_page_costs_the_same_however_many_products_are_waiting(): void
    {
        $count = fn () => count($this->queries(fn () => $this->get(route('admin.products.index'))->assertOk()));
        $this->as('admin')->apply(['products' => ['pho-bo' => ['on' => '1', 'price' => '1'], 'pho-ga' => ['on' => '0'], 'bun-rieu' => ['on' => '0']]] + $this->templateForm());
        $one = $count();
        $this->apply();
        $this->apply(key: 'banh-mi');
        $this->assertSame(5, Product::count());
        $this->assertSame($one, $count());

        $this->as('staff');
        $staff = $count();
        $this->as('admin')->post(route('admin.menu-templates.open'), ['dismiss' => '1', 'version' => $this->version()]);
        $this->assertSame($one - 4, $count()); // món, danh mục, nhóm, lựa chọn
        $this->as('staff');
        $this->assertSame($staff, $count());
    }
}
