<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ReadsForms;
use Tests\Concerns\ServesRealRequests;
use Tests\TestCase;

/** Gửi form quá dài tới PHP thật: phần đuôi bị `max_input_vars` cắt mất, không được mất hay đổi gì theo. */
class TruncatedAdminFormTest extends TestCase
{
    use ReadsForms, ServesRealRequests;

    private const TRUNCATED = 'Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.';

    private Client $client;

    protected function tearDown(): void
    {
        $this->stopServer();
        parent::tearDown();
    }

    public function test_real_php_truncation_never_removes_options_or_products(): void
    {
        $this->startShop();
        [$group, $product] = $this->seedLongForms();
        $this->login();
        $before = $this->counts();

        // Form nhóm: phần bị cắt là danh sách món đang gắn.
        $page = "/admin/option-groups/$group->id/edit";
        $pairs = $this->formPairs($this->page($page));
        $this->assertGreaterThan(1000, count($pairs));
        $this->assertRefused($page, $this->client->post("/admin/option-groups/$group->id", [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => implode('&', array_map(fn ($pair) => urlencode($pair[0]).'='.urlencode($pair[1]), $pairs)),
        ]), $pairs);
        $this->assertSame($before, $this->counts());

        // Form món gửi multipart vì có ô ảnh; phần bị cắt là lựa chọn của nhóm riêng.
        $page = "/admin/products/$product->id/edit";
        $pairs = $this->formPairs($this->page($page));
        $this->assertGreaterThan(1000, count($pairs));
        $this->assertRefused($page, $this->client->post("/admin/products/$product->id", [
            'multipart' => array_map(fn ($pair) => ['name' => $pair[0], 'contents' => $pair[1]], $pairs),
        ]), $pairs);
        $this->assertSame($before, $this->counts());
    }

    public function test_real_php_truncation_never_switches_part_of_a_long_list(): void
    {
        $this->startShop();
        $this->seedLongList();
        $this->login();
        $page = route('admin.own-options.show', ['nhom' => 'Size', 'lua_chon' => 'Lớn (L)'], false);
        $pairs = $this->formPairs($this->page($page));
        $this->assertGreaterThan(1000, count($pairs));

        // Trình duyệt gửi nút được bấm đúng chỗ của nó trên trang: ngay sau ô chọn cuối cùng.
        $last = array_key_last(array_filter($pairs, fn ($pair) => $pair[0] === 'ids[]'));
        $body = [...array_slice($pairs, 0, $last + 1), ['available', '0'], ...array_slice($pairs, $last + 1)];
        $this->assertRefused($page, $this->client->post('/admin/own-options', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => implode('&', array_map(fn ($pair) => urlencode($pair[0]).'='.urlencode($pair[1]), $body)),
        ]), $pairs);
        $this->assertSame(0, Option::where('is_available', false)->count());
    }

    private function assertRefused(string $page, $response, array $pairs): void
    {
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith($page, $response->getHeaderLine('Location'));
        $html = $this->page($page);
        $this->assertStringContainsString(self::TRUNCATED, $html);
        $this->assertSame($pairs, $this->formPairs($html));
    }

    private function startShop(): void
    {
        if (! is_file(public_path('build/manifest.json'))) {
            $this->markTestSkipped('Trang thật cần tệp giao diện. Chạy npm run build trước.');
        }
        $this->startServer(['max_input_vars' => '1000']);
        User::factory()->create(['email' => 'chu@quan.test', 'password' => bcrypt('mat-khau-thu'), 'role' => 'admin']);
    }

    /** Một danh mục nên trang chọn sẵn mọi món. */
    private function seedLongList(): void
    {
        $category = Category::create(['name' => 'Trà', 'slug' => 'tra']);
        Product::insert(array_map(fn (int $i) => ['name' => "Trà $i", 'slug' => "tra-$i", 'price' => 1000, 'category_id' => $category->id], range(1, 1100)));
        OptionGroup::insert(Product::pluck('id')->map(fn (int $id) => ['name' => 'Size', 'product_id' => $id])->all());
        $groups = OptionGroup::pluck('product_id', 'id');
        Option::insert($groups->keys()->map(fn (int $id) => ['option_group_id' => $id, 'name' => 'Lớn (L)'])->all());
        DB::table('option_group_product')->insert($groups->map(fn (int $product, int $id) => ['product_id' => $product, 'option_group_id' => $id])->values()->all());
    }

    /** @return array{OptionGroup, Product} */
    private function seedLongForms(): array
    {
        $category = Category::create(['name' => 'Bánh', 'slug' => 'banh']);
        $row = fn (int $i) => ['name' => "Món $i", 'slug' => "mon-$i", 'price' => 1000, 'category_id' => $category->id];
        Product::insert(array_map($row, range(1, 600)));
        $group = OptionGroup::create(['name' => 'Topping', 'is_multiple' => true]);
        $product = Product::first();
        $own = array_map(fn ($i) => OptionGroup::create(['name' => "Riêng $i", 'product_id' => $product->id]), [1, 2, 3]);
        foreach ([$group, ...$own] as $target) {
            Option::insert(array_map(fn ($i) => ['option_group_id' => $target->id, 'name' => "Loại $i", 'sort_order' => $i], range(1, 100)));
        }
        $group->products()->attach(Product::pluck('id')->all());
        $product->optionGroups()->attach(array_column($own, 'id'));

        return [$group, $product];
    }

    private function login(): void
    {
        $this->client = new Client(['base_uri' => $this->serverUrl, 'cookies' => new CookieJar, 'http_errors' => false, 'allow_redirects' => false, 'timeout' => 60]);
        preg_match('/name="_token" value="([^"]+)"/', $this->page('/dang-nhap'), $token);
        $response = $this->client->post('/dang-nhap', ['form_params' => ['_token' => $token[1], 'email' => 'chu@quan.test', 'password' => 'mat-khau-thu']]);
        $this->assertSame(302, $response->getStatusCode());
    }

    private function page(string $path): string
    {
        $response = $this->client->get($path);
        $this->assertSame(200, $response->getStatusCode(), $path);

        return (string) $response->getBody();
    }

    private function counts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['option_groups', 'options', 'option_group_product', 'products']);
    }
}
