<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * Dữ liệu cũ được nạp thẳng vào bảng và chữ mong đợi viết sẵn, không qua model hay service, vì code cũ sẽ bị xóa.
 * Không dùng RefreshDatabase: trên MySQL, lệnh tạo bảng tự kết thúc transaction bọc ngoài.
 */
class ConvertOptionsTest extends TestCase
{
    private const FILE = '2026_12_26_000002_convert_options';

    private const OLD_TIME = '2026-11-01 08:00:00';

    private const MARK = 'options_converted_after_order';

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyShop();
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    public function test_every_old_row_prints_the_same_label(): void
    {
        $this->oldShop();
        $this->convert();

        $this->assertSame([
            'day-du' => 'Size M | 50% Đường | Không đá | Topping Trân châu đen, Pudding trứng',
            'khong-duong' => 'Size 700 | Không đường | 70% Đá',
            'doi-dau' => 'Size M',
            'doi-dau-topping' => 'Size L | Topping Trân châu đen',
            'mon-an' => 'Cay nhiều',
            'mon-an-doi-dau' => '',
            'mon-an-khong-cay' => 'Không cay',
            'topping-da-xoa' => 'Size S | 100% Đường | 100% Đá | Topping Thạch dừa, Trân châu đen',
            'size-da-xoa' => 'Size XL | 30% Đường | 50% Đá',
            'mon-da-xoa' => 'Size M | 70% Đường | 100% Đá | Topping Kem cheese',
        ], $this->lines()->map(fn (array $options) => $this->label($options))->all());
    }

    public function test_groups_match_the_old_menu(): void
    {
        $shop = $this->oldShop();
        $this->convert();

        $sugar = ['Đường', false, true, null, null, 20, [
            ['100%', '100% Đường', 0, true, true], ['70%', '70% Đường', 0, true, false], ['50%', '50% Đường', 0, true, false],
            ['30%', '30% Đường', 0, true, false], ['Không đường', null, 0, true, false],
        ]];
        $ice = ['Đá', false, true, null, null, 30, [
            ['100%', '100% Đá', 0, true, true], ['70%', '70% Đá', 0, true, false],
            ['50%', '50% Đá', 0, true, false], ['Không đá', null, 0, true, false],
        ]];
        $toppings = ['Topping', true, false, null, null, 40, [
            ['Kem cheese', null, 10000, true, false], ['Pudding trứng', null, 7000, false, false], ['Trân châu đen', null, 5000, true, false],
        ]];
        $spice = ['Độ cay', false, true, null, null, 10, [
            ['Không cay', null, 0, true, true], ['Cay ít', null, 0, true, false],
            ['Cay vừa', null, 0, true, false], ['Cay nhiều', null, 0, true, false],
        ]];
        $size = fn (int $product, array $options) => ['Size', false, true, null, $product, 10, $options];

        $this->assertSame([$size($shop['tra-dao'], [
            ['Ly nhỏ', 'Size NHO', 2000, true, true], ['Ly 700ml', 'Size 700', 8000, true, false],
        ]), $sugar, $ice, $toppings], $this->menu($shop['tra-dao']));
        $this->assertSame([$size($shop['tra-sua'], [
            ['Nhỏ (S)', 'Size S', 0, true, true], ['Vừa (M)', 'Size M', 6000, true, false], ['Lớn (L)', 'Size L', 10000, true, false],
        ]), $sugar, $ice, $toppings], $this->menu($shop['tra-sua']));
        $this->assertSame([$size($shop['chua-co-size'], []), $sugar, $ice, $toppings], $this->menu($shop['chua-co-size']));
        $this->assertSame([$spice], $this->menu($shop['banh-trang']));
        $this->assertSame(7, DB::table('option_groups')->count()); // 3 nhóm Size riêng và 4 nhóm dùng chung
    }

    public function test_groups_are_only_created_for_what_the_shop_sells(): void
    {
        $this->product('Bánh mì', 20000, drink: false);
        $this->topping('Trân châu đen', 5000);
        $this->convert();
        $this->assertSame(['Topping', 'Độ cay'], DB::table('option_groups')->orderBy('name')->pluck('name')->sort()->values()->all());
        $this->assertSame(0, DB::table('option_group_product')->where('option_group_id', DB::table('option_groups')->where('name', 'Topping')->value('id'))->count());

        // Quán chưa có topping vẫn có nhóm trống đã gắn sẵn, để thêm topping là bán được ở mọi ly như trước.
        $this->emptyShop();
        $drink = $this->product('Trà đào', 30000, drink: true);
        $this->convert();
        $this->assertSame(['Size', 'Đường', 'Đá', 'Topping'], array_column($this->menu($drink), 0));
        $this->assertSame([], $this->menu($drink)[3][6]);
    }

    public function test_surcharges_add_up_to_what_was_charged(): void
    {
        $this->oldShop();
        $this->convert();

        $fees = DB::table('order_items')->orderBy('id')->pluck('options_fee')->map(fn ($fee) => (int) $fee)->all();
        $this->assertSame($fees, $this->lines()->map(fn (array $options) => array_sum(array_column($options, 'price')))->values()->all());

        // Lúc bán size M là 5.000đ, nay là 6.000đ: đơn giữ số tiền đã thu.
        $this->assertSame([5000, 0, 0, 5000, 7000], array_column($this->lines()['day-du'], 'price'));
    }

    public function test_order_rows_point_at_the_new_options(): void
    {
        $shop = $this->oldShop();
        $this->convert();

        $size = DB::table('option_groups')->where('product_id', $shop['tra-sua'])->value('id');
        $sugar = DB::table('option_groups')->where('name', 'Đường')->value('id');
        $topping = DB::table('option_groups')->where('name', 'Topping')->value('id');
        $id = fn (int $group, string $name) => DB::table('options')->where('option_group_id', $group)->where('name', $name)->value('id');

        $line = $this->lines()['day-du'];
        $this->assertSame(
            ['group_id' => $size, 'group' => 'Size', 'multiple' => false, 'id' => $id($size, 'Vừa (M)'), 'name' => 'Vừa (M)', 'label' => 'Size M', 'price' => 5000],
            $line[0],
        );
        $this->assertSame(
            ['group_id' => $sugar, 'group' => 'Đường', 'multiple' => false, 'id' => $id($sugar, '50%'), 'name' => '50%', 'label' => '50% Đường', 'price' => 0],
            $line[1],
        );
        // Topping đã đổi tên sau khi bán: đơn giữ tên cũ, id vẫn trỏ đúng topping đó để đặt lại.
        $this->assertSame(
            ['group_id' => $topping, 'group' => 'Topping', 'multiple' => true, 'id' => $id($topping, 'Trân châu đen'), 'name' => 'Trân châu đen', 'label' => null, 'price' => 5000],
            $line[3],
        );
        $this->down();
        DB::table('toppings')->where('name', 'Trân châu đen')->update(['name' => 'Trân châu hoàng kim']);
        $this->convert();
        $line = $this->lines()['day-du'];
        $this->assertSame('Trân châu đen', $line[3]['name']);
        $this->assertSame('Trân châu hoàng kim', DB::table('options')->where('id', $line[3]['id'])->value('name'));
    }

    public function test_missing_options_get_a_null_id(): void
    {
        $this->oldShop();
        $summary = $this->convert();
        $lines = $this->lines();
        $short = fn (array $options) => array_map(fn ($option) => [$option['name'], $option['id'] !== null, $option['price']], $options);

        $this->assertSame([
            ['Nhỏ (S)', true, 0], ['100%', true, 0], ['100%', true, 0], ['Thạch dừa', false, 4000], ['Trân châu đen', true, 5000],
        ], $short($lines['topping-da-xoa']));
        $this->assertSame([['XL', false, 15000], ['30%', true, 0], ['50%', true, 0]], $short($lines['size-da-xoa']));
        $this->assertSame([
            ['M', false, 5000], ['70%', false, 0], ['100%', false, 0], ['Kem cheese', false, 10000],
        ], $short($lines['mon-da-xoa']));

        $this->assertMatchesRegularExpression('/Dòng đơn có lựa chọn không còn tồn tại\W+3$/mu', $summary);
    }

    public function test_product_that_changed_kind_after_the_sale_gets_null_ids(): void
    {
        $shop = $this->oldShop();
        $this->line($shop['tra-sua'], 'Trà sữa', ['spice' => 'mild']);
        $this->line($shop['banh-trang'], 'Bánh tráng', ['size' => 'M', 'sugar' => 100, 'ice' => 100, 'options_fee' => 5000]);
        $this->convert();

        [$drink, $food] = DB::table('order_items')->orderByDesc('id')->limit(2)->pluck('options')->map(fn ($json) => json_decode($json, true))->reverse()->values()->all();
        $this->assertSame(['Cay ít', null], [$drink[0]['name'], $drink[0]['id']]);
        $this->assertSame('Size M | 100% Đường | 100% Đá', $this->label($food));
        $this->assertSame([null, null, null], array_column($food, 'id'));
    }

    public function test_image_style_follows_has_options(): void
    {
        $shop = $this->oldShop();
        $this->convert();

        $this->assertSame('cup', DB::table('products')->where('id', $shop['tra-sua'])->value('image_style'));
        $this->assertSame('cup', DB::table('products')->where('id', $shop['chua-co-size'])->value('image_style'));
        $this->assertSame('plate', DB::table('products')->where('id', $shop['banh-trang'])->value('image_style'));
    }

    public function test_topping_without_price(): void
    {
        $shop = $this->oldShop();
        $known = ['id' => $shop['den'], 'name' => 'Trân châu đen', 'price' => 5000];
        $free = $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'S', 'sugar' => 100, 'ice' => 100, 'options_fee' => 5000, 'toppings' => [$known, ['name' => 'Đá xay']]]);
        $summary = $this->convert();

        $options = $this->chosen($free);
        $this->assertSame([0, 0, 0, 5000, 0], array_column($options, 'price'));
        $this->assertNull($options[4]['id']);
        $this->assertMatchesRegularExpression('/Dòng đơn có topping thiếu giá\W+1$/mu', $summary);

        $this->down();
        $unknown = $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'M', 'sugar' => 100, 'ice' => 100, 'options_fee' => 9000, 'toppings' => [['id' => $shop['den'], 'name' => 'Trân châu đen', 'price' => null]]]);
        $this->assertRefused($unknown, 'thiếu giá', 'Trà sữa', '9.000đ');
        $this->assertNothingConverted();
    }

    public static function freeToppings(): array
    {
        $free = ['name' => 'Trân châu tặng', 'price' => 0];
        $paid = ['name' => 'Pudding trứng', 'price' => 7000];

        return [
            'topping tặng, size có phụ thu' => ['M', 5000, [$free], [5000, 0]],
            'topping tặng, topping có giá, size có phụ thu' => ['M', 12000, [$free, $paid], [5000, 0, 7000]],
            'topping tặng, size không phụ thu' => ['S', 0, [$free], [0, 0]],
        ];
    }

    #[DataProvider('freeToppings')]
    public function test_free_topping_is_not_a_topping_without_price(string $size, int $fee, array $toppings, array $prices): void
    {
        $shop = $this->oldShop();
        $id = $this->line($shop['tra-sua'], 'Trà sữa', ['size' => $size, 'options_fee' => $fee, 'toppings' => $toppings]);
        $summary = $this->convert();

        $this->assertSame($prices, array_column($this->chosen($id), 'price'));
        $this->assertMatchesRegularExpression('/Dòng đơn có topping thiếu giá\W+0$/mu', $summary);
    }

    /** Cách in cũ bỏ qua mã size "0". */
    public function test_size_code_zero_keeps_its_old_label(): void
    {
        $shop = $this->oldShop();
        $this->sizeRow($shop['tra-dao'], '0', 'Ly mini', 1000, 9);
        $levels = ['size' => '0', 'sugar' => 50, 'ice' => 0];
        $free = $this->line($shop['tra-dao'], 'Trà đào', $levels + ['options_fee' => 5000, 'toppings' => [['id' => $shop['den'], 'name' => 'Trân châu đen', 'price' => 5000]]]);
        $paid = $this->line($shop['tra-dao'], 'Trà đào', $levels + ['options_fee' => 3000]);
        $this->convert();

        $this->assertSame('50% Đường | Không đá | Topping Trân châu đen', $this->label($this->chosen($free)));
        $this->assertSame([0, 0, 5000], array_column($this->chosen($free), 'price'));

        // Có phụ thu thì vẫn phải giữ số tiền đó ở size, dù không in chữ nào.
        $this->assertSame('50% Đường | Không đá', $this->label($this->chosen($paid)));
        $this->assertSame([3000, 0, 0], array_column($this->chosen($paid), 'price'));
        $this->assertSame(DB::table('options')->where('name', 'Ly mini')->value('id'), $this->chosen($paid)[0]['id']);
    }

    public function test_price_and_id_stored_as_text_are_read_as_numbers(): void
    {
        $shop = $this->oldShop();
        $id = $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'S', 'options_fee' => 5000, 'toppings' => [['id' => (string) $shop['den'], 'name' => 'Trân châu đen', 'price' => '5000']]]);
        $this->convert();

        $topping = $this->chosen($id)[1];
        $this->assertSame(5000, $topping['price']);
        $this->assertIsInt($topping['id']);
    }

    public static function oddLines(): array
    {
        $topping = ['id' => 1, 'name' => 'Pudding', 'price' => 7000];

        return [
            'phụ thu nhỏ hơn topping' => [['size' => 'M', 'options_fee' => 5000, 'toppings' => [$topping]], ['5.000đ', '7.000đ', 'cột options_fee, toppings']],
            'phụ thu không rõ của ai' => [['spice' => 'none', 'options_fee' => 3000], ['3.000đ', 'không có size', 'cột options_fee']],
            'topping không có tên' => [['size' => 'M', 'options_fee' => 0, 'toppings' => [['id' => 1, 'price' => 0]]], ['không có tên']],
            'giá topping không phải số' => [['size' => 'M', 'options_fee' => 0, 'toppings' => [['id' => 1, 'name' => 'Pudding', 'price' => 'năm nghìn']]], ['giá', 'Pudding']],
            'giá topping âm' => [['size' => 'M', 'options_fee' => 0, 'toppings' => [['id' => 1, 'name' => 'Pudding', 'price' => -5000]]], ['giá', 'Pudding']],
            'danh sách topping hỏng' => [['size' => 'M', 'options_fee' => 0, 'toppings' => 'Pudding'], ['danh sách topping', 'cột toppings']],
            'mức cay lạ' => [['spice' => 'extreme', 'options_fee' => 0], ['extreme', 'cột spice']],
        ];
    }

    #[DataProvider('oddLines')]
    public function test_odd_line_stops_the_conversion(array $line, array $reasons): void
    {
        $shop = $this->oldShop();
        $id = $this->line($shop['tra-sua'], 'Trà sữa', $line);

        $this->assertRefused($id, 'Trà sữa', "order_items.id = {$id}", ...$reasons);
        $this->assertNothingConverted();
    }

    public function test_all_bad_lines_are_reported_at_once(): void
    {
        $shop = $this->oldShop();
        $first = $this->line($shop['banh-trang'], 'Bánh tráng', ['options_fee' => 3000]);
        $second = $this->line($shop['tra-sua'], 'Trà sữa', ['spice' => 'extreme']);
        $message = $this->failure(fn () => $this->convert())->getMessage();
        $this->assertStringContainsString('2 dòng', $message);
        $this->assertMatchesRegularExpression("/^- Đơn DON-11, món Bánh tráng: .*3\.000đ.* cột options_fee.* order_items\.id = {$first}\.$/mu", $message);
        $this->assertMatchesRegularExpression("/^- Đơn DON-12, món Trà sữa: .*extreme.* cột spice.* order_items\.id = {$second}\.$/mu", $message);
        $this->assertStringNotContainsString('dòng nữa', $message);
        $this->assertNothingConverted();

        foreach (range(3, 53) as $i) {
            $this->line($shop['banh-trang'], 'Bánh tráng', ['options_fee' => 3000]);
        }
        $message = $this->failure(fn () => $this->convert())->getMessage();
        $this->assertSame(50, preg_match_all('/^- Đơn /mu', $message));
        $this->assertStringContainsString('53 dòng', $message);
        $this->assertStringEndsWith('và 3 dòng nữa', $message);
        $this->assertNothingConverted();
    }

    public function test_price_the_new_table_cannot_hold_stops_with_the_item_name(): void
    {
        $shop = $this->oldShop();
        $this->sizeRow($shop['tra-dao'], 'XXL', 'Ly khổng lồ', 4294967295, 9);
        $this->convert();
        $this->assertSame(4294967295, (int) DB::table('options')->where('name', 'Ly khổng lồ')->value('price'));
        $this->down();

        DB::table('product_sizes')->where('code', 'XXL')->update(['price' => 4294967296]);
        $this->topping('Vàng lá', 9999999999);
        $error = $this->failure(fn () => $this->convert());
        $this->assertSame(RuntimeException::class, $error::class);
        foreach (['Trà đào', 'Ly khổng lồ', '4.294.967.296đ', 'Vàng lá', '9.999.999.999đ'] as $words) {
            $this->assertStringContainsString($words, $error->getMessage());
        }
        $this->assertNothingConverted();
    }

    public function test_orders_written_during_the_conversion_are_reported(): void
    {
        $shop = $this->oldShop();
        $done = false;
        Event::listen(TransactionCommitted::class, function () use ($shop, &$done) {
            if (! $done) {
                $done = true;
                $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'M', 'options_fee' => 6000]);
            }
        });
        $output = $this->convert();

        $this->assertTrue($done);
        $this->assertMatchesRegularExpression('/CẢNH BÁO.*1 dòng đơn/u', $output);
        $this->assertStringContainsString('./deploy.sh', $output);
        $this->assertMatchesRegularExpression('/Số dòng đơn\W+10$/mu', $output);
    }

    public function test_no_warning_when_nothing_was_written_during_the_conversion(): void
    {
        $this->oldShop();
        $this->assertStringNotContainsString('CẢNH BÁO', $this->convert());
    }

    public function test_mismatch_rolls_everything_back(): void
    {
        $shop = $this->oldShop();
        $id = $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'M', 'options_fee' => 1000, 'toppings' => [['id' => $shop['den'], 'name' => 'Trân châu đen', 'price' => 5000]]]);
        $this->assertRefused($id);
        $this->assertNothingConverted();

        DB::table('order_items')->where('id', $id)->update(['options_fee' => 10000]);
        $this->convert();
        $this->assertSame([5000, 5000], array_column($this->chosen($id), 'price'));
    }

    /** Mỗi trường hợp làm hỏng một chỗ ngay trong lúc chuyển, như một lỗi của chính migration. */
    public static function corruptions(): array
    {
        $line = fn (Closure $change) => function () use ($change) {
            $row = DB::table('order_items')->whereNotNull('options')->orderBy('id')->first(['id', 'options']);
            DB::table('order_items')->where('id', $row->id)->update(['options' => json_encode($change(json_decode($row->options, true)))]);
        };
        $option = fn (string $name, ?array $values) => fn () => $values
            ? DB::table('options')->where('name', $name)->update($values)
            : DB::table('options')->where('name', $name)->delete();
        $group = fn (string $name, array $values) => fn () => DB::table('option_groups')->where('name', $name)->update($values);

        return [
            'tên size trong đơn' => [$line(fn ($options) => array_replace_recursive($options, [['name' => 'Lớn (L)']])), 'DON-1', 'không trỏ đúng'],
            'chữ trên tem' => [$line(fn ($options) => array_replace_recursive($options, [['label' => 'Size L']])), 'DON-1', 'chữ trên tem trước là'],
            'mất một lựa chọn' => [$line(fn ($options) => array_slice($options, 0, -1)), 'DON-1', 'chữ trên tem trước là'],
            'tiền' => [$line(fn ($options) => array_replace_recursive($options, [['price' => 4000]])), 'DON-1', 'phụ thu đã thu'],
            'trỏ nhầm lựa chọn' => [$line(fn ($options) => array_replace_recursive($options, [['id' => $options[1]['id']]])), 'DON-1', 'không trỏ đúng'],
            'trỏ nhầm topping' => [$line(fn ($options) => array_replace_recursive($options, [3 => ['id' => $options[4]['id']]])), 'DON-1', 'không trỏ đúng'],
            'mất id' => [$line(fn ($options) => array_replace_recursive($options, [['id' => null]])), 'DON-1', 'không trỏ đúng'],
            'chuyển tiền từ topping sang size' => [$line(fn ($options) => array_replace_recursive($options, [0 => ['price' => 6000], 3 => ['price' => 4000]])), 'DON-1', 'từng phần'],
            'chuyển tiền giữa hai topping' => [$line(fn ($options) => array_replace_recursive($options, [3 => ['price' => 7000], 4 => ['price' => 5000]])), 'DON-1', 'từng phần'],
            'giá size' => [$option('Ly nhỏ', ['price' => 0]), 'Trà đào', 'lệch size'],
            'tên size' => [$option('Ly 700ml', ['name' => 'Ly to']), 'Trà đào', 'lệch size'],
            'thiếu size' => [fn () => DB::table('options')->where('name', 'Lớn (L)')->delete(), 'Trà sữa', 'lệch size'],
            'size thành chọn nhiều' => [$group('Size', ['is_multiple' => true]), 'Trà đào', 'lệch size'],
            'mặc định' => [$option('100%', ['is_default' => false]), 'Nhóm Đường'],
            'thiếu mức đường' => [$option('30%', null), 'Nhóm Đường'],
            'thiếu mức đá' => [$option('Không đá', null), 'Nhóm Đá'],
            'thiếu mức cay' => [$option('Cay vừa', null), 'Nhóm Độ cay'],
            'chữ in mức cay' => [$option('Cay vừa', ['label' => 'Cay']), 'Nhóm Độ cay'],
            'thứ tự mức đường' => [$option('30%', ['sort_order' => 99]), 'Nhóm Đường'],
            'topping bật lại' => [$option('Pudding trứng', ['is_available' => true]), 'Nhóm Topping'],
            'topping thành chọn một' => [$group('Topping', ['is_multiple' => false]), 'Nhóm Topping'],
            'topping thành bắt buộc' => [$group('Topping', ['is_required' => true]), 'Nhóm Topping'],
            'topping có tối đa' => [$group('Topping', ['max_select' => 3]), 'Nhóm Topping'],
            'đường không bắt buộc' => [$group('Đường', ['is_required' => false]), 'Nhóm Đường'],
            'thứ tự nhóm' => [$group('Đá', ['sort_order' => 5]), 'Nhóm Đá'],
            'nhóm thừa' => [fn () => DB::table('option_groups')->insert(['name' => 'Lạ']), 'Lạ'],
            'thứ tự nhóm trong món' => [fn () => DB::table('option_group_product')->where('sort_order', 30)->update(['sort_order' => 50]), 'Trà đào', 'lệch các nhóm'],
            'chưa gắn nhóm' => [fn () => DB::table('option_group_product')->where('sort_order', 40)->delete(), 'Trà đào', 'lệch các nhóm'],
            'kiểu ảnh' => [fn () => DB::table('products')->where('name', 'Bánh tráng')->update(['image_style' => 'cup']), 'Bánh tráng', 'lệch kiểu ảnh'],
            'mất đơn' => [fn () => DB::table('orders')->where('order_code', 'DON-3')->delete(), 'Số đơn'],
            'tổng tiền' => [fn () => DB::table('orders')->where('order_code', 'DON-3')->update(['total' => 1]), 'Tổng tiền'],
        ];
    }

    #[DataProvider('corruptions')]
    public function test_self_check_catches_a_wrong_conversion(Closure $corrupt, string ...$named): void
    {
        $this->oldShop();
        $done = false;
        DB::listen(function ($query) use ($corrupt, &$done) {
            if (! $done && preg_match('/^update .order_items. set .options./', $query->sql)) {
                $done = true;
                $corrupt();
            }
        });
        $before = $this->oldData();

        $error = $this->failure(fn () => $this->convert());
        $this->assertTrue($done);
        $this->assertInstanceOf(RuntimeException::class, $error);
        foreach ($named as $words) {
            $this->assertStringContainsString($words, $error->getMessage());
        }
        // Cột `options` đã về null sau khi hoàn tác, nên phải chỉ tới các cột cũ.
        $this->assertStringNotContainsString('Xem cột options ', $error->getMessage());
        $this->assertNothingConverted();
        $this->assertEquals($before, $this->oldData());
    }

    public function test_empty_shop_creates_nothing(): void
    {
        $this->assertSame('', $this->convert());
        $this->assertSame([0, 0, 0], [DB::table('option_groups')->count(), DB::table('options')->count(), DB::table('option_group_product')->count()]);
    }

    public function test_summary_shows_what_was_converted(): void
    {
        $this->oldShop();
        $summary = $this->convert();

        foreach ([
            'Số món' => '4', 'Số đơn' => '10', 'Số dòng đơn' => '10', 'Tổng tiền các đơn' => '500.000đ',
            'Số nhóm' => '7', 'Số lựa chọn' => '21', 'Dòng đơn có topping thiếu giá' => '0',
        ] as $name => $value) {
            $this->assertMatchesRegularExpression("/^\W*{$name}\W+".preg_quote($value).'$/mu', $summary);
        }
    }

    public function test_old_columns_and_updated_at_are_untouched(): void
    {
        $this->oldShop();
        $before = $this->oldData();
        $this->convert();

        $this->assertEquals($before, $this->oldData());
    }

    public function test_rollback_with_new_orders_keeps_everything(): void
    {
        $shop = $this->beforeUpgrade();
        $this->artisanOutput('migrate');
        $this->line($shop['tra-sua'], 'Trà sữa', ['options_fee' => 6000, 'options' => [
            ['group_id' => 1, 'group' => 'Size', 'multiple' => false, 'id' => 2, 'name' => 'Vừa (M)', 'label' => 'Size M', 'price' => 6000],
        ]]);
        $before = $this->everything();
        $this->assertContains(self::FILE, $before['migrations']);

        $error = $this->failure(fn () => $this->artisanOutput('migrate:rollback', ['--step' => 2]));
        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertStringContainsString('1 đơn', $error->getMessage());
        $this->assertEquals($before, $this->everything());

        $this->assertStringContainsString('Nothing to migrate', $this->artisanOutput('migrate'));
        $this->assertEquals($before, $this->everything());
    }

    /** @return array<string, array{string}> */
    public static function orderStatuses(): array
    {
        return ['đơn mới' => ['pending'], 'đơn đã hủy' => ['cancelled']];
    }

    #[DataProvider('orderStatuses')]
    public function test_rollback_is_refused_after_an_order_without_choices(string $status): void
    {
        $shop = $this->beforeUpgrade();
        $this->artisanOutput('migrate');
        // Nước đóng chai không có nhóm nào, nên dòng đơn giống hệt một dòng đời đầu đã chuyển.
        $line = $this->line($shop['tra-sua'], 'Nước suối', ['options_fee' => 0, 'options' => []]);
        DB::table('orders')->where('id', DB::table('order_items')->where('id', $line)->value('order_id'))->update(['status' => $status]);
        $before = $this->everything();

        $error = $this->failure(fn () => $this->artisanOutput('migrate:rollback', ['--step' => 2]));
        $this->assertStringContainsString('1 đơn', (string) $error?->getMessage());
        $this->assertEquals($before, $this->everything());
        $this->assertSame('[]', DB::table('order_items')->where('id', $line)->value('options'));
        $this->assertStringContainsString('Nothing to migrate', $this->artisanOutput('migrate'));
        $this->assertEquals($before, $this->everything());
    }

    public function test_first_orders_of_a_new_shop_block_the_rollback_too(): void
    {
        Artisan::call('migrate:fresh');
        $this->line(null, 'Nước suối', ['options_fee' => 0, 'options' => []]);

        $this->assertStringContainsString('1 đơn', (string) $this->failure(fn () => $this->artisanOutput('migrate:rollback', ['--step' => 2]))?->getMessage());
    }

    public function test_old_orders_without_choices_do_not_block_the_rollback(): void
    {
        $this->beforeUpgrade();
        $this->line(null, 'Bánh tráng đời đầu', ['options_fee' => 0]);
        $old = $this->oldData();
        $this->artisanOutput('migrate');
        $this->assertContains('[]', DB::table('order_items')->pluck('options')->all());

        $this->artisanOutput('migrate:rollback', ['--step' => 2]);
        $this->assertEquals($old, $this->oldData());
    }

    public function test_rollback_is_refused_when_the_marker_is_gone(): void
    {
        $this->beforeUpgrade();
        $this->artisanOutput('migrate');
        DB::table('settings')->where('key', self::MARK)->delete();
        $before = $this->everything();

        $this->assertStringContainsString('không còn dấu mốc', (string) $this->failure(fn () => $this->artisanOutput('migrate:rollback', ['--step' => 2]))?->getMessage());
        $this->assertEquals($before, $this->everything());
    }

    public function test_rollback_without_new_orders_can_be_repeated(): void
    {
        $this->beforeUpgrade();
        $old = $this->oldData();
        $this->artisanOutput('migrate');
        $first = $this->everything();
        $this->assertSame(7, count($first['option_groups']));

        $this->artisanOutput('migrate:rollback', ['--step' => 2]);
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('option_groups'));
        $this->assertEquals($old, $this->oldData());

        $this->artisanOutput('migrate');
        $this->assertEquals($first, $this->everything());
    }

    public function test_down_alone_clears_the_conversion(): void
    {
        $this->oldShop();
        $before = $this->oldData();
        $this->convert();
        $this->down();

        $this->assertNothingConverted();
        $this->assertEquals($before, $this->oldData());
    }

    public function test_second_conversion_is_refused(): void
    {
        $shop = $this->beforeUpgrade();
        $this->artisanOutput('migrate');
        $this->line($shop['tra-sua'], 'Trà sữa', ['options_fee' => 0, 'options' => [
            ['group_id' => 1, 'group' => 'Size', 'multiple' => false, 'id' => 1, 'name' => 'Nhỏ (S)', 'label' => 'Size S', 'price' => 0],
        ]]);
        DB::table('migrations')->where('migration', self::FILE)->delete();
        $before = $this->everything();

        $this->assertStringContainsString('đã được chuyển', (string) $this->failure(fn () => $this->artisanOutput('migrate'))?->getMessage());
        $this->assertEquals($before, $this->everything());

        // Nhóm bị xóa hết thì các đơn đã chuyển vẫn đủ để từ chối.
        DB::table('option_groups')->delete();
        $before = $this->everything();
        $this->assertStringContainsString('đã được chuyển', (string) $this->failure(fn () => $this->convert())?->getMessage());
        $this->assertEquals($before, $this->everything());

        // Chỉ còn dấu mốc cũng đủ.
        DB::table('order_items')->update(['options' => null]);
        $this->assertStringContainsString('đã được chuyển', (string) $this->failure(fn () => $this->convert())?->getMessage());
    }

    public function test_migration_is_marked_for_manual_check(): void
    {
        $this->assertStringContainsString('@can-kiem-tra', file_get_contents($this->path()));
    }

    /**
     * Quán đang chạy trước nâng cấp. Mỗi dòng đơn một trường hợp, xem khóa trong `lines()`.
     *
     * @return array<string, int>
     */
    private function oldShop(): array
    {
        $shop = [
            'tra-dao' => $this->product('Trà đào', 30000, drink: true),
            'tra-sua' => $this->product('Trà sữa', 35000, drink: true),
            'chua-co-size' => $this->product('Trà mới', 25000, drink: true),
            'banh-trang' => $this->product('Bánh tráng', 25000, drink: false),
            'den' => $this->topping('Trân châu đen', 5000),
            'pudding' => $this->topping('Pudding trứng', 7000, active: false),
            'cheese' => $this->topping('Kem cheese', 10000),
        ];
        $this->sizeRow($shop['tra-dao'], '700', 'Ly 700ml', 8000, 5); // thêm trước nhưng xếp sau
        $this->sizeRow($shop['tra-dao'], 'NHO', 'Ly nhỏ', 2000, 1);
        $this->sizeRow($shop['tra-sua'], 'S', 'Nhỏ (S)', 0, 0);
        $this->sizeRow($shop['tra-sua'], 'M', 'Vừa (M)', 6000, 1);
        $this->sizeRow($shop['tra-sua'], 'L', 'Lớn (L)', 10000, 2);

        $den = ['id' => $shop['den'], 'name' => 'Trân châu đen', 'price' => 5000];
        $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'M', 'sugar' => 50, 'ice' => 0, 'options_fee' => 17000, 'toppings' => [$den, ['id' => $shop['pudding'], 'name' => 'Pudding trứng', 'price' => 7000]]]);
        $this->line($shop['tra-dao'], 'Trà đào', ['size' => '700', 'sugar' => 0, 'ice' => 70, 'options_fee' => 8000, 'toppings' => []]);
        $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'M', 'options_fee' => 5000]);
        $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'L', 'options_fee' => 15000, 'toppings' => [$den]]);
        $this->line($shop['banh-trang'], 'Bánh tráng', ['spice' => 'hot', 'toppings' => []]);
        $this->line($shop['banh-trang'], 'Bánh tráng', []);
        $this->line($shop['banh-trang'], 'Bánh tráng', ['spice' => 'none']);
        $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'S', 'sugar' => 100, 'ice' => 100, 'options_fee' => 9000, 'toppings' => [['id' => 999, 'name' => 'Thạch dừa', 'price' => 4000], $den]]);
        $this->line($shop['tra-sua'], 'Trà sữa', ['size' => 'XL', 'sugar' => 30, 'ice' => 50, 'options_fee' => 15000]);
        $this->line(null, 'Hồng trà', ['size' => 'M', 'sugar' => 70, 'ice' => 100, 'options_fee' => 15000, 'toppings' => [['id' => $shop['cheese'], 'name' => 'Kem cheese', 'price' => 10000]]]);

        return $shop;
    }

    /** Bảng đã đủ nhưng coi như chưa chuyển dữ liệu, để test nạp dữ liệu cũ rồi tự gọi up(). */
    private function emptyShop(): void
    {
        Artisan::call('migrate:fresh');
        DB::table('settings')->where('key', self::MARK)->delete();
    }

    /** Cơ sở dữ liệu ngay trước nâng cấp: chưa có hai migration của đợt B. */
    private function beforeUpgrade(): array
    {
        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => 2]);

        return $this->oldShop();
    }

    private function product(string $name, int $price, bool $drink): int
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['name' => 'Thực đơn', 'slug' => 'thuc-don', 'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME]);

        return DB::table('products')->insertGetId([
            'category_id' => $category, 'name' => $name, 'slug' => 'mon-'.bin2hex(random_bytes(4)), 'price' => $price,
            'has_options' => $drink, 'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME,
        ]);
    }

    private function sizeRow(int $product, string $code, string $label, int $price, int $order): void
    {
        DB::table('product_sizes')->insert([
            'product_id' => $product, 'code' => $code, 'label' => $label, 'price' => $price, 'sort_order' => $order,
            'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME,
        ]);
    }

    private function topping(string $name, int $price, bool $active = true): int
    {
        return DB::table('toppings')->insertGetId([
            'name' => $name, 'price' => $price, 'is_active' => $active, 'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME,
        ]);
    }

    /** Một đơn một dòng, mã DON-1, DON-2... Trả về id của dòng. */
    private function line(?int $product, string $name, array $values): int
    {
        $order = DB::table('orders')->insertGetId([
            'order_code' => 'DON-'.(DB::table('orders')->count() + 1), 'customer_name' => 'Lan', 'phone' => '0901234567',
            'subtotal' => 50000, 'total' => 50000, 'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME,
        ]);
        foreach (['toppings', 'options'] as $json) {
            if (isset($values[$json])) {
                $values[$json] = json_encode($values[$json]);
            }
        }

        return DB::table('order_items')->insertGetId($values + [
            'order_id' => $order, 'product_id' => $product, 'product_name' => $name, 'unit_price' => 50000, 'quantity' => 1,
            'line_total' => 50000, 'created_at' => self::OLD_TIME, 'updated_at' => self::OLD_TIME,
        ]);
    }

    private function path(): string
    {
        return database_path('migrations/'.self::FILE.'.php');
    }

    private function migration(): Migration
    {
        return require $this->path();
    }

    private function convert(): string
    {
        return $this->captured(fn () => $this->migration()->up());
    }

    private function down(): void
    {
        $this->migration()->down();
    }

    private function artisanOutput(string $command, array $options = []): string
    {
        return $this->captured(fn () => Artisan::call($command, $options)).Artisan::output();
    }

    private function captured(Closure $run): string
    {
        ob_start();
        try {
            $run();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function failure(Closure $run): ?Throwable
    {
        try {
            $run();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function assertRefused(int $line, string ...$words): void
    {
        $code = DB::table('orders')->where('id', DB::table('order_items')->where('id', $line)->value('order_id'))->value('order_code');
        $error = $this->failure(fn () => $this->convert());
        $this->assertInstanceOf(RuntimeException::class, $error);
        foreach ([$code, ...$words] as $word) {
            $this->assertStringContainsString($word, $error->getMessage());
        }
    }

    private function assertNothingConverted(): void
    {
        $this->assertFalse(DB::table('settings')->where('key', self::MARK)->exists());
        foreach (['option_groups', 'options', 'option_group_product'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame(0, DB::table('order_items')->whereNotNull('options')->count());
        $this->assertSame(['default'], DB::table('products')->distinct()->pluck('image_style')->all());
    }

    /**
     * `order_items.options` của mười dòng trong `oldShop()`. Xếp lại khóa vì MySQL tự đổi thứ tự khóa trong cột JSON.
     *
     * @return Collection<string, list<array<string, mixed>>>
     */
    private function lines(): Collection
    {
        $keys = array_flip(['group_id', 'group', 'multiple', 'id', 'name', 'label', 'price']);
        $lines = DB::table('order_items')->orderBy('id')->limit(10)->pluck('options')
            ->map(fn (string $json) => array_map(fn (array $option) => array_merge($keys, $option), json_decode($json, true)));

        return collect([
            'day-du', 'khong-duong', 'doi-dau', 'doi-dau-topping', 'mon-an', 'mon-an-doi-dau', 'mon-an-khong-cay',
            'topping-da-xoa', 'size-da-xoa', 'mon-da-xoa',
        ])->combine($lines);
    }

    private function chosen(int $line): array
    {
        return json_decode(DB::table('order_items')->where('id', $line)->value('options'), true);
    }

    /** Quy tắc in mới trong bản thiết kế. Lựa chọn không có chữ nào thì không để lại dấu nối. */
    private function label(array $options): string
    {
        return collect($options)->groupBy('group')->map(function (Collection $chosen, string $group) {
            $text = $chosen->map(fn (array $option) => $option['label'] ?? $option['name'])->join(', ');

            return $chosen[0]['multiple'] ? "$group $text" : $text;
        })->filter(fn (string $text) => $text !== '')->join(' | ');
    }

    /** Các nhóm của một món: tên, chọn nhiều, bắt buộc, tối đa, món sở hữu, thứ tự, rồi các lựa chọn. */
    private function menu(int $product): array
    {
        return DB::table('option_group_product as pivot')->join('option_groups as g', 'g.id', '=', 'pivot.option_group_id')
            ->where('pivot.product_id', $product)->orderBy('pivot.sort_order')
            ->get(['g.id', 'g.name', 'g.is_multiple', 'g.is_required', 'g.max_select', 'g.product_id', 'g.sort_order', 'pivot.sort_order as position'])
            ->each(fn ($group) => $this->assertSame((int) $group->sort_order, (int) $group->position))
            ->map(fn ($group) => [
                $group->name, (bool) $group->is_multiple, (bool) $group->is_required, $group->max_select, $group->product_id, (int) $group->sort_order,
                DB::table('options')->where('option_group_id', $group->id)->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn ($option) => [$option->name, $option->label, (int) $option->price, (bool) $option->is_available, (bool) $option->is_default])->all(),
            ])->all();
    }

    /** Mọi bảng và cột có trước nâng cấp. */
    private function oldData(): array
    {
        $rows = fn (string $table, array $new = []) => DB::table($table)->orderBy('id')->get()
            ->map(fn ($row) => array_diff_key((array) $row, array_flip($new)))->all();

        return [
            'products' => $rows('products', ['image_style']), 'product_sizes' => $rows('product_sizes'), 'toppings' => $rows('toppings'),
            'orders' => $rows('orders'), 'order_items' => $rows('order_items', ['options']),
        ];
    }

    private function everything(): array
    {
        $rows = fn (string $table, string $order = 'id') => DB::table($table)->orderBy($order)->get()
            ->map(fn ($row) => array_diff_key((array) $row, ['created_at' => 1, 'updated_at' => 1]))->all();

        return $this->oldData() + [
            'option_groups' => $rows('option_groups'), 'options' => $rows('options'),
            'option_group_product' => DB::table('option_group_product')->orderBy('product_id')->orderBy('option_group_id')->get()->map(fn ($row) => (array) $row)->all(),
            'converted' => DB::table('order_items')->orderBy('id')->pluck('options', 'id')->all(),
            'image_style' => DB::table('products')->orderBy('id')->pluck('image_style', 'id')->all(),
            'settings' => DB::table('settings')->orderBy('key')->pluck('value', 'key')->all(),
            'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
        ];
    }
}
