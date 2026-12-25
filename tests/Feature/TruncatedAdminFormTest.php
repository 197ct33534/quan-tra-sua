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

/** Gửi form quá dài tới PHP thật: phần đuôi bị `max_input_vars` cắt mất, lựa chọn và món đang gắn không được mất theo. */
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
        if (! is_file(public_path('build/manifest.json'))) {
            $this->markTestSkipped('Trang thật cần tệp giao diện. Chạy npm run build trước.');
        }
        $this->startServer(['max_input_vars' => '1000']);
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

    private function assertRefused(string $page, $response, array $pairs): void
    {
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith($page, $response->getHeaderLine('Location'));
        $html = $this->page($page);
        $this->assertStringContainsString(self::TRUNCATED, $html);
        $this->assertSame($pairs, $this->formPairs($html));
    }

    /** @return array{OptionGroup, Product} */
    private function seedLongForms(): array
    {
        User::factory()->create(['email' => 'chu@quan.test', 'password' => bcrypt('mat-khau-thu'), 'role' => 'admin']);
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
