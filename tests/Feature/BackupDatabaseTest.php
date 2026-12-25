<?php

namespace Tests\Feature;

use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_mysql_password_never_reaches_the_command_line(bool $succeeds): void
    {
        $this->mysql();
        $configFile = null;
        // Dài hơn một lần đọc, để dòng kết thúc không nằm trong khối đầu tiên.
        $dump = str_repeat("INSERT INTO `orders` VALUES (1);\n", 60000)."-- Dump completed on 2026-12-25 10:00:00\n";
        Process::fake(function ($process) use (&$configFile, $succeeds, $dump) {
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
            if ($succeeds) {
                File::put($this->argument($process->command, 'result-file'), $dump);
            }

            return $succeeds ? Process::result() : Process::result(errorOutput: 'lỗi', exitCode: 2);
        });

        [$code, $output] = $this->backup();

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
