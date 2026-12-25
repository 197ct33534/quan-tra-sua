<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Option;
use App\Models\Product;
use App\Services\CartService;
use App\Services\ShopSettings;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class CartPageTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    private CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cart = app(CartService::class);
    }

    private function add(string $name, int $price = 20000, int $quantity = 1, array $labels = []): Product
    {
        $product = $this->asDrink(Category::firstOrCreate(['slug' => 'tra'], ['name' => 'Trà', 'tone' => 'matcha'])->products()
            ->create(['name' => $name, 'slug' => str($name)->slug(), 'price' => $price, 'is_available' => true]), ['Kem' => 5000]);
        $this->cart->add($product, $quantity, $this->pick($product, $labels));

        return $product;
    }

    private function page(): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$this->get('/gio-hang')->assertOk()->getContent());

        return new DOMXPath($dom);
    }

    /** Khối của một món, tìm theo tên. */
    private function row(DOMXPath $page, string $name): DOMElement
    {
        return $page->query("//div[starts-with(@id, 'mon-')][.//h2[text()='$name']]")->item(0);
    }

    private function text(DOMXPath $page, string $query, ?DOMElement $in = null): string
    {
        return trim(preg_replace('/\s+/u', ' ', $page->evaluate("string($query)", $in)));
    }

    public function test_each_line_shows_the_current_photo_of_the_item(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('mon/moi.webp', 'x');
        $this->add('Trà đào')->update(['image' => 'mon/moi.webp']);
        $this->add('Trà bưởi')->update(['image_style' => 'cup']);

        $page = $this->page();
        $this->assertStringEndsWith('/storage/mon/moi.webp', $this->text($page, './/img/@src', $this->row($page, 'Trà đào')));
        $this->assertStringEndsWith('/images/product.svg', $this->text($page, './/img/@src', $this->row($page, 'Trà bưởi')));
        $this->assertStringContainsString('tone-matcha', $this->row($page, 'Trà đào')->getAttribute('class'));
    }

    public function test_a_line_with_several_portions_shows_the_price_of_one(): void
    {
        $this->add('Trà đào', 20000, 3, ['Kem']);
        $this->add('Trà bưởi', 18000);

        $page = $this->page();
        $this->assertSame('75.000đ3 × 25.000đ', $this->text($page, ".//*[contains(@class, 'cart-price')]", $this->row($page, 'Trà đào')));
        $this->assertSame('18.000đ', $this->text($page, ".//*[contains(@class, 'cart-price')]", $this->row($page, 'Trà bưởi')));
        $this->assertSame('4 phần', $this->text($page, '//h1/span'));
    }

    public function test_a_note_is_shown_on_its_line_and_stays_editable(): void
    {
        $this->add('Trà đào');
        $this->add('Trà bưởi');
        $this->post('/gio-hang/ghi-chu', ['row_id' => array_key_first($this->cart->items()), 'note' => 'Để riêng đá']);

        $page = $this->page();
        foreach (['Trà đào' => 'Để riêng đá', 'Trà bưởi' => ''] as $name => $note) {
            $row = $this->row($page, $name);
            $shown = $page->query('.//*[@data-note-text]', $row)->item(0);
            $this->assertSame($note, $shown->textContent);
            $this->assertSame($note === '', $shown->parentNode->hasAttribute('hidden'));
            $this->assertSame($note, $this->text($page, './/form[@data-note]//input[@name="note"]/@value', $row));
            // Script và CSS dựa vào việc ô nhập đứng ngay sau nút mở.
            $this->assertSame(1, $page->query('.//details[@data-note-toggle]/following-sibling::*[1][self::form[@data-note]]', $row)->length);
        }
    }

    public function test_each_problem_line_comes_with_the_button_that_fixes_it(): void
    {
        $gone = $this->add('Trà đào');
        $this->add('Trà bưởi', 20000, 1, ['Size L']);
        $this->add('Trà vải');
        $rows = array_keys($this->cart->items());
        $gone->update(['is_available' => false]);
        Option::whereIn('id', array_column($this->cart->items()[$rows[1]]['options'], 'id'))->where('price', '>', 0)->update(['is_available' => false]);
        $cart = $this->cart->items();
        $cart[$rows[2]]['quantity'] = 60;
        session(['cart' => $cart]);

        $page = $this->page();
        $fix = fn (string $name, string $query) => $page->query(".//*[contains(@class, 'cart-alert')]$query", $this->row($page, $name))->length;
        $this->assertSame(1, $fix('Trà đào', '//form[@action="'.route('cart.remove').'"]//button'));
        $this->assertSame(1, $fix('Trà bưởi', '//a[@href="'.route('products.show', ['tra-buoi', 'edit' => $rows[1]]).'"]'));
        $this->assertSame(1, $fix('Trà vải', '//form[@action="'.route('cart.update').'"]//button[@name="quantity"][@value="50"]'));

        // Món hết hàng thì không còn gì để sửa hay tăng giảm.
        $this->assertSame(0, $page->query('.//a | .//button[@name="quantity"]', $this->row($page, 'Trà đào'))->length);
        $alert = "//a[contains(@class, 'cart-bar-alert')]";
        $this->assertStringContainsString('3 món cần sửa trước khi đặt', $this->text($page, $alert));
        $this->assertSame('#mon-'.$rows[0], $this->text($page, "$alert/@href"));

        $this->post('/gio-hang/cap-nhat', ['row_id' => $rows[2], 'quantity' => 50]);
        $this->assertStringContainsString('2 món cần sửa', $this->text($this->page(), $alert));
    }

    public function test_free_shipping_progress_follows_the_shop_settings(): void
    {
        $this->add('Trà đào', 30000);
        app(ShopSettings::class)->save(['shipping_fee' => 12000, 'free_shipping_from' => 120000]);

        $ship = "//*[contains(@class, 'cart-ship')]";
        $page = $this->page();
        $this->assertSame('Thêm 90.000đ để được giao miễn phí', $this->text($page, "$ship/p"));
        $this->assertSame('25', $this->text($page, "$ship//*[@role='progressbar']/@aria-valuenow"));
        $this->assertStringContainsString('Chưa gồm phí giao 12.000đ, tính ở bước sau.', $this->text($page, "//*[contains(@class, 'cart-total')]"));

        // Quán không thu phí giao thì đừng bảo khách mua thêm cho đủ.
        app(ShopSettings::class)->save(['shipping_fee' => 0]);
        $page = $this->page();
        $this->assertSame('Đơn này được giao miễn phí', $this->text($page, "$ship/p"));
        $this->assertStringNotContainsString('Chưa gồm phí giao', $this->text($page, "//*[contains(@class, 'cart-total')]"));
    }

    public function test_coupons_state_their_worth_and_extra_ones_are_folded(): void
    {
        $this->add('Trà đào', 40000);
        foreach ([['PHANTRAM', 'percent', 10, 0], ['TIEN', 'fixed', 15000, 20000], ['LE', 'fixed', 12500, 30000], ['XA', 'fixed', 30000, 100000], ['XAHON', 'percent', 20, 200000]] as [$code, $type, $value, $min]) {
            Coupon::create(['code' => $code, 'type' => $type, 'value' => $value, 'min_order_value' => $min, 'is_active' => true]);
        }

        $page = $this->page();
        $ticket = fn (string $code) => $this->text($page, "//li[contains(@class, 'cart-coupon')][.//p[text()='$code']]");
        $this->assertSame('Giảm10% PHANTRAM Dùng cho mọi đơn Dùng', $ticket('PHANTRAM'));
        $this->assertSame('Giảm15K TIEN Đơn từ 20.000đ Dùng', $ticket('TIEN'));
        $this->assertSame('Giảm12.500đ LE Đơn từ 30.000đ Dùng', $ticket('LE'));
        $this->assertSame('Giảm30K XA Đơn từ 100.000đ Còn thiếu60.000đ', $ticket('XA'));
        $this->assertSame('Xem thêm 2 mã', $this->text($page, '//details[.//ul]/summary'));
        $this->assertSame(2, $page->query("//details//li[contains(@class, 'cart-coupon')]")->length);
        Coupon::where('code', 'XAHON')->delete();
        $page = $this->page();
        $this->assertSame([4, 0], [$page->query("//li[contains(@class, 'cart-coupon')]")->length, $page->query('//details[.//ul]')->length]);

        $this->post(route('cart.coupon.apply'), ['code' => 'TIEN']);
        $page = $this->page();
        $this->assertSame('Mã TIEN Đang giảm 15.000đ', $this->text($page, "//*[contains(@class, 'cart-coupon-text')]"));
        // Tổng ở phần tóm tắt và ở thanh dưới màn hình điện thoại phải là một.
        $this->assertSame('25.000đ', $this->text($page, "//*[contains(@class, 'cart-grand')]/dd"));
        $this->assertSame('25.000đ', $this->text($page, "//*[contains(@class, 'cart-bar-main')]//b"));
    }

    public function test_closed_shop_explains_itself_instead_of_offering_the_order_button(): void
    {
        $this->add('Trà đào');
        $links = '//main//a[@href="'.route('checkout.index').'"]';
        $this->assertSame(2, $this->page()->query($links)->length);

        app(ShopSettings::class)->save(['mode' => 'paused']);
        $page = $this->page();
        $this->assertSame(0, $page->query($links)->length);
        $this->assertStringContainsString('Quán tạm ngưng nhận đơn.', $this->text($page, "//*[contains(@class, 'cart-bar-closed')]"));
        $this->assertStringContainsString('Quán tạm ngưng nhận đơn.', $this->text($page, '//aside'));
    }

    public function test_empty_cart_leads_to_the_menu(): void
    {
        $page = $this->page();
        $this->assertSame('Giỏ hàng đang trống', $this->text($page, '//h1'));
        $this->assertSame(1, $page->query('//main//a[@href="'.route('menu').'"]')->length);
        $this->assertSame(0, $page->query("//*[contains(@class, 'cart-bar')]")->length);
    }
}
