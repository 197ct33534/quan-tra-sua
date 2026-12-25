<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Tests\Concerns\RunsRealServer;
use Tests\TestCase;

/** PHP cắt phần đuôi của form dài hơn max_input_vars mà không báo gì. */
class LongItemFormTest extends TestCase
{
    use RunsRealServer;

    public function test_a_form_cut_short_by_php_never_reaches_the_cart(): void
    {
        $this->migrateServerDatabase();
        $product = Category::create(['name' => 'Bánh', 'slug' => 'banh'])->products()
            ->create(['name' => 'Bánh kem', 'slug' => 'banh-kem', 'price' => 200000, 'is_available' => true]);
        $options = [];
        for ($i = 1; $i <= 10; $i++) {
            $group = OptionGroup::create(['name' => "Nhóm $i", 'is_multiple' => true]);
            $product->optionGroups()->attach($group, ['sort_order' => $i]);
            for ($n = 1; $n <= 100; $n++) {
                $options[$group->id][] = $group->options()->create(['name' => "Lựa chọn $i.$n", 'price' => 1000])->id;
            }
        }
        $this->startServers(ini: ['max_input_vars' => '1000', 'display_errors' => '0', 'display_startup_errors' => '0']);
        $client = new Client(['cookies' => new CookieJar, 'http_errors' => false, 'timeout' => 60, 'allow_redirects' => false]);
        $client->get($this->urls[0].'/robots.txt');
        $headers = ['X-CSRF-TOKEN' => $this->sessionData()['_token']];
        // Số lượng đứng trước các lựa chọn để vẫn tới nơi: chỉ còn form_end cho biết form bị cắt.
        $post = fn (array $options) => $client->post($this->urls[0].'/gio-hang/them', ['headers' => $headers]
            + ['form_params' => ['product_id' => $product->id, 'quantity' => 1, 'options' => $options, 'form_end' => 1]]);

        $this->assertSame(302, $post($options)->getStatusCode());
        $session = $this->sessionData();
        $this->assertSame('Trang chưa gửi đủ lựa chọn. Bạn tải lại trang rồi chọn lại giúp quán nhé.', $session['error'] ?? null);
        $this->assertArrayNotHasKey('cart', $session);
        $this->assertArrayNotHasKey('_old_input', $session);

        // Vừa đủ giới hạn thì nhận trọn: 900 lựa chọn, 200.000 + 900.000đ.
        array_pop($options);
        $this->assertSame(302, $post($options)->getStatusCode());
        $row = array_values($this->sessionData()['cart'])[0];
        $this->assertCount(900, $row['options']);
        $this->assertSame(1100000, $row['line_total']);
    }
}
