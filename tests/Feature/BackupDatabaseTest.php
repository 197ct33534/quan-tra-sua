<?php

namespace Tests\Feature;

use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class BackupDatabaseTest extends TestCase
{
    private const PASSWORD = 'a b#"c\d';

    private string $root;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/sao-luu-'.bin2hex(random_bytes(6)));
        $this->dir = $this->root.'/ban sao';
        File::makeDirectory($this->root, 0755, true);
    }

    protected function tearDown(): void
    {
        DB::purge('quan');
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** @return array{int, string} */
    private function backup(): array
    {
        return [Artisan::call('shop:backup', ['dir' => $this->dir]), trim(Artisan::output())];
    }

    private function lastLine(string $output): string
    {
        return trim((string) last(explode("\n", $output)));
    }

    private function sqlite(): void
    {
        File::put($this->root.'/quan.sqlite', '');
        config(['database.default' => 'quan', 'database.connections.quan' => [
            'driver' => 'sqlite', 'database' => $this->root.'/quan.sqlite', 'prefix' => '',
        ]]);
    }

    /** Kết nối khai báo là MySQL nhưng chạy trên SQLite, để test không cần máy chủ MySQL. */
    private function mysql(bool $withTable = true): void
    {
        DB::extend('quan', fn (array $config) => new SQLiteConnection(new PDO('sqlite::memory:'), $config['database'], '', $config));
        config(['database.default' => 'quan', 'database.connections.quan' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3307', 'unix_socket' => '',
            'database' => 'tra_sua_shop', 'username' => 'trasua', 'password' => self::PASSWORD,
        ]]);
        if ($withTable) {
            Schema::create('orders', fn ($table) => $table->id());
        }
    }

    private function argument(array $command, string $option): string
    {
        foreach ($command as $part) {
            if (str_starts_with($part, "--{$option}=")) {
                return substr($part, strlen($option) + 3);
            }
        }
        $this->fail("Thiếu --{$option}");
    }

    /** Đọc một giá trị trong tệp cấu hình theo quy tắc nháy kép và "\" của MySQL. */
    private function option(string $contents, string $name): string
    {
        $this->assertSame(1, preg_match('/^'.$name.'="((?:[^"\\\\]|\\\\.)*)"$/m', $contents, $match), $contents);

        return strtr($match[1], ['\\\\' => '\\', '\\"' => '"', '\\s' => ' ']);
    }

    private function assertPrivate(string $path, int $mode): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            clearstatcache();
            $this->assertSame($mode, fileperms($path) & 0777, $path);
        }
    }

    public function test_sqlite_backup_opens_and_has_the_same_rows(): void
    {
        $this->sqlite();
        Schema::create('orders', function ($table) {
            $table->id();
            $table->string('customer_name');
        });
        DB::table('orders')->insert([['customer_name' => 'An'], ['customer_name' => 'Bình 🧋'], ['customer_name' => 'Chi']]);

        [$code, $output] = $this->backup();

        $this->assertSame(0, $code, $output);
        $file = $this->lastLine($output);
        $this->assertSame(realpath($file), $file);
        $this->assertMatchesRegularExpression('/^quan-\d{8}-\d{6}\.sqlite$/', basename($file));
        $this->assertCount(1, File::files($this->dir));
        $this->assertPrivate($this->dir, 0700);
        $this->assertPrivate($file, 0600);

        $copy = new PDO('sqlite:'.$file);
        $this->assertSame(['An', 'Bình 🧋', 'Chi'], $copy->query('select customer_name from orders order by id')->fetchAll(PDO::FETCH_COLUMN));
        $copy = null;
    }

    /** @return array<string, array{array<string, string>, array<string, string>, list<string>}> */
    public static function connections(): array
    {
        return [
            'qua socket' => [['unix_socket' => '/run/mysqld/quan.sock'], ['socket' => '/run/mysqld/quan.sock', 'protocol' => 'SOCKET'], ['host', 'port']],
            'qua cổng' => [['host' => '127.0.0.1', 'port' => '3307'], ['host' => '127.0.0.1', 'port' => '3307', 'protocol' => 'TCP'], ['socket']],
            // PHP và mysqldump đều hiểu localhost là socket mặc định, không ép cách nối.
            'localhost' => [['host' => 'localhost', 'port' => '3306'], ['host' => 'localhost'], ['socket', 'protocol']],
        ];
    }

    /** Laravel ưu tiên socket còn mysqldump ưu tiên host, nên ghi cả hai thì có thể sao lưu nhầm máy chủ mà vẫn báo thành công. */
    #[DataProvider('connections')]
    public function test_dump_connects_the_same_way_as_the_site(array $config, array $expected, array $absent): void
    {
        $this->mysql();
        config(['database.connections.quan' => $config + config('database.connections.quan')]);
        DB::purge('quan');
        Schema::create('orders', fn ($table) => $table->id());
        $contents = null;
        Process::fake(function ($process) use (&$contents) {
            $contents = File::get($this->argument($process->command, 'defaults-extra-file'));

            return Process::result(errorOutput: 'dừng', exitCode: 2);
        });
        $this->backup();

        $this->assertNotNull($contents);
        foreach ($expected as $name => $value) {
            $this->assertSame($value, $this->option($contents, $name));
        }
        foreach ($absent as $name) {
            $this->assertDoesNotMatchRegularExpression("/^$name=/m", $contents);
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_mysql_password_never_reaches_the_command_line(bool $succeeds): void
    {
        $this->mysql();
        $configFile = null;
        $checked = false; // Lệnh bắt mọi lỗi, kể cả assertion sai trong closure dưới.
        // Dài hơn một lần đọc, để dòng kết thúc không nằm trong khối đầu tiên.
        $dump = str_repeat("INSERT INTO `orders` VALUES (1);\n", 60000)."-- Dump completed on 2026-12-25 10:00:00\n";
        Process::fake(function ($process) use (&$configFile, &$checked, $succeeds, $dump) {
            $this->assertSame('mysqldump', $process->command[0]);
            $this->assertStringStartsWith('--defaults-extra-file=', $process->command[1]);
            $this->assertStringNotContainsString(self::PASSWORD, implode("\n", $process->command));
            $this->assertStringNotContainsString(self::PASSWORD, implode("\n", array_map('strval', $process->environment)));
            $this->assertSame('tra_sua_shop', last($process->command));
            $this->assertNull($process->timeout);

            $configFile = $this->argument($process->command, 'defaults-extra-file');
            $contents = File::get($configFile);
            $this->assertStringStartsWith('[client]', $contents);
            $this->assertSame(self::PASSWORD, $this->option($contents, 'password'));
            $this->assertSame('trasua', $this->option($contents, 'user'));
            $this->assertSame('127.0.0.1', $this->option($contents, 'host'));
            $this->assertSame('3307', $this->option($contents, 'port'));
            // ~/.my.cnf của người triển khai không được ghi đè mật khẩu trên.
            $this->assertSame(dirname($configFile), $process->environment['HOME']);
            $this->assertPrivate($configFile, 0600);
            $this->assertPrivate($this->argument($process->command, 'result-file'), 0600);
            $checked = true;
            if ($succeeds) {
                File::put($this->argument($process->command, 'result-file'), $dump);
            }

            return $succeeds ? Process::result() : Process::result(errorOutput: 'lỗi', exitCode: 2);
        });

        [$code, $output] = $this->backup();

        $this->assertTrue($checked, $output);
        $this->assertSame($succeeds ? 0 : 1, $code, $output);
        $this->assertNotNull($configFile);
        $this->assertFileDoesNotExist($configFile);
        $this->assertDirectoryDoesNotExist(dirname($configFile));
        if ($succeeds) {
            $file = $this->lastLine($output);
            $this->assertMatchesRegularExpression('/^tra_sua_shop-\d{8}-\d{6}\.sql\.gz$/', basename($file));
            $this->assertSame($dump, gzdecode(File::get($file)));
            $this->assertPrivate($file, 0600);
            $this->assertCount(1, File::files($this->dir));
        } else {
            $this->assertSame([], File::files($this->dir));
        }
    }

    public function test_incomplete_dump_is_rejected(): void
    {
        $this->mysql();
        Process::fake(function ($process) {
            File::put($this->argument($process->command, 'result-file'), "CREATE TABLE `orders` (`id` int);\n");

            return Process::result();
        });

        [$code, $output] = $this->backup();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('không trọn vẹn', $output);
        $this->assertSame([], File::allFiles($this->dir));
    }

    public function test_failed_dump_reports_the_reason(): void
    {
        $this->mysql();
        Process::fake(function ($process) {
            File::put($this->argument($process->command, 'result-file'), 'nửa chừng');

            return Process::result(errorOutput: 'mysqldump: Got error: 1045: Access denied', exitCode: 2);
        });

        [$code, $output] = $this->backup();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Access denied', $output);
        $this->assertSame([], File::allFiles($this->dir));
    }

    public function test_stopping_midway_leaves_no_password_or_customer_data(): void
    {
        $this->mysql();
        $cleaned = false;
        Process::fake(function ($process) use (&$cleaned) {
            File::put($this->argument($process->command, 'result-file'), 'khách An 0900000001');
            $home = dirname($this->argument($process->command, 'defaults-extra-file'));
            $this->assertDirectoryExists($home);

            // Việc mà lệnh làm khi nhận SIGINT, SIGTERM hoặc SIGHUP, trước khi thoát.
            Artisan::all()['shop:backup']->cleanUp();

            $this->assertDirectoryDoesNotExist($home);
            $this->assertSame([], File::allFiles($this->dir));
            $cleaned = true;

            return Process::result();
        });

        [$code, $output] = $this->backup();

        $this->assertTrue($cleaned, $output);
        $this->assertSame(1, $code);
        $this->assertSame([], File::allFiles($this->dir));
    }

    /** Gửi tín hiệu thật tới một tiến trình sao lưu thật, với mysqldump giả ghi dở rồi đứng chờ. */
    #[RequiresPhpExtension('pcntl')]
    #[RequiresPhpExtension('posix')]
    #[TestWith([2])]
    #[TestWith([15])]
    #[TestWith([1])]
    public function test_signals_stop_the_dump_and_clean_up(int $signal): void
    {
        File::makeDirectory($this->root.'/tmp');
        File::put($this->root.'/mysqldump', <<<'SH'
            #!/bin/sh
            for a in "$@"; do case "$a" in --result-file=*) echo 'khach An 0900000001' > "${a#*=}" ;; esac; done
            echo $$ > "$(dirname "$0")/pid.tmp" && mv "$(dirname "$0")/pid.tmp" "$(dirname "$0")/pid"
            exec sleep 60
            SH);
        chmod($this->root.'/mysqldump', 0755);
        File::put($this->root.'/chay.php', <<<'PHP'
            <?php
            [, $base, $root, $dir] = $argv;
            require $base.'/vendor/autoload.php';
            $app = require $base.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            config(['database.dump_binary' => $root.'/mysqldump', 'database.default' => 'quan', 'database.connections.quan' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '1', 'database' => 'tra_sua_shop', 'username' => 'trasua', 'password' => 'mat-khau',
            ]]);
            Illuminate\Support\Facades\DB::extend('quan', fn ($config) => new Illuminate\Database\SQLiteConnection(new PDO('sqlite::memory:'), 'tra_sua_shop', '', $config));
            Illuminate\Support\Facades\Schema::create('orders', fn ($table) => $table->id());
            exit($kernel->call('shop:backup', ['dir' => $dir]));
            PHP);

        $backup = new SymfonyProcess(
            [PHP_BINARY, $this->root.'/chay.php', base_path(), $this->root, $this->dir],
            env: ['APP_ENV' => 'local', 'TMPDIR' => $this->root.'/tmp'],
        );
        $backup->start();
        for ($i = 0; $i < 200 && $backup->isRunning() && ! File::exists($this->root.'/pid'); $i++) {
            usleep(50000);
        }
        $this->assertFileExists($this->root.'/pid', $backup->getOutput().$backup->getErrorOutput());
        $this->assertCount(1, File::directories($this->root.'/tmp'));

        $backup->signal($signal);
        $backup->wait();

        $this->assertSame(128 + $signal, $backup->getExitCode());
        $this->assertSame([], File::directories($this->root.'/tmp'));
        $this->assertSame([], File::allFiles($this->dir));
        $this->assertFalse(posix_kill((int) File::get($this->root.'/pid'), 0), 'mysqldump vẫn còn chạy');
    }

    public function test_empty_database_is_skipped(): void
    {
        Process::fake();
        foreach (['sqlite', 'mysql'] as $driver) {
            $driver === 'sqlite' ? $this->sqlite() : $this->mysql(false);
            [$code, $output] = $this->backup();
            $this->assertSame(0, $code, $output);
            $this->assertSame('Chưa có bảng nào, bỏ qua sao lưu.', $output);
            DB::purge('quan');
        }
        $this->assertDirectoryDoesNotExist($this->dir);
        Process::assertNothingRan();
    }
}
