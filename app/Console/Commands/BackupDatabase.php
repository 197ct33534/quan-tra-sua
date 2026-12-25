<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'shop:backup {dir : Thư mục chứa tệp sao lưu, nên nằm ngoài dự án}';

    protected $description = 'Sao lưu cơ sở dữ liệu và kiểm tra bản sao trọn vẹn';

    /** Tệp đang ghi dở, xóa khi lệnh kết thúc dù thành công, lỗi hay bị ngắt. */
    private array $partials = [];

    /** Thư mục tạm chứa mật khẩu cho mysqldump. */
    private ?string $home = null;

    private ?object $process = null;

    public function handle(): int
    {
        // Ctrl+C, bị kill hay mất kết nối SSH: PHP dừng ngay, không chạy finally. Máy không có pcntl thì bỏ qua.
        $this->trap(fn () => [SIGINT, SIGTERM, SIGHUP], function (int $signal) {
            $this->cleanUp();
            exit(128 + $signal);
        });

        try {
            $connection = DB::connection();
            $schema = $connection->getSchemaBuilder();
            if ($schema->getTables($schema->getCurrentSchemaName()) === []) {
                $this->line('Chưa có bảng nào, bỏ qua sao lưu.');

                return self::SUCCESS;
            }
            $this->line($this->backup($connection));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Sao lưu lỗi: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $this->cleanUp();
        }
    }

    public function cleanUp(): void
    {
        // Dừng mysqldump trước, để nó không ghi tiếp sau khi tệp đã xóa.
        if ($this->process instanceof InvokedProcess) {
            $this->process->stop(5);
        }
        if ($this->home !== null) {
            File::deleteDirectory($this->home);
        }
        File::delete($this->partials);
    }

    private function backup(Connection $connection): string
    {
        $extension = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => '.sql.gz',
            'sqlite' => '.sqlite',
            default => throw new RuntimeException('Chưa hỗ trợ sao lưu '.$connection->getDriverName().'.'),
        };

        $dir = $this->argument('dir');
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Không tạo được thư mục {$dir}.");
        }
        $database = pathinfo($connection->getDatabaseName(), $extension === '.sqlite' ? PATHINFO_FILENAME : PATHINFO_BASENAME);
        $final = realpath($dir).DIRECTORY_SEPARATOR.$database.'-'.date('Ymd-His').$extension;
        $partial = $this->partial($final.'.dang-ghi');

        if ($extension === '.sqlite') {
            $connection->statement('VACUUM INTO ?', [$partial]);
            $this->verifySqlite($partial);
        } else {
            $dump = $this->partial($final.'.dump');
            $this->dump($connection, $dump);
            $this->compress($dump, $partial);
        }
        if (file_exists($final) || ! rename($partial, $final)) {
            throw new RuntimeException("Không ghi được {$final}.");
        }

        return $final;
    }

    /** Tạo sẵn tệp trống chỉ chủ tệp đọc được, để dữ liệu khách không có lúc nào ở quyền rộng hơn. */
    private function partial(string $path): string
    {
        $this->partials[] = $path;
        if (! @touch($path) || ! chmod($path, 0600)) {
            throw new RuntimeException("Không ghi được {$path}.");
        }

        return $path;
    }

    private function dump(Connection $connection, string $path): void
    {
        $this->home = $home = sys_get_temp_dir().DIRECTORY_SEPARATOR.'shop-backup-'.Str::random(16);
        if (! mkdir($home, 0700)) {
            throw new RuntimeException("Không tạo được thư mục tạm {$home}.");
        }

        // Nối đúng như Laravel: có socket thì Laravel bỏ qua host và cổng, còn mysqldump thì ngược lại. Ghi cả hai có thể
        // sao lưu nhầm máy chủ khác mà vẫn báo thành công.
        $host = $connection->getConfig('host');
        $address = match (true) {
            filled($socket = $connection->getConfig('unix_socket')) => ['protocol' => 'SOCKET', 'socket' => $socket],
            $host === 'localhost' => ['host' => $host],
            default => ['protocol' => 'TCP', 'host' => $host, 'port' => $connection->getConfig('port')],
        };
        $options = "[client]\n";
        foreach ($address + [
            'user' => $connection->getConfig('username'),
            'password' => $connection->getConfig('password'),
            'default-character-set' => 'utf8mb4',
        ] as $name => $value) {
            if (filled($value) || $name === 'password') {
                $options .= $name.'="'.addcslashes((string) $value, '\\"')."\"\n";
            }
        }
        $file = $home.DIRECTORY_SEPARATOR.'my.cnf';
        if (file_put_contents($file, $options) === false || ! chmod($file, 0600)) {
            throw new RuntimeException('Không ghi được tệp cấu hình tạm.');
        }

        // ~/.my.cnf được đọc sau tệp này và ghi đè mật khẩu, nên trỏ HOME sang thư mục tạm.
        $this->process = Process::forever()->env(['HOME' => $home])->start([
            config('database.dump_binary'),
            '--defaults-extra-file='.$file,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--hex-blob',
            '--no-tablespaces',
            '--result-file='.$path,
            $connection->getDatabaseName(),
        ]);
        $result = $this->process->wait();
        File::deleteDirectory($home);

        if ($result->failed()) {
            throw new RuntimeException(trim($result->errorOutput()) ?: "mysqldump trả mã {$result->exitCode()}.");
        }
    }

    private function compress(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');
        if (! $in || ! $out) {
            throw new RuntimeException('Không mở được tệp để nén.');
        }
        while (! feof($in)) {
            $chunk = fread($in, 1 << 20);
            if ($chunk === false || gzwrite($out, $chunk) !== strlen($chunk)) {
                throw new RuntimeException('Nén bản sao lưu bị lỗi, có thể ổ đĩa đã đầy.');
            }
        }
        fclose($in);
        gzclose($out);

        // Đọc lại từ tệp nén: ổ đĩa đầy lúc đóng tệp không báo lỗi ở bước ghi.
        $size = 0;
        $tail = '';
        $check = gzopen($to, 'rb');
        while (is_string($chunk = gzread($check, 1 << 20)) && $chunk !== '') {
            $size += strlen($chunk);
            $tail = substr($tail.$chunk, -200);
        }
        gzclose($check);
        clearstatcache();
        if ($size !== filesize($from) || ! str_contains($tail, '-- Dump completed')) {
            throw new RuntimeException('Bản sao lưu không trọn vẹn.');
        }
    }

    private function verifySqlite(string $path): void
    {
        $copy = new PDO('sqlite:'.$path);
        if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Bản sao lưu không trọn vẹn.');
        }
    }
}
