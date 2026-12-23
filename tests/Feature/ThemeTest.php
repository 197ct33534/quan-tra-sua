<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public static function themes(): array
    {
        $keys = array_keys(require __DIR__.'/../../config/themes.php');

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    private function product(array $extra = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà quán', 'tone' => 'yolk']);

        return $category->products()->create($extra + ['name' => 'Trà thử', 'slug' => 'tra-thu', 'price' => 21000, 'has_options' => true, 'is_featured' => true]);
    }

    #[DataProvider('themes')]
    public function test_every_theme_sells_with_and_without_products(string $theme): void
    {
        app(ShopSettings::class)->save(['theme' => $theme]);
        // Quán mới mở, chưa có món nào.
        foreach (['/', '/menu', '/gio-hang'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-theme="'.$theme.'"', false)->assertDontSee('class="switcher"', false);
        }

        $product = $this->product();
        $this->product(['name' => 'Bánh thử', 'slug' => 'banh-thu', 'has_options' => false]);
        foreach (['/', '/menu'] as $url) {
            $this->get($url)->assertOk()->assertSee('Trà thử')->assertSee('21.000đ')->assertSee(route('products.show', 'tra-thu'));
        }
        $this->get('/menu')->assertSee('data-quick-add', false);
        $this->get('/san-pham/tra-thu')->assertOk()->assertSee('Bánh thử');

        $this->post('/gio-hang/them', ['product_id' => $product->id, 'quantity' => 1])->assertRedirect(route('cart.index'));
        $this->get('/gio-hang')->assertOk()->assertSee('Trà thử');
        $this->get('/thanh-toan')->assertOk();
        $this->post('/thanh-toan', ['customer_name' => 'An', 'phone' => '0900123456', 'fulfillment' => 'takeaway', 'payment_method' => 'cod'])->assertRedirect(route('checkout.success'));
        $this->get(route('checkout.success'))->assertOk()->assertSee('data-theme="'.$theme.'"', false);
    }

    #[DataProvider('themes')]
    public function test_every_theme_has_its_files(string $theme): void
    {
        foreach (['home', 'card'] as $view) {
            $this->assertTrue(view()->exists("themes.$theme.$view"));
        }
        $theme === 'tem' || $this->assertFileExists(resource_path("css/themes/$theme.css"));
        $this->assertFileExists(public_path("images/themes/preview/$theme.webp"));
        $this->assertFileExists(public_path("images/themes/preview/$theme-mobile.webp"));
    }

    public function test_visitors_and_staff_cannot_preview_on_a_real_shop(): void
    {
        foreach ([null, User::factory()->create(['role' => 'customer']), User::factory()->create(['role' => 'staff'])] as $user) {
            $user && $this->actingAs($user);
            $this->get('/giao-dien')->assertNotFound();
            $this->get('/giao-dien/doi-tra')->assertNotFound();
            $this->withSession(['theme' => 'doi-tra'])->get('/')->assertSee('data-theme="tem"', false);
        }
    }

    public function test_admin_previews_privately_then_applies_to_everyone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/giao-dien')->assertOk()->assertSee('Đồi Trà')->assertSee('Gọi Nhanh');
        $this->from('/menu')->get('/giao-dien/doi-tra')->assertRedirect('/menu');
        $this->get('/')->assertSee('data-theme="doi-tra"', false)->assertSee('class="switcher"', false);
        $this->from('/giao-dien')->get('/giao-dien/hong-tra')->assertRedirect(route('home'));
        $this->withHeader('Referer', 'https://example.org/x')->get('/giao-dien/hong-tra')->assertRedirect(route('home'));
        $this->get('/giao-dien/khong-co')->assertNotFound();
        $this->assertSame('tem', app(ShopSettings::class)->all()['theme']);
        $this->get('/giao-dien/thoat');
        $this->get('/')->assertSee('data-theme="tem"', false);

        $values = ['mode' => 'always', 'opens_at' => '08:00', 'closes_at' => '22:00', 'name' => 'Mây', 'phone' => '0900123456', 'shipping_fee' => 0, 'free_shipping_from' => 0];
        $this->put('/admin/settings', ['theme' => '../x'] + $values)->assertSessionHasErrors('theme');
        $this->put('/admin/settings', ['theme' => 'dem-pho'] + $values)->assertSessionHasNoErrors();
        $this->get('/admin/settings')->assertOk()->assertSee('Đêm Phố');
        auth()->logout();
        $this->get('/')->assertSee('data-theme="dem-pho"', false);
    }

    public function test_demo_lets_anyone_switch(): void
    {
        $this->app['env'] = 'demo';
        $this->get('/giao-dien')->assertOk();
        $this->get('/giao-dien/giay-trang')->assertRedirect(route('home'));
        $this->get('/')->assertSee('data-theme="giay-trang"', false)->assertSee('class="switcher"', false);
    }

    public function test_unknown_saved_theme_falls_back(): void
    {
        app(ShopSettings::class)->save(['theme' => 'da-xoa']);
        $this->get('/')->assertOk()->assertSee('data-theme="tem"', false);
    }

    public function test_cutout_is_detected_from_the_file(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(8, 8);
        foreach (['kin.webp' => false, 'trong.webp' => true, 'trong.png' => true] as $name => $clear) {
            imagealphablending($image, false);
            imagesavealpha($image, $clear);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 9, 9, 9, $clear ? 127 : 0));
            ob_start();
            str_ends_with($name, 'png') ? imagepng($image) : imagewebp($image);
            Storage::disk('public')->put($name, ob_get_clean());
            $this->assertSame($clear, (new Product(['image' => $name]))->hasCutout(), $name);
        }
        Storage::disk('public')->put('hong.webp', 'x');
        $this->assertFalse((new Product(['image' => 'hong.webp']))->hasCutout());
        $this->assertFalse((new Product(['image' => 'mat.webp']))->hasCutout());
        $this->assertFalse((new Product)->hasCutout());
    }
}
