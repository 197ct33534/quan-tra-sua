<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\MenuDraft;
use App\Services\MenuTemplates;
use App\Support\Preset;
use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/** Áp dụng mẫu qua đúng form của trang xem trước, theo tên ô đã định trong kế hoạch đợt D. */
trait PostsTemplateForms
{
    protected const STALE = 'Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.';

    /** @var array<string, User> */
    private array $people = [];

    /** Hai mẫu nhỏ, để test không phụ thuộc vào nội dung sáu mẫu thật. */
    protected function useSmallTemplates(): void
    {
        config()->set('menu_templates', [
            'pho' => [
                'name' => 'Phở, bún', 'sort_order' => 30,
                'groups' => [
                    'to' => ['own' => true] + Preset::single('Cỡ tô', 10, [Preset::option('Tô thường', default: true), Preset::option('Tô lớn', price: 10000)]),
                    'do-cay' => 'do-cay',
                    'mon-them' => Preset::multiple('Món thêm', 30, [Preset::option('Trứng chần', price: 5000), Preset::option('Quẩy', 'Thêm quẩy', 5000), Preset::option('Bò viên', price: 10000)], 3),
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
            'banh-mi' => [
                'name' => 'Bánh mì', 'sort_order' => 40,
                'groups' => ['nuoc-sot' => Preset::multiple('Nước sốt', 20, [Preset::option('Tương ớt'), Preset::option('Mayonnaise')])],
                'categories' => ['banh-mi' => ['name' => 'Bánh mì', 'tone' => 'yolk', 'image_style' => 'plate', 'products' => [
                    'banh-mi-thit' => ['name' => 'Bánh mì thịt', 'price' => 20000, 'groups' => ['nuoc-sot']],
                    'banh-mi-trung' => ['name' => 'Bánh mì trứng', 'price' => 15000, 'groups' => ['nuoc-sot']],
                ]]],
            ],
        ]);
    }

    /** Mỗi vai một người, mỗi lần đổi vai là một phiên khác. */
    protected function as(string $role): static
    {
        $this->flushSession();

        return $this->actingAs($this->people[$role] ??= User::factory()->create(compact('role')));
    }

    /**
     * Form vừa mở, chưa sửa gì. Nhóm chưa quyết định thì chưa ô nào được chọn nên không có `use`; tên nhóm mới chỉ có khi trùng tên.
     *
     * @param  ?array  $old  Dữ liệu cũ khi trang mở lại sau khi bị từ chối. `version` luôn là mã mới tính, không lấy từ đây.
     * @return array{products: array<string, array{on: string, price: string}>, groups: array<string, array>, template: string, version: string, form_end: string}
     */
    protected function templateForm(string $key = 'pho', ?array $old = null): array
    {
        $draft = new MenuDraft($key, MenuTemplates::find($key), $old);
        $products = $groups = [];
        foreach ($draft->categories() as $category) {
            foreach ($category['products'] as $p => $row) {
                if (! $row['exists']) {
                    $products[$p] = ['on' => $row['on'] ? '1' : '0', 'price' => $row['price']];
                }
            }
        }
        foreach ($draft->groups() as $g => $row) {
            $groups[$g] = ['prices' => $row['prices']]
                + ($row['use'] === null ? [] : ['use' => (string) $row['use']])
                + ($row['matches']->isEmpty() ? [] : ['name' => $row['name']]);
        }

        return array_filter(compact('products', 'groups')) + ['template' => $key, 'version' => $draft->version(), 'form_end' => '1'];
    }

    /** @param  ?array  $form  Null là form vừa mở. */
    protected function apply(?array $form = null, string $key = 'pho'): TestResponse
    {
        return $this->post(route('admin.menu-templates.store', $key), $form ?? $this->templateForm($key));
    }

    /** Chạy một lần khi sự kiện xảy ra, để giả lập người khác chen vào đúng lúc đó. */
    protected function interruptAt(string $event, Closure $action, ?Closure $when = null): void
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

    protected function plain(string $sql): string
    {
        return str_replace(['"', '`'], '', $sql);
    }
}
