<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Promise\Utils;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Chạy máy chủ thật: lỗi ghi đè giỏ chỉ lộ ra khi nhiều tiến trình PHP cùng đọc ghi một phiên,
 * kernel giả trong PHPUnit chỉ xử lý lần lượt nên không bắt được.
 */
class CartRaceTest extends TestCase
{
    private const SERVERS = 4;

    private const ADDS = 20;

    private string $dir;

    private array $servers = [];

    private array $urls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/race-'.Str::random(8));
        foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'logs'] as $path) {
            File::makeDirectory($this->dir.'/'.$path, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_concurrent_adds_are_never_lost(): void
    {
        $product = $this->seedDatabase();
        $this->startServers();
        $jar = new CookieJar;
        $client = new Client(['cookies' => $jar, 'http_errors' => false, 'timeout' => 60]);

        $this->assertSame(200, $client->get($this->urls[0].'/robots.txt')->getStatusCode());
        $token = $this->sessionData()['_token'];

        $adds = $others = [];
        for ($i = 0; $i < self::ADDS; $i++) {
            $adds[] = $client->postAsync($this->urls[$i % self::SERVERS].'/gio-hang/them', [
                'headers' => ['Accept' => 'application/json', 'X-CSRF-TOKEN' => $token],
                'form_params' => ['product_id' => $product->id, 'quantity' => 1],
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

    private function seedDatabase(): Product
    {
        touch($this->dir.'/database.sqlite');
        // Ép cả kết nối mặc định: biến DB_CONNECTION xuất sẵn ngoài shell không được kéo việc ghi sang CSDL khác.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->dir.'/database.sqlite',
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);

        return Product::create([
            'category_id' => Category::create(['name' => 'Bánh', 'slug' => 'banh'])->id,
            'name' => 'Bánh flan', 'slug' => 'banh-flan', 'price' => 10000,
            'has_options' => false, 'is_available' => true,
        ]);
    }

    private function startServers(): void
    {
        // Trên Windows, proc_open bỏ biến có giá trị rỗng và máy chủ con sẽ lấy giá trị trong .env.
        // env() của Laravel đổi chuỗi "(empty)" thành rỗng.
        $blank = array_fill_keys([
            'DB_URL',
            'TELEGRAM_BOT_TOKEN', 'TELEGRAM_CHAT_ID',
            'ZALO_BOT_TOKEN', 'ZALO_CHAT_ID',
            'SLACK_BOT_USER_OAUTH_TOKEN', 'LOG_SLACK_WEBHOOK_URL',
        ], '(empty)');
        $env = array_merge(getenv(), $blank, [
            'APP_ENV' => 'local',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            // Trỏ tới tệp không tồn tại để config đã cache của dự án không đè lên các biến bên dưới.
            'APP_CONFIG_CACHE' => $this->dir.'/config.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->dir.'/database.sqlite',
            'SESSION_DRIVER' => 'file',
            'SESSION_ENCRYPT' => 'false',
            'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => 'false',
            'CACHE_STORE' => 'file',
            'LOG_CHANNEL' => 'single',
            'LARAVEL_STORAGE_PATH' => $this->dir,
        ]);
        $router = base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');

        for ($i = 0; $i < self::SERVERS; $i++) {
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            $address = stream_socket_get_name($socket, false);
            fclose($socket);

            $log = ['file', $this->dir."/server-$i.log", 'a'];
            // Thiếu variables_order thì LARAVEL_STORAGE_PATH bị bỏ qua và phiên ghi vào dự án thật.
            $server = proc_open(
                [PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', $address, $router],
                [1 => $log, 2 => $log], $pipes, public_path(), $env
            );
            // Chỉ giữ tiến trình mở được, để tearDown luôn tắt hết các máy còn lại và xóa thư mục tạm.
            $this->assertIsResource($server, "Không chạy được máy chủ thử ở $address");
            $this->servers[] = $server;
            $this->urls[] = 'http://'.$address;
        }

        foreach ($this->urls as $url) {
            $this->waitFor($url.'/favicon.ico');
        }
    }

    /** Tệp tĩnh: trả lời được mà không tạo phiên. */
    private function waitFor(string $url): void
    {
        $deadline = microtime(true) + 10;
        // Máy chủ nhận kết nối mà không trả lời cũng không được treo quá hạn chờ.
        $context = stream_context_create(['http' => ['timeout' => 1]]);
        while (@file_get_contents($url, false, $context) === false) {
            $this->assertLessThan($deadline, microtime(true), "Máy chủ thử không trả lời: $url");
            usleep(50_000);
        }
    }

    private function sessionData(): array
    {
        $files = File::files($this->dir.'/framework/sessions');
        $this->assertCount(1, $files);
        $raw = File::get($files[0]->getPathname());

        return json_decode($raw, true) ?? unserialize($raw);
    }
}
