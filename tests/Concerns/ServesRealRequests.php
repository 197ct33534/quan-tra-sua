<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Chạy một máy chủ PHP thật với cơ sở dữ liệu tạm. Kernel giả của PHPUnit nhận thẳng mảng dữ liệu nên không bao giờ
 * bị cắt theo `max_input_vars` như PHP thật.
 */
trait ServesRealRequests
{
    private string $serverDir;

    private string $serverUrl;

    /** @var resource|null */
    private $server = null;

    /** @param  array<string, string>  $ini */
    protected function startServer(array $ini = []): void
    {
        $this->serverDir = storage_path('framework/testing/may-chu-'.Str::random(8));
        foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'logs'] as $path) {
            File::makeDirectory($this->serverDir.'/'.$path, 0755, true);
        }
        touch($this->serverDir.'/database.sqlite');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->serverDir.'/database.sqlite',
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);

        // env() của Laravel đổi "(empty)" thành rỗng; biến rỗng thật thì Windows bỏ mất và .env sẽ thắng.
        $blank = array_fill_keys(['DB_URL', 'TELEGRAM_BOT_TOKEN', 'TELEGRAM_CHAT_ID', 'ZALO_BOT_TOKEN', 'ZALO_CHAT_ID'], '(empty)');
        $env = array_merge(getenv(), $blank, [
            'APP_ENV' => 'local',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $this->serverDir.'/config.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->serverDir.'/database.sqlite',
            'SESSION_DRIVER' => 'file',
            'SESSION_SECURE_COOKIE' => 'false',
            'CACHE_STORE' => 'file',
            'LOG_CHANNEL' => 'single',
            'LARAVEL_STORAGE_PATH' => $this->serverDir,
        ]);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $log = ['file', $this->serverDir.'/server.log', 'a'];
        $options = ['-d', 'variables_order=EGPCS'];
        foreach ($ini as $key => $value) {
            array_push($options, '-d', "$key=$value");
        }
        $this->server = proc_open(
            [PHP_BINARY, ...$options, '-S', $address, base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            [1 => $log, 2 => $log], $pipes, public_path(), $env,
        );
        $this->assertIsResource($this->server);
        $this->serverUrl = 'http://'.$address;

        $deadline = microtime(true) + 10;
        $context = stream_context_create(['http' => ['timeout' => 1]]);
        while (@file_get_contents($this->serverUrl.'/favicon.ico', false, $context) === false) {
            $this->assertLessThan($deadline, microtime(true), 'Máy chủ thử không trả lời.');
            usleep(50_000);
        }
    }

    protected function stopServer(): void
    {
        if ($this->server) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        DB::purge('sqlite');
        if (isset($this->serverDir)) {
            File::deleteDirectory($this->serverDir);
        }
    }
}
