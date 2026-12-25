<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackWrites;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

/** deploy.sh giành khóa độc quyền trên tệp này trước khi sao lưu, nên khóa phải được giữ suốt lúc xử lý. */
class WriteTrackingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::match(['get', 'post', 'put', 'delete'], '/thu-khoa', fn () => $this->deployCanStart() ? 'trống' : 'bận');
        Route::post('/thu-loi', fn () => throw new RuntimeException('hỏng'));
    }

    private function deployCanStart(): bool
    {
        $file = fopen(TrackWrites::path(), 'c');
        $free = flock($file, LOCK_EX | LOCK_NB);
        fclose($file);

        return $free;
    }

    public function test_backup_waits_while_a_write_is_running(): void
    {
        foreach (['post', 'put', 'delete'] as $method) {
            $this->{$method}('/thu-khoa')->assertOk()->assertSee('bận');
            $this->assertTrue($this->deployCanStart());
        }
    }

    public function test_pages_that_only_read_do_not_delay_the_backup(): void
    {
        $this->get('/thu-khoa')->assertOk()->assertSee('trống');
    }

    public function test_failed_write_releases_the_lock(): void
    {
        $this->post('/thu-loi')->assertStatus(500);
        $this->assertTrue($this->deployCanStart());
    }

    public function test_write_is_refused_when_the_lock_cannot_be_taken(): void
    {
        Exceptions::fake();
        $reached = false;
        Route::get('/thu-xem', fn () => 'xem');
        Route::post('/thu-ghi', function () use (&$reached) {
            $reached = true;
        });
        $this->app->useStoragePath(storage_path('khong-co-thu-muc-nay'));

        $this->post('/thu-ghi')->assertStatus(503)->assertHeader('Retry-After')->assertSee('Quán chưa nhận được thao tác này');
        $this->postJson('/thu-ghi')->assertStatus(503)->assertJsonPath('message', fn ($message) => str_contains($message, 'thử lại'));
        $this->assertFalse($reached);
        Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'dang-ghi.lock'));

        // Trang chỉ xem vẫn mở được.
        $this->get('/thu-xem')->assertOk();
    }

    public function test_two_writes_do_not_wait_for_each_other(): void
    {
        $other = fopen(TrackWrites::path(), 'c');
        flock($other, LOCK_SH);
        $this->post('/thu-khoa')->assertOk();
        fclose($other);
    }

    public function test_lock_is_taken_before_the_maintenance_check(): void
    {
        // Ngược lại thì một đơn qua bước kiểm tra bảo trì, chưa kịp giữ khóa, sẽ lọt sau bản sao lưu.
        $order = array_flip(array_values(app(Kernel::class)->getGlobalMiddleware()));
        $this->assertLessThan($order[PreventRequestsDuringMaintenance::class], $order[TrackWrites::class]);
    }
}
