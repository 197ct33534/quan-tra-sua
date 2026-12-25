<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Promise\Utils;
use Tests\Concerns\PostsCartForms;
use Tests\Concerns\RunsRealServer;
use Tests\TestCase;

/** Lỗi ghi đè giỏ chỉ lộ ra khi nhiều tiến trình PHP cùng đọc ghi một phiên. */
class CartRaceTest extends TestCase
{
    use PostsCartForms, RunsRealServer;

    private const SERVERS = 4;

    private const ADDS = 20;

    public function test_concurrent_adds_are_never_lost(): void
    {
        $this->migrateServerDatabase();
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Bánh', 'slug' => 'banh'])->id,
            'name' => 'Bánh flan', 'slug' => 'banh-flan', 'price' => 10000, 'is_available' => true,
        ]);
        $form = $this->quickForm($product);
        $this->startServers(self::SERVERS);
        $jar = new CookieJar;
        $client = new Client(['cookies' => $jar, 'http_errors' => false, 'timeout' => 60]);

        $this->assertSame(200, $client->get($this->urls[0].'/robots.txt')->getStatusCode());
        $token = $this->sessionData()['_token'];

        $adds = $others = [];
        for ($i = 0; $i < self::ADDS; $i++) {
            $adds[] = $client->postAsync($this->urls[$i % self::SERVERS].'/gio-hang/them', [
                'headers' => ['Accept' => 'application/json', 'X-CSRF-TOKEN' => $token],
                'form_params' => $form,
            ]);
            // Trang không đụng tới giỏ vẫn ghi lại cả phiên, nên cũng phải xếp hàng.
            $others[] = $client->getAsync($this->urls[($i + 1) % self::SERVERS].'/robots.txt');
        }
        $responses = Utils::unwrap([...$adds, ...$others]);
        $addStatuses = array_map(fn ($r) => $r->getStatusCode(), array_slice($responses, 0, self::ADDS));
        $cart = $this->sessionData()['cart'] ?? [];

        $this->assertSame(array_fill(0, self::ADDS, 200), $addStatuses);
        $this->assertSame(self::ADDS, array_sum(array_column($cart, 'quantity')));
    }
}
