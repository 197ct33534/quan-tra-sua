<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SessionLockTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Quán đang xử lý thao tác trước của bạn';

    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.block_wait_seconds' => 0]);
        $this->sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $this->sessionId);
    }

    /** Giả làm một yêu cầu khác của cùng khách đang chạy dở. */
    private function holdLock()
    {
        $lock = Cache::store(config('session.block_store'))->lock('session:'.$this->sessionId, 30);
        $this->assertTrue($lock->get());

        return $lock;
    }

    public static function pages(): array
    {
        return [
            'menu' => ['get', '/menu'],
            'giỏ hàng' => ['get', '/gio-hang'],
            'trang đặt hàng' => ['get', '/thanh-toan'],
            'thêm món' => ['post', '/gio-hang/them'],
            'sửa số lượng' => ['post', '/gio-hang/cap-nhat'],
            'ghi chú' => ['post', '/gio-hang/ghi-chu'],
            'xóa món' => ['post', '/gio-hang/xoa'],
            'áp mã' => ['post', '/gio-hang/ma-giam-gia'],
            'gỡ mã' => ['delete', '/gio-hang/ma-giam-gia'],
            'đặt hàng' => ['post', '/thanh-toan'],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_page_waits_for_the_session(string $method, string $uri): void
    {
        $this->holdLock();

        // Phiên chưa mở nên link "Thử lại" không dựa vào trang trước: GET quay lại chính nó, còn lại về giỏ.
        $this->{$method}($uri)->assertStatus(409)->assertSee(self::MESSAGE)
            ->assertSee('href="'.url($method === 'get' ? $uri : '/gio-hang').'"', false);
    }

    public function test_failed_post_links_back_to_its_own_page(): void
    {
        $this->holdLock();

        $this->put('/admin/orders/1', [], ['referer' => url('/admin/orders/1')])->assertStatus(409)
            ->assertSee('href="'.url('/admin/orders/1').'"', false);
        $this->put('/admin/orders/1', [], ['referer' => 'https://example.org/'])->assertStatus(409)
            ->assertSee('href="'.url('/gio-hang').'"', false);
    }

    public function test_lock_timeout_is_json_for_quick_add(): void
    {
        $this->holdLock();

        $this->withCredentials()->postJson('/gio-hang/them', ['product_id' => 1, 'quantity' => 1])
            ->assertStatus(409)->assertJsonStructure(['message']);
    }

    public function test_theme_check_does_not_wait(): void
    {
        $this->holdLock();

        $this->get('/giao-dien/hien-tai')->assertOk();
    }

    public function test_released_lock_lets_the_request_through(): void
    {
        $this->holdLock()->release();

        $this->get('/menu')->assertOk();
    }
}
