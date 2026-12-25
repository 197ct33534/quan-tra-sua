<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\OwnOptions;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsOptions;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

/** Bật tắt một lựa chọn riêng ở nhiều món, qua danh sách món đã xem. */
class OwnOptionTest extends TestCase
{
    use BuildsOptions, ReadsForms, RefreshDatabase;

    private const STALE = 'Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.';

    private const L = ['nhom' => 'Size', 'lua_chon' => 'Lớn (L)'];

    private function as(string $role): static
    {
        return $this->actingAs(User::factory()->create(compact('role')));
    }

    /** @param  array<string, bool>  $options  Tên => còn hay hết. */
    private function item(string $name, string $category = 'Trà sữa', array $options = ['Vừa (M)' => true, 'Lớn (L)' => true], string $group = 'Size', bool $required = true): Product
    {
        $product = Category::firstOrCreate(['slug' => md5($category)], ['name' => $category])->products()
            ->create(['name' => $name, 'slug' => uniqid(), 'price' => 30000]);
        $this->own($product, $options, $group, $required);

        return $product;
    }

    private function own(Product $product, array $options, string $group = 'Size', bool $required = true): OptionGroup
    {
        $own = OptionGroup::create(['product_id' => $product->id, 'name' => $group, 'is_required' => $required, 'sort_order' => 10]);
        foreach ($options as $name => $available) {
            $own->options()->create(['name' => $name, 'is_available' => $available, 'sort_order' => ($own->options()->count() + 1) * 10]);
        }
        $this->attachGroup($product, $own);

        return $own;
    }

    private function option(Product $product, string $name = 'Lớn (L)'): Option
    {
        return Option::where('name', $name)->whereIn('option_group_id', OptionGroup::where('product_id', $product->id)->select('id'))->sole();
    }

    private function url(array $query = self::L): string
    {
        return route('admin.own-options.show', $query);
    }

    /** Dữ liệu trình duyệt sẽ gửi khi mở trang rồi bấm ngay. */
    private function open(array $query = self::L): array
    {
        session()->forget(['_old_input', 'errors']);

        return $this->formFields($this->get($this->url($query))->assertOk()->getContent());
    }

    /** @param  list<Product>|null  $products  null là giữ các ô trang đã chọn sẵn. */
    private function press(bool $on, array $form, ?array $products = null): TestResponse
    {
        if ($products !== null) {
            $form['ids'] = array_map(fn (Product $product) => $this->option($product, $form['option'])->id, $products);
        }

        return $this->put(route('admin.own-options.update'), ['available' => $on ? '1' : '0'] + $form);
    }

    /** @return array<string, bool> Tên món => còn hay hết. */
    private function states(string $option = 'Lớn (L)'): array
    {
        return Option::join('option_groups', 'option_groups.id', 'options.option_group_id')->join('products', 'products.id', 'option_groups.product_id')
            ->where('options.name', $option)->orderBy('options.id')->pluck('options.is_available', 'products.name')->map(fn ($on) => (bool) $on)->all();
    }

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

    public function test_the_summary_groups_own_options_by_exact_names(): void
    {
        $this->item('Trà đào');
        $this->item('Trà vải', options: ['Lớn (L)' => false]);
        $this->item('Pizza bò', 'Pizza', ['Lớn (L)' => true]);
        $this->item('Cà phê sữa', 'Cà phê', ['lớn (l)' => true]);
        $this->item('Phở bò', 'Phở', ['Lớn (L)' => true], 'Cỡ');
        $shared = OptionGroup::create(['name' => 'Size', 'is_required' => true]);
        $shared->options()->createMany([['name' => 'Lớn (L)'], ['name' => 'Khổng lồ']]);

        $rows = collect(app(OwnOptions::class)->summary())->keyBy(fn (array $row) => $row['group'].' · '.$row['option'])
            ->map(fn (array $row) => $row['available'].'/'.$row['total'])->all();
        ksort($rows);
        $this->assertSame(['Cỡ · Lớn (L)' => '1/1', 'Size · Lớn (L)' => '2/3', 'Size · Vừa (M)' => '1/1', 'Size · lớn (l)' => '1/1'], $rows);

        foreach (['staff', 'admin'] as $role) {
            $this->as($role)->get(route('admin.option-groups.index'))->assertOk()
                ->assertSeeInOrder(['Lựa chọn riêng của món', 'Size · Lớn (L)', 'còn ở 2/3 món', 'Bật, tắt'])
                ->assertSee('href="'.e($this->url()).'"', false)
                ->assertDontSee('Size · Khổng lồ');
        }
    }

    public function test_the_section_is_hidden_when_no_product_has_its_own_options(): void
    {
        $this->as('admin')->get(route('admin.option-groups.index'))->assertOk()->assertDontSee('Lựa chọn riêng của món');
    }

    public function test_products_are_ticked_in_advance_only_when_they_share_one_category(): void
    {
        $peach = $this->item('Trà đào');
        $lychee = $this->item('Trà vải', options: ['Lớn (L)' => false]);
        $ids = [$this->option($peach)->id, $this->option($lychee)->id];
        $this->as('staff');
        $this->get($this->url())->assertSeeInOrder(['Trà đào', 'Đang còn', 'Trà vải', 'Đang hết'])->assertSee('Chọn cả danh mục');
        $this->assertEquals($ids, $this->open()['ids']);

        $pizza = $this->item('Pizza bò', 'Pizza', ['Lớn (L)' => true]);
        $this->get($this->url())->assertSee('Trà đào')->assertSee('Pizza bò');
        $this->assertArrayNotHasKey('ids', $this->open());

        $filtered = self::L + ['danh_muc' => $peach->category_id];
        $this->get($this->url())->assertSee('href="'.e($this->url($filtered)).'"', false);
        $this->get($this->url($filtered))->assertSee('Trà đào')->assertDontSee('Pizza bò');
        $this->assertEquals($ids, $this->open($filtered)['ids']);
        $this->assertEquals([$this->option($pizza)->id], $this->open(self::L + ['danh_muc' => $pizza->category_id])['ids']);
    }

    public function test_only_the_chosen_products_change(): void
    {
        [$peach, $lychee] = [$this->item('Trà đào'), $this->item('Trà vải')];
        $this->item('Trà chanh');
        $this->item('Pizza bò', 'Pizza');
        $this->as('staff');

        $this->press(false, $this->open(), [$peach, $lychee])->assertRedirect($this->url())
            ->assertSessionHas('success', 'Đã tắt Lớn (L) ở 2 món: Trà đào, Trà vải.')->assertSessionMissing('warning');
        $this->assertSame(['Trà đào' => false, 'Trà vải' => false, 'Trà chanh' => true, 'Pizza bò' => true], $this->states());
        $this->assertNotContains(false, $this->states('Vừa (M)'));

        $filtered = self::L + ['danh_muc' => $peach->category_id];
        $this->press(true, $this->open($filtered))->assertRedirect($this->url($filtered))
            ->assertSessionHas('success', 'Đã bật Lớn (L) ở 2 món: Trà đào, Trà vải. 1 món đang còn từ trước.');
        $this->assertNotContains(false, $this->states());
    }

    public function test_messages_separate_what_changed_from_what_was_already_so(): void
    {
        foreach (range(1, 12) as $i) {
            $this->item("Trà $i", options: ['Vừa (M)' => true, 'Lớn (L)' => $i > 1]);
        }
        $some = Product::orderBy('id')->take(4)->get()->all();
        $this->as('staff');

        $this->press(false, $this->open(), $some)->assertSessionHas('success', 'Đã tắt Lớn (L) ở 3 món: Trà 2, Trà 3, Trà 4. 1 món đã hết từ trước.');
        $this->press(false, $this->open(), $some)->assertSessionHas('success', 'Không có gì thay đổi: cả 4 món đã hết từ trước.');
        $this->press(true, $this->open())->assertSessionHas('success', 'Đã bật Lớn (L) ở 4 món: Trà 1, Trà 2, Trà 3, Trà 4. 8 món đang còn từ trước.');
        $this->press(true, $this->open(), $some)->assertSessionHas('success', 'Không có gì thay đổi: cả 4 món đang còn từ trước.');
        $this->press(false, $this->open())->assertSessionHas('success',
            'Đã tắt Lớn (L) ở 12 món: Trà 1, Trà 2, Trà 3, Trà 4, Trà 5, Trà 6, Trà 7, Trà 8 và 4 món nữa.');
    }

    public function test_products_that_can_no_longer_be_ordered_are_named(): void
    {
        $only = ['Vừa (M)' => false, 'Lớn (L)' => true];
        $this->item('Trà đào', options: $only);
        $this->item('Trà vải', options: $only);
        $this->item('Trà chanh');
        $this->item('Trà không bắt buộc', options: $only, required: false);
        // Ba món dưới đây đã không đặt được từ trước, vì lý do khác.
        $this->item('Trà hết sẵn', options: ['Vừa (M)' => false, 'Lớn (L)' => false]);
        $this->item('Trà tắt bán', options: $only)->update(['is_available' => false]);
        $this->own($this->item('Trà thiếu cốt', options: $only), ['Vani' => false], 'Cốt');
        $this->as('staff');

        $this->press(false, $this->open())
            ->assertSessionHas('success', 'Đã tắt Lớn (L) ở 6 món: Trà đào, Trà vải, Trà chanh, Trà không bắt buộc, Trà tắt bán, Trà thiếu cốt. 1 món đã hết từ trước.')
            ->assertSessionHas('warning', '2 món hiện không thể đặt vì nhóm Size đã hết mọi lựa chọn: Trà đào, Trà vải.');
        $this->get($this->url())->assertSeeInOrder(['Đã tắt Lớn (L) ở 6 món', '2 món hiện không thể đặt'])->assertSee('Trà tắt bán');

        $this->press(false, $this->open())->assertSessionMissing('warning');
        $this->press(true, $this->open())->assertSessionMissing('warning');
    }

    public function test_a_list_changed_by_someone_else_is_refused_until_it_is_opened_again(): void
    {
        [$peach, $lychee] = [$this->item('Trà đào'), $this->item('Trà vải')];
        $this->item('Trà chanh', options: ['Vừa (M)' => true, 'Lớn (L)' => false]);
        $other = Category::create(['name' => 'Khác', 'slug' => 'khac']);
        $this->as('admin');
        $off = fn () => $this->postJson(route('admin.options.availability', $this->option($peach)), ['available' => false])->assertOk();
        $changes = [
            'tắt từng món' => $off,
            'tắt hàng loạt' => fn () => $this->press(false, $this->open(), [$peach])->assertSessionHas('success'),
            'lưu form món' => function () use ($peach) {
                $form = $this->formFields($this->get(route('admin.products.edit', $peach))->getContent());
                $group = array_key_first($form['own']);
                unset($form['own'][$group]['options'][$this->option($peach)->id]['is_available']);
                $this->put(route('admin.products.update', $peach), $form)->assertSessionHas('success');
            },
            'món mới có cùng lựa chọn' => fn () => $off() && $this->item('Trà mới'),
            'món đổi tên' => fn () => $off() && $lychee->update(['name' => 'Trà vải thiều']),
            'món đổi danh mục' => fn () => $off() && $lychee->update(['category_id' => $other->id]),
        ];
        foreach ($changes as $case => $change) {
            Option::whereKey($this->option($peach)->id)->update(['is_available' => true]);
            $form = $this->open();
            $change();
            $before = $this->states();
            $this->assertFalse($before['Trà đào'], $case);

            $this->press(true, $form, Product::has('optionGroups')->get()->all())->assertRedirect($this->url())->assertSessionHas('error', self::STALE);
            $this->assertSame($before, $this->states(), $case);

            $this->press(true, $this->open(), [$peach])->assertSessionHas('success', 'Đã bật Lớn (L) ở 1 món: Trà đào.');
        }
    }

    public function test_changes_made_while_the_groups_are_being_locked_are_seen(): void
    {
        [$peach, $lychee] = [$this->item('Trà đào'), $this->item('Trà vải')];
        Option::whereKey($this->option($lychee)->id)->update(['is_available' => false]);
        $this->as('staff');

        // Người chen vào dùng chung kết nối với test nên thay đổi của họ bị hoàn tác theo; chỉ cần thấy Trà vải không bị bật.
        $form = $this->open();
        $this->interruptAt(TransactionBeginning::class, fn () => $this->option($peach)->update(['is_available' => false]));
        $this->press(true, $form)->assertSessionHas('error', self::STALE);
        $this->assertSame(['Trà đào' => true, 'Trà vải' => false], $this->states());

        // Món mới xuất hiện ngay sau câu khóa: danh sách phải được đọc sau câu đó.
        $form = $this->open();
        $this->interruptAt(QueryExecuted::class, fn () => $this->item('Trà mới', options: ['Lớn (L)' => false]),
            fn ($query) => str_starts_with($this->plain($query->sql), 'select id from option_groups where option_groups.id in'));
        $this->press(true, $form)->assertSessionHas('error', self::STALE);
        $this->assertSame(['Trà đào' => true, 'Trà vải' => false], $this->states());
    }

    public function test_ids_outside_the_reviewed_list_refuse_the_whole_request(): void
    {
        [$peach, $lychee] = [$this->item('Trà đào'), $this->item('Trà vải')];
        $pizza = $this->item('Pizza bò', 'Pizza');
        $this->item('Trà thường', options: ['lớn (l)' => true, 'Lon (L)' => true]);
        $this->own($peach, ['Lớn (L)' => true], 'Cỡ');
        $shared = OptionGroup::create(['name' => 'Size'])->options()->create(['name' => 'Lớn (L)']);
        $this->as('staff');
        $filtered = self::L + ['danh_muc' => $peach->category_id];
        $snapshot = fn () => Option::orderBy('id')->get()->toArray();
        $id = fn (string $name, string $group = 'Size') => Option::where('name', $name)
            ->whereIn('option_group_id', OptionGroup::where('name', $group)->whereNotNull('product_id')->select('id'))->value('id');

        $before = $snapshot();
        foreach ([
            'nhóm dùng chung' => $shared->id,
            'khác hoa thường' => $id('lớn (l)'),
            'khác dấu' => $id('Lon (L)'),
            'lựa chọn khác' => $id('Vừa (M)'),
            'nhóm khác tên' => $id('Lớn (L)', 'Cỡ'),
            'ngoài danh mục đang lọc' => $this->option($pizza)->id,
            'không tồn tại' => 999999,
        ] as $case => $foreign) {
            $form = $this->open($filtered);
            $form['ids'][] = $foreign;
            $this->press(false, $form)->assertRedirect($this->url($filtered))->assertSessionHas('error', self::STALE);
            $this->assertSame($before, $snapshot(), $case);
        }

        $form = $this->open($filtered);
        unset($form['version']);
        $this->press(false, $form)->assertSessionHas('error', self::STALE);
        $this->assertSame($before, $snapshot(), 'thiếu version');

        foreach ([fn () => $this->option($lychee)->delete(), fn () => Option::whereKey($id('Lớn (L)'))->update(['name' => 'Lớn'])] as $change) {
            $form = $this->open($filtered);
            $change();
            $before = $snapshot();
            $this->press(false, $form)->assertSessionHas('error', self::STALE);
            $this->assertSame($before, $snapshot());
        }
    }

    public function test_when_the_option_is_gone_the_overview_opens_instead_of_a_missing_page(): void
    {
        $product = $this->item('Trà đào');
        $pizza = $this->item('Pizza bò', 'Pizza');
        $this->as('staff');

        // Danh mục đang lọc hết món, nhưng danh mục khác vẫn còn.
        $filtered = self::L + ['danh_muc' => $product->category_id];
        $form = $this->open($filtered);
        $all = $this->open();
        $this->option($product)->delete();
        $this->press(false, $form)->assertRedirect($this->url($filtered))->assertSessionHas('error', self::STALE);
        $this->get($this->url($filtered))->assertOk()->assertSee(self::STALE)->assertDontSee('Pizza bò')->assertDontSee('name="available"', false);

        $this->option($pizza)->update(['name' => 'Lớn']);
        $this->press(false, $all + ['ids' => [1]])->assertRedirect(route('admin.option-groups.index'))->assertSessionHas('error', self::STALE);
        $this->press(false, $all)->assertRedirect(route('admin.option-groups.index'))->assertSessionHasErrors(['ids' => 'Bạn chưa chọn món nào.']);
        $this->get($this->url())->assertNotFound();
    }

    public function test_nothing_chosen_and_truncated_forms_are_explained(): void
    {
        $this->item('Trà đào');
        $this->as('staff');
        $form = $this->open();

        $this->press(false, ['ids' => []] + $form)->assertRedirect($this->url())->assertSessionHasErrors(['ids' => 'Bạn chưa chọn món nào.']);
        $this->get($this->url())->assertSee('Bạn chưa chọn món nào.');
        unset($form['form_end']);
        $this->press(false, $form)->assertRedirect($this->url())
            ->assertSessionHas('error', 'Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.');
        $this->put(route('admin.own-options.update'), ['form_end' => 1, 'group' => ['x'], 'option' => 'Lớn (L)', 'available' => 'có', 'ids' => 'x'])
            ->assertRedirect(route('admin.option-groups.index'))->assertSessionHasErrors(['group', 'available', 'ids']);
        $this->assertSame(['Trà đào' => true], $this->states());
    }

    public function test_pages_opened_before_the_switch_notice_it(): void
    {
        $product = $this->item('Trà đào');
        $this->option($product)->update(['is_default' => true]);
        $this->as('admin');
        $form = $this->formFields($this->get(route('admin.products.edit', $product))->getContent());
        [$page, $quick] = [$product->fresh()->pageDigest(), $product->fresh()->quickAddDigest()];
        $this->assertNotNull($quick);

        $this->press(false, $this->open())->assertSessionHas('success');
        $this->put(route('admin.products.update', $product), ['price' => '1'] + $form)
            ->assertSessionHas('error', 'Món này vừa được người khác cập nhật. Bạn tải lại để tránh ghi đè thay đổi nhé.');
        $this->assertSame(['Trà đào' => false], $this->states());
        $this->assertNotSame($page, $product->fresh()->pageDigest());
        $this->assertNotSame($quick, $product->fresh()->quickAddDigest());
    }

    public function test_only_people_running_the_shop_get_in(): void
    {
        $this->item('Trà đào');
        $this->get($this->url())->assertRedirect(route('login'));
        $this->put(route('admin.own-options.update'), [])->assertRedirect(route('login'));
        $this->as('customer');
        $this->get($this->url())->assertForbidden();
        $this->put(route('admin.own-options.update'), [])->assertForbidden();
        foreach (['staff', 'admin'] as $role) {
            $this->as($role)->press($role === 'admin', $this->open())->assertSessionHas('success');
        }
    }

    public function test_unknown_names_are_not_found(): void
    {
        $this->item('Trà đào');
        $this->as('staff');
        foreach ([[], ['nhom' => 'Size'], ['nhom' => 'Size', 'lua_chon' => 'Lon (L)'], ['nhom' => 'size', 'lua_chon' => 'Lớn (L)'], ['nhom' => ['Size'], 'lua_chon' => 'Lớn (L)']] as $query) {
            $this->get(route('admin.own-options.show', $query))->assertNotFound();
        }
    }

    public function test_names_with_special_characters_survive_links_and_messages(): void
    {
        [$group, $option] = ['Cỡ & kiểu <b>', 'A&B #1 +50% <i>'];
        $this->item('Bánh <u>dâu</u>', options: [$option => true], group: $group);
        $this->as('staff');

        $html = $this->get(route('admin.option-groups.index'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/href="([^"]+own-options[^"]+)"/', $html, $match));
        $page = $this->get(html_entity_decode($match[1]))->assertOk()->assertSee($group)->assertSee($option)->assertSee('Bánh <u>dâu</u>');
        foreach (['<b>', '<i>', '<u>'] as $tag) {
            $page->assertDontSee($tag, false);
        }
        $this->press(false, $this->formFields($page->getContent()))->assertSessionHas('success', "Đã tắt $option ở 1 món: Bánh <u>dâu</u>.");
        $this->get($this->url(['nhom' => $group, 'lua_chon' => $option]))->assertSee('Bánh <u>dâu</u>')->assertDontSee('<u>', false);
    }

    /** MySQL coi `Đá`, `Da`, `đá` là một. SQLite bỏ qua được hoa thường thì đủ để thấy PHP có so lại hay không. */
    public function test_names_are_compared_exactly_even_when_the_database_is_not_strict(): void
    {
        Schema::table('options', fn (Blueprint $table) => $table->string('name')->collation('nocase')->change());
        $upper = $this->item('Trà đào', options: ['Size L' => true]);
        $lower = $this->item('Trà vải', options: ['size l' => true]);
        $this->assertSame(2, Option::where('name', 'Size L')->count());
        $this->as('staff');

        $form = $this->open($query = ['nhom' => 'Size', 'lua_chon' => 'Size L']);
        $this->assertCount(1, $form['ids']);
        $form['ids'][] = $lower->optionGroups()->first()->options()->value('id');
        $this->press(false, $form)->assertRedirect($this->url($query))->assertSessionHas('error', self::STALE);
        $this->press(false, $this->open($query))->assertSessionHas('success', 'Đã tắt Size L ở 1 món: Trà đào.');
        $this->assertFalse($upper->optionGroups()->first()->options()->first()->is_available);
        $this->assertTrue($lower->optionGroups()->first()->options()->first()->is_available);
        $this->assertCount(2, app(OwnOptions::class)->summary());
    }

    /** Không có quy tắc nào cấm một món có hai nhóm riêng trùng tên. */
    public function test_a_product_with_two_groups_of_the_same_name_counts_once(): void
    {
        $product = $this->item('Trà đào');
        $this->own($product, ['Lớn (L)' => false]);
        $this->item('Trà vải');
        $this->as('staff');

        $row = collect(app(OwnOptions::class)->summary())->firstWhere('option', 'Lớn (L)');
        $this->assertSame([2, 2], [$row['available'], $row['total']]);
        $form = $this->open();
        $this->assertCount(3, $form['ids']);
        $this->press(false, $form)->assertSessionHas('success', 'Đã tắt Lớn (L) ở 2 món: Trà đào, Trà vải.');
        $this->press(false, $this->open())->assertSessionHas('success', 'Không có gì thay đổi: cả 2 món đã hết từ trước.');
    }

    public function test_query_counts_do_not_grow_with_the_menu(): void
    {
        $add = function (int $from, int $to) {
            foreach (range($from, $to) as $i) {
                $this->item("Trà $i", "Danh mục $i", ['Lớn (L)' => true]);
            }
        };
        $this->as('staff');
        $queries = function (\Closure $request): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $request();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $count = function () use ($queries) {
            $form = $this->open() + ['ids' => Option::pluck('id')->all()];
            $result = [
                $queries(fn () => $this->get(route('admin.option-groups.index'))->assertOk()),
                $queries(fn () => $this->get($this->url())->assertOk()),
                $queries(fn () => $this->press(false, $form)->assertSessionHas('warning')),
            ];
            Option::query()->update(['is_available' => true]);

            return $result;
        };
        $add(1, 3);
        $count(); // lần đầu có thêm truy vấn nạp cài đặt quán
        $three = $count();
        $add(4, 40);
        $this->assertSame($three, $count());
    }
}
