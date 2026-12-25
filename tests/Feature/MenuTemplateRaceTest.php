<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\User;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PostsTemplateForms;
use Tests\Concerns\RunsRealServer;
use Tests\TestCase;

/** Hai chủ quán là hai phiên, nên khóa của phiên không ngăn được họ cùng áp dụng một mẫu. */
class MenuTemplateRaceTest extends TestCase
{
    use PostsTemplateForms, RunsRealServer;

    private const ROUNDS = 5;

    private CurlMultiHandler $handler;

    private Client $client;

    /** @return array{cookies: CookieJar, headers: array<string, string>} */
    private function login(string $server, User $owner): array
    {
        $options = ['cookies' => new CookieJar];
        $token = function (string $path) use ($server, $options): string {
            $this->assertSame(1, preg_match('/name="_token" value="([^"]+)"/', (string) $this->client->get($server.$path, $options)->getBody(), $match), "$path không có mã CSRF.");

            return $match[1];
        };
        $this->client->post($server.'/dang-nhap', $options + ['form_params' => ['email' => $owner->email, 'password' => 'password', '_token' => $token('/dang-nhap')]]);

        return $options + ['headers' => ['X-CSRF-TOKEN' => $token('/admin/products')]];
    }

    private function send(int $owner, array $session, array $form): PromiseInterface
    {
        return $this->client->postAsync($this->urls[$owner].'/admin/menu-templates/pho-bun', $session + ['form_params' => $form]);
    }

    /** Để các yêu cầu đang gửi chạy tiếp cho tới khi `$done`, hoặc hết giờ. */
    private function waitUntil(Closure $done, float $seconds): bool
    {
        $deadline = microtime(true) + $seconds;
        while (! $done()) {
            if (microtime(true) > $deadline) {
                return false;
            }
            $this->handler->tick();
        }

        return true;
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return ['món' => Product::count(), 'danh mục' => Category::count(), 'nhóm riêng' => OptionGroup::whereNotNull('product_id')->count(), 'nhóm dùng chung' => OptionGroup::shared()->count()];
    }

    private function emptyShop(): void
    {
        Product::query()->delete();
        Category::query()->delete();
        OptionGroup::query()->delete();
        DB::table('settings')->delete();
    }

    /**
     * Đồng bộ bằng chính khóa: test giữ khóa cho tới khi cả hai yêu cầu đã vào, nên phép thử không dựa vào việc hai yêu cầu
     * tình cờ chạm nhau.
     */
    public function test_two_owners_applying_at_once_create_one_menu(): void
    {
        $this->migrateServerDatabase();
        $owners = User::factory(2)->create(['role' => 'admin']);
        $this->startServers(2);
        $this->handler = new CurlMultiHandler(['select_timeout' => 0.02]);
        $this->client = new Client(['handler' => HandlerStack::create($this->handler), 'allow_redirects' => false, 'http_errors' => false, 'timeout' => 60]);
        $sessions = [$this->login($this->urls[0], $owners[0]), $this->login($this->urls[1], $owners[1])];
        $one = ['món' => 5, 'danh mục' => 2, 'nhóm riêng' => 5, 'nhóm dùng chung' => 3];

        // Một mình thì mất bao lâu, để biết phải chờ bao lâu mới chắc là yêu cầu đang đợi chứ không phải chạy chậm.
        $alone = 0;
        foreach ($sessions as $i => $session) {
            $start = microtime(true);
            $this->assertSame($this->urls[$i].'/admin/products', $this->send($i, $session, $this->templateForm('pho-bun'))->wait()->getHeaderLine('Location'));
            $alone = max($alone, microtime(true) - $start);
            $this->assertSame($one, $this->counts());
            $this->emptyShop();
        }

        $cache = $this->dir.'/framework/cache/data';
        $lock = Cache::build(['driver' => 'file', 'path' => $cache])->lock('menu-template', 60);
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $form = $this->templateForm('pho-bun');
            $this->assertTrue($lock->get());
            $files = fn () => count(glob($cache.'/*/*/*'));
            $before = $files();
            $requests = [$this->send(0, $sessions[0], $form), $this->send(1, $sessions[1], $form)];

            // Mỗi yêu cầu đang chạy giữ khóa phiên của mình, là một tệp trong cùng kho cache.
            $this->assertTrue($this->waitUntil(fn () => $files() >= $before + 2 || Product::exists(), 30), "Lượt $round: hai yêu cầu chưa vào máy chủ.");
            $this->waitUntil(fn () => Product::exists(), max(1, 3 * $alone));
            $this->assertSame(0, Product::count(), "Lượt $round: đã tạo món trong lúc người khác còn giữ khóa.");
            $this->assertSame(['pending', 'pending'], array_map(fn (PromiseInterface $request) => $request->getState(), $requests), "Lượt $round");

            $lock->release();
            $responses = Utils::unwrap($requests);
            $this->assertSame([302, 302], array_map(fn ($response) => $response->getStatusCode(), $responses), "Lượt $round");
            $this->assertSame($one, $this->counts(), "Lượt $round");
            $pages = array_map(fn ($response, string $url) => substr($response->getHeaderLine('Location'), strlen($url)), $responses, $this->urls);
            $this->assertEqualsCanonicalizing(['/admin/products', '/admin/menu-templates/pho-bun'], $pages, "Lượt $round");
            foreach ($pages as $i => $page) {
                $this->assertStringContainsString($page === '/admin/products' ? 'Đã tạo 5 món' : self::STALE,
                    (string) $this->client->get($this->urls[$i].'/admin/products', $sessions[$i])->getBody(), "Lượt $round");
            }
            $this->emptyShop();
        }
    }
}
