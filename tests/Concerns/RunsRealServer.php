<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Chạy máy chủ PHP thật với cơ sở dữ liệu và thư mục storage riêng.
 * Dùng cho những gì kernel giả trong PHPUnit không có: nhiều tiến trình cùng lúc, giới hạn của php.ini.
 */
trait RunsRealServer
{
    private string $dir;

    private array $servers = [];

    private array $urls = [];

    protected function setUpRunsRealServer(): void
    {
        $this->dir = storage_path('framework/testing/server-'.Str::random(8));
        foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'logs'] as $path) {
            File::makeDirectory($this->dir.'/'.$path, 0755, true);
        }
    }

    protected function tearDownRunsRealServer(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
    }

    private function migrateServerDatabase(): void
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
    }

    /** @param  array<string, string>  $ini  Giá trị php.ini riêng của máy chủ. */
    private function startServers(int $count = 1, array $ini = []): void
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
        // Thiếu variables_order thì LARAVEL_STORAGE_PATH bị bỏ qua và phiên ghi vào dự án thật.
        $flags = [];
        foreach (['variables_order' => 'EGPCS'] + $ini as $key => $value) {
            array_push($flags, '-d', "$key=$value");
        }

        for ($i = 0; $i < $count; $i++) {
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            $address = stream_socket_get_name($socket, false);
            fclose($socket);

            $log = ['file', $this->dir."/server-$i.log", 'a'];
            $server = proc_open([PHP_BINARY, ...$flags, '-S', $address, $router], [1 => $log, 2 => $log], $pipes, public_path(), $env);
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
