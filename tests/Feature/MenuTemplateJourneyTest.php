<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReadsForms;
use Tests\TestCase;

/**
 * Lời hứa của bộ mẫu: quán trống tạo được thực đơn rồi nhận đơn đầu tiên. Mọi form và đường dẫn lấy từ HTML máy chủ
 * trả về; kết quả mong đợi tính thẳng từ config, không gọi lại các hàm dựng chữ và tính giá đang được thử.
 */
class MenuTemplateJourneyTest extends TestCase
{
    use ReadsForms, RefreshDatabase;

    private const PAGE_FORM = '//form[.//input[@name="form_end"]]';

    private const TABLES = ['categories', 'products', 'option_groups', 'options', 'option_group_product'];

    private string $lastHtml;

    private ?User $owner = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public static function templates(): array
    {
        $keys = array_map(fn (string $file) => basename($file, '.php'), glob(__DIR__.'/../../config/menu_templates/*.php'));

        return array_combine($keys, array_map(fn (string $key) => [$key], $keys));
    }

    #[DataProvider('templates')]
    public function test_a_new_shop_takes_its_first_order_with_quick_add(string $key): void
    {
        $expected = $this->expected($key);
        $this->createMenu($key);

        $this->asGuest();
        $menu = $this->menu();
        $this->assertEqualsCanonicalizing(array_keys($expected), $this->texts($menu, '//article//h3'));

        $total = 0;
        foreach ($expected as $name => $item) {
            $card = $this->card($name);
            // Chữ đầu của ô giá; dòng nhỏ bên dưới ghi mặc định đã tính.
            $shown = $this->texts($menu, "$card//p[contains(@class, 'money')]/text()[1]");
            $this->assertSame([$this->vnd($item['price'])], $shown, $name);
            $total += $item['price'];

            $form = "$card//form[@data-quick-add]";
            $this->assertSame(1, $menu->query($form)->length, "$name không thêm nhanh được.");
            $this->post($menu->evaluate("string($form/@action)"), $this->formFields($this->lastHtml, $form))
                ->assertRedirect(route('cart.index'))->assertSessionHas('success')->assertSessionMissing('error');
        }

        $this->assertOrder($this->checkOut($total), $expected, $total);
    }

    #[DataProvider('templates')]
    public function test_choices_other_than_the_defaults_are_charged_and_printed(string $key): void
    {
        $expected = $this->expected($key, last: true);
        $this->createMenu($key);
        $this->asGuest();
        $menu = $this->menu();

        $total = 0;
        foreach ($expected as $name => $item) {
            $url = $menu->evaluate("string({$this->card($name)}//a[contains(@href, '/san-pham/')]/@href)");
            $html = $this->get($url)->assertOk()->getContent();
            $page = $this->dom($html);
            $fields = $this->formFields($html, '//form[@id="product-form"]');

            $picked = [];
            foreach ($page->query('//form[@id="product-form"]//fieldset[@data-group]') as $group) {
                $multiple = $group->hasAttribute('data-multiple');
                $inputs = iterator_to_array($page->query('.//input[@data-name]', $group));
                $chosen = $multiple
                    ? array_slice($inputs, 0, (int) $group->getAttribute('data-max') ?: null)
                    : [end($inputs)];
                $ids = array_map(fn ($input) => $input->getAttribute('value'), $chosen);
                preg_match('/^options\[(\d+)\]/', $inputs[0]->getAttribute('name'), $id);
                $fields['options'][$id[1]] = $multiple ? $ids : $ids[0];
                array_push($picked, ...array_map(fn ($input) => $input->getAttribute('data-name'), $chosen));
            }
            $this->assertSame($item['picked'], $picked, $name);
            $total += $item['price'];

            $this->post($page->evaluate('string(//form[@id="product-form"]/@action)'), $fields)
                ->assertRedirect(route('cart.index'))->assertSessionHas('success')->assertSessionMissing('error');
        }

        $this->assertOrder($this->checkOut($total), $expected, $total);
    }

    #[DataProvider('templates')]
    public function test_applying_a_template_again_creates_nothing(string $key): void
    {
        $this->createMenu($key);
        $before = $this->rows();

        [$html, $action] = $this->preview($key);
        $page = $this->dom($html);
        $results = $this->texts($page, '//*[@data-result]');
        $this->assertSame(array_fill(0, count($this->expected($key)), 'Quán đã có món này'), $results);
        $this->assertSame(0, $page->query('//input[starts-with(@name, "products[")]')->length);

        $this->post($action, $this->formFields($html))->assertSessionHasErrors(['products' => 'Bạn chưa chọn món nào.']);
        $this->assertSame($before, $this->rows());
    }

    /** @return array<string, array{string, string, list<string>}> Hai mẫu và tên các nhóm dùng chung mà cả hai cùng dùng. */
    public static function pairs(): array
    {
        return [
            'trà sữa rồi cà phê' => ['tra-sua', 'ca-phe', ['Đường']],
            'phở rồi bánh mì' => ['pho-bun', 'banh-mi', []],
            'trà sữa rồi pizza' => ['tra-sua', 'pizza', []],
        ];
    }

    #[DataProvider('pairs')]
    public function test_a_second_template_leaves_the_first_one_alone(string $first, string $second, array $common): void
    {
        $this->createMenu($first);
        $before = $this->rows();

        $this->createMenu($second);

        foreach ($this->rows() as $table => $rows) {
            $this->assertSame([], array_diff($before[$table], $rows), "Dữ liệu cũ của bảng $table đã đổi.");
        }
        $this->assertSame(count($this->expected($first)) + count($this->expected($second)), Product::count());

        $shared = fn (string $key) => DB::table('option_group_product as link')
            ->join('option_groups', 'option_groups.id', '=', 'link.option_group_id')
            ->join('products', 'products.id', '=', 'link.product_id')
            ->whereNull('option_groups.product_id')->whereIn('products.name', array_keys($this->expected($key)))
            ->distinct()->pluck('option_groups.name', 'option_groups.id')->all();
        $this->assertSame($common, array_values(array_intersect_key($shared($first), $shared($second))));
        if ($second === 'pizza') {
            $this->assertContains('Topping', $shared($first));
            $this->assertContains('Topping pizza', $shared($second));
        }
    }

    public function test_without_selling_now_customers_see_the_menu_only_after_the_button(): void
    {
        $expected = $this->expected('pho-bun');
        $this->createMenu('pho-bun', open: false);
        $categories = array_column(config('menu_templates.pho-bun.categories'), 'name');

        $this->asGuest();
        $menu = $this->menu();
        $this->assertSame([], $this->texts($menu, '//article//h3'));
        $this->assertSame(['Tất cả'], $this->texts($menu, '//nav[@data-tabs]/a'));

        $this->asOwner();
        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();
        $form = '//form[@action="'.route('admin.menu-templates.open').'"]';
        $panel = $this->dom($html);
        $this->assertSame(['Bật bán '.count($expected).' món'], $this->texts($panel, "$form//button[not(@name)]"));
        $this->post(route('admin.menu-templates.open'), $this->formFields($html, $form))->assertSessionHas('success');

        $this->asGuest();
        $menu = $this->menu();
        $this->assertEqualsCanonicalizing(array_keys($expected), $this->texts($menu, '//article//h3'));
        $this->assertEqualsCanonicalizing(['Tất cả', ...$categories], $this->texts($menu, '//nav[@data-tabs]/a'));
    }

    private function asOwner(): void
    {
        $this->flushSession();
        $this->actingAs($this->owner ??= User::factory()->create(['role' => 'admin']));
    }

    private function asGuest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->assertGuest();
    }

    /** @return array{string, string} HTML trang xem trước và địa chỉ form của nó gửi tới. */
    private function preview(string $key): array
    {
        $this->asOwner();
        $html = $this->get(route('admin.menu-templates.show', $key))->assertOk()->getContent();

        return [$html, $this->dom($html)->evaluate('string('.self::PAGE_FORM.'/@action)')];
    }

    /** Gửi form xem trước đúng như vừa mở, chỉ bật thêm "Bán ngay" khi `$open`. */
    private function createMenu(string $key, bool $open = true): void
    {
        [$html, $action] = $this->preview($key);
        $fields = $this->formFields($html);
        if ($open) {
            $this->assertSame(1, $this->dom($html)->query(self::PAGE_FORM.'//input[@type="checkbox"][@name="open"][@value="1"]')->length);
            $fields['open'] = '1';
        }

        $this->post($action, $fields)->assertSessionHasNoErrors()->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success')->assertSessionMissing('error')->assertSessionMissing('warning');
    }

    /**
     * Mỗi món khách phải thấy gì, tính từ config. Mặc định: nhóm chọn một lấy lựa chọn chọn sẵn, nhóm chọn nhiều bỏ trống.
     * `$last`: nhóm chọn một lấy lựa chọn cuối, nhóm chọn nhiều lấy nhiều nhất có thể.
     *
     * @return array<string, array{price: int, picked: list<string>, customer: string, print: string, bill: list<string>}>
     */
    private function expected(string $key, bool $last = false): array
    {
        $template = config("menu_templates.$key");
        $items = [];
        foreach ($template['categories'] as $category) {
            foreach ($category['products'] as $product) {
                $price = $product['price'];
                $picked = $customer = $print = $singles = $extras = [];
                foreach ($product['groups'] as $g) {
                    $group = is_string($template['groups'][$g]) ? config("option_presets.{$template['groups'][$g]}") : $template['groups'][$g];
                    $options = $group['options'];
                    $chosen = match (true) {
                        $group['is_multiple'] => $last ? array_slice($options, 0, $group['max_select']) : [],
                        $last => [$options[count($options) - 1]],
                        default => array_values(array_filter($options, fn (array $option) => $option['is_default'])),
                    };
                    if (! $chosen) {
                        continue;
                    }
                    $names = array_column($chosen, 'name');
                    $labels = array_map(fn (array $option) => $option['label'] ?: $option['name'], $chosen);
                    $price += array_sum(array_column($chosen, 'price'));
                    array_push($picked, ...$names);
                    if ($group['is_multiple']) {
                        $customer[] = $group['name'].': '.implode(', ', $names);
                        $print[] = $group['name'].' '.implode(', ', $labels);
                        array_push($extras, ...array_map(fn (string $name) => "+ $name", $names));
                    } else {
                        $text = mb_stripos($names[0], $group['name']) !== false ? $names[0] : "{$group['name']}: {$names[0]}";
                        $customer[] = $singles[] = $text;
                        $print[] = $labels[0];
                    }
                }
                $items[$product['name']] = [
                    'price' => $price, 'picked' => $picked,
                    'customer' => implode(' | ', $customer), 'print' => implode(' | ', $print),
                    'bill' => [...($singles ? [implode(' | ', $singles)] : []), ...$extras],
                ];
            }
        }

        return $items;
    }

    /** Trang đặt hàng, chọn nhận tại quán và tiền mặt, điền tên và số, rồi gửi đúng form của trang. */
    private function checkOut(int $total): Order
    {
        $html = $this->get(route('checkout.index'))->assertOk()->getContent();
        $page = $this->dom($html);
        $form = '//form[@id="checkout-form"]';
        foreach (['fulfillment' => 'takeaway', 'payment_method' => 'cod'] as $name => $value) {
            $this->assertSame(1, $page->query("$form//input[@name='$name'][@value='$value'][not(@disabled)]")->length, $value);
        }
        $this->assertStringContainsString('Nhận tại quán: '.$this->vnd($total), $this->texts($page, '//*[@id="both-totals"]')[0]);

        $fields = ['fulfillment' => 'takeaway', 'payment_method' => 'cod', 'customer_name' => 'An', 'phone' => '0900123456']
            + $this->formFields($html, $form);
        $this->post($page->evaluate("string($form/@action)"), $fields)
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect(route('checkout.success'));

        return Order::with('items')->sole();
    }

    /** Đơn đúng tiền, và từng nơi đọc đơn ghi đúng chữ của từng món. */
    private function assertOrder(Order $order, array $expected, int $total): void
    {
        $this->assertSame([$total, $total, 0], [$order->total, $order->subtotal, $order->shipping_fee]);
        $this->assertEqualsCanonicalizing(array_keys($expected), $order->items->pluck('product_name')->all());
        foreach ($order->items as $item) {
            $want = $expected[$item->product_name];
            $this->assertSame([1, $want['price']], [$item->quantity, $item->line_total], $item->product_name);
            $this->assertSame($want['customer'], OrderItem::customerLine($item), $item->product_name);
        }

        // Khách: trang đơn vừa đặt.
        $placed = $this->read(route('checkout.success'));
        foreach ($expected as $name => $item) {
            $this->assertStringContainsString($item['customer'], $this->one($placed, "//li[.//h3[normalize-space()='$name']]"), $name);
        }

        $this->flushSession();
        $this->actingAs(User::factory()->create(['role' => 'staff']));

        $labels = $this->read(route('admin.orders.labels', $order));
        $this->assertSame(count($expected), $labels->query('//article[@data-cup]')->length);
        $bill = $this->read(route('admin.orders.print', $order));
        $detail = $this->read(route('admin.orders.show', $order));
        foreach ($expected as $name => $item) {
            $label = "//article[h1[normalize-space()='$name']]";
            $this->assertSame(1, $labels->query($label)->length, $name);
            $this->assertSame($item['print'] === '' ? [] : [$item['print']], $this->texts($labels, "$label/p[@data-part='options']"), $name);

            // Giữa tên món và dòng số lượng là các dòng lựa chọn.
            $this->assertSame($item['bill'], $this->texts($bill, "//div[@class='item'][div[1][normalize-space()='$name']]/div[position() > 1 and not(@class)]"), $name);

            $line = $this->texts($detail, "//li/div[p[1][normalize-space()='1 × $name']]/p[position() > 1]");
            $this->assertSame($item['customer'] === '' ? [] : [$item['customer']], $line, $name);
        }
    }

    private function menu(): DOMXPath
    {
        return $this->read(route('menu'));
    }

    private function card(string $name): string
    {
        return "//article[.//h3[normalize-space()='$name']]";
    }

    private function read(string $url): DOMXPath
    {
        return $this->dom($this->lastHtml = $this->get($url)->assertOk()->getContent());
    }

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    /** @return list<string> */
    private function texts(DOMXPath $page, string $query): array
    {
        return array_map(fn ($node) => trim(preg_replace('/\s+/u', ' ', $node->textContent)), iterator_to_array($page->query($query), false));
    }

    private function one(DOMXPath $page, string $query): string
    {
        $texts = $this->texts($page, $query);
        $this->assertCount(1, $texts, $query);

        return $texts[0];
    }

    private function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    /** @return array<string, list<string>> Mỗi dòng viết thành một chuỗi, để so từng giá trị. */
    private function rows(): array
    {
        return array_combine(self::TABLES, array_map(
            fn (string $table) => DB::table($table)->get()->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->all(),
            self::TABLES,
        ));
    }
}
