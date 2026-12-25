<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\LabelSample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LabelPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function preview(array $form): TestResponse
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.label-preview'), $form);
    }

    /** @param  list<string>  $names */
    private function group(string $name, array $names, array $data = []): array
    {
        return $data + ['name' => $name, 'is_multiple' => '0', 'is_required' => '1', 'max_select' => '', 'sort_order' => '10',
            'options' => array_map(fn ($option) => ['name' => $option, 'label' => null, 'price' => '0', 'is_available' => '1', 'sort_order' => '0'], $names)];
    }

    /** Chữ của từng lựa chọn trên ly mẫu, theo nhóm. */
    private function labels(array $form): array
    {
        $labels = [];
        foreach (app(LabelSample::class)->build($form)['item']->options as $option) {
            $labels[$option['group']][] = $option['label'] ?? $option['name'];
        }

        return $labels;
    }

    private function note(array $form): ?string
    {
        $header = $this->preview($form)->assertOk()->headers->get('X-Label-Note');

        return $header === null ? null : rawurldecode($header);
    }

    public function test_single_choice_group_uses_its_longest_label(): void
    {
        $form = $this->group('Size', ['Nhỏ', 'Vừa', 'Rất rất rất to']);
        $form['options'][0]['label'] = 'Size nhỏ có nắp đậy kín';
        $form['options'][2]['label'] = 'XL';

        $this->assertSame(['Size' => ['Size nhỏ có nắp đậy kín']], $this->labels($form));
        $this->assertNull($this->note($form));
        $this->preview($form)->assertSee('data-cup', false)->assertSee('Tên món');
    }

    public function test_multiple_choice_group_takes_as_many_long_labels_as_customers_can(): void
    {
        $names = ['Kem', 'Trân châu đen', 'Đậu', 'Khúc bạch phô mai', 'Pudding trứng gà'];
        $limited = $this->group('Topping', $names, ['is_multiple' => '1', 'max_select' => '2']);
        $this->assertSame(['Topping' => ['Khúc bạch phô mai', 'Pudding trứng gà']], $this->labels($limited));
        $this->assertNull($this->note($limited));

        $unlimited = ['max_select' => ''] + $limited;
        $this->assertSame(['Topping' => ['Trân châu đen', 'Khúc bạch phô mai', 'Pudding trứng gà']], $this->labels($unlimited));
        $this->assertSame('Tem mẫu với 3 lựa chọn Topping', $this->note($unlimited));

        // Chỉ có 2 lựa chọn thì tem mẫu đã là tem dài nhất, không cần nhắc.
        $this->assertNull($this->note(['options' => array_slice($unlimited['options'], 0, 2)] + $unlimited));
    }

    public function test_product_preview_combines_shared_and_unsaved_groups_in_order(): void
    {
        $shared = [];
        foreach (['Đường' => ['50% Đường', 'Không'], 'Đá' => ['Không đá', 'Ít'], 'Độ cay' => ['Cay nhiều']] as $name => $options) {
            $group = OptionGroup::create(['name' => $name, 'is_required' => true]);
            foreach ($options as $option) {
                $group->options()->create(['name' => $option]);
            }
            $shared[] = $group->id;
        }
        $form = ['name' => 'Trà cam', 'image_style' => 'cup',
            'groups' => [$shared[0] => ['on' => '1', 'sort_order' => '30'], $shared[1] => ['on' => '1', 'sort_order' => '20'], $shared[2] => ['sort_order' => '1']],
            'own' => ['a' => $this->group('Cốt', ['Vani', 'Chocolate'], ['sort_order' => '25']), 'b' => $this->group('Size', ['Size M'], ['sort_order' => '5'])]];

        $this->assertSame(['Size' => ['Size M'], 'Đá' => ['Không đá'], 'Cốt' => ['Chocolate'], 'Đường' => ['50% Đường']], $this->labels($form));
        $ids = array_column(app(LabelSample::class)->build($form)['item']->options, 'group_id');
        $this->assertCount(4, array_unique($ids), 'Hai nhóm chưa lưu không được bị gộp làm một.');
        $this->preview($form)->assertSee('Trà cam');
    }

    /** Cần `OrderItem::variantLine()` đọc `options` (Task 3). Trước khi ghép nhánh thì bỏ qua. */
    public function test_rendered_label_prints_the_sample_options(): void
    {
        if (OrderItem::variantLine((new OrderItem)->setAttribute('options', [['group_id' => 1, 'group' => 'A', 'multiple' => false, 'id' => 1, 'name' => 'B', 'label' => null, 'price' => 0]])) === '') {
            $this->markTestSkipped('variantLine() chưa đọc options trên nhánh này.');
        }
        $this->preview($this->group('Topping', ['Kem', '<script>alert(1)</script>'], ['is_multiple' => '1']))
            ->assertSee('Topping Kem, <script>alert(1)</script>')->assertDontSee('<script>alert', false);
    }

    public function test_markup_and_broken_input_still_give_a_label(): void
    {
        $this->preview(['name' => '<script>alert(1)</script>', 'image_style' => 'cup'])
            ->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert', false);

        $broken = [
            [], ['is_multiple' => '1'], ['is_multiple' => ['x'], 'name' => ['x'], 'options' => 'x', 'max_select' => ['x']],
            ['is_multiple' => '1', 'options' => ['x', ['name' => ['x'], 'label' => ['x']], ['name' => null], ['name' => 'Kem', 'sort_order' => 'x', 'price' => 'x']], 'max_select' => '-5', 'default' => ['x']],
            ['is_multiple' => '1', 'max_select' => '99999999999999999999', 'options' => [['name' => 'Kem']]],
            ['name' => ['x'], 'groups' => 'x', 'own' => 'x'], ['groups' => ['x' => ['on' => '1'], 5 => 'x', 999 => ['on' => ['x'], 'sort_order' => ['x']]], 'own' => ['x', ['options' => 'x'], ['name' => 'A']]],
        ];
        foreach ($broken as $i => $form) {
            $this->assertSame(200, $this->preview($form)->assertSee('data-cup', false)->status(), "Trường hợp $i");
        }
    }

    /** Bấm Lưu ngay khi đang gõ thì yêu cầu xem trước có thể chen vào giữa lần báo lỗi và lần mở lại form. */
    public function test_preview_does_not_swallow_a_refused_save(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $form = ['form_end' => '1', 'name' => ''] + $this->group('', ['Chữ chủ quán vừa gõ']);
        $this->from(route('admin.option-groups.create'))->post(route('admin.option-groups.store'), $form)->assertSessionHasErrors('name');
        $this->post(route('admin.label-preview'), $form)->assertOk();
        $this->get(route('admin.option-groups.create'))->assertSee('Vui lòng nhập tên nhóm.')->assertSee('Chữ chủ quán vừa gõ');
    }

    public function test_preview_writes_nothing_and_is_owner_only(): void
    {
        $product = Category::create(['name' => 'Trà', 'slug' => 'tra'])->products()->create(['name' => 'Trà', 'slug' => 'tra', 'price' => 1000]);
        $group = OptionGroup::create(['name' => 'Topping', 'is_multiple' => true]);
        $group->options()->create(['name' => 'Kem']);
        $dump = fn () => array_map(fn ($table) => DB::table($table)->get()->toJson(), ['products', 'option_groups', 'options', 'option_group_product', 'orders', 'order_items']);
        $before = $dump();

        $this->preview(['id' => $group->id] + $this->group('Tên khác', ['X']))->assertOk();
        $this->preview(['name' => 'Tên khác', 'groups' => [$group->id => ['on' => '1']], 'own' => [$this->group('A', ['B'])]])->assertOk();
        $this->assertSame($before, $dump());
        $this->assertSame(0, $product->optionGroups()->count());

        $this->actingAs(User::factory()->create(['role' => 'staff']))->post(route('admin.label-preview'), [])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->post(route('admin.label-preview'), [])->assertForbidden();
    }
}
