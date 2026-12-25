<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Option;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PostsCartForms;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use PostsCartForms, RefreshDatabase;

    public function test_demo_stays_out_of_search_until_explicitly_enabled_and_configured(): void
    {
        config(['shop.indexable' => false]);
        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/robots.txt')->assertDontSee('Sitemap:');
        config(['shop.indexable' => true, 'shop.phone' => null, 'shop.address' => null]);
        $this->get('/menu')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        app(ShopSettings::class)->save(['name' => 'Tiệm thử', 'phone' => '0900000000', 'address' => 'Địa chỉ thử']);
        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertSee('FoodEstablishment');
        $this->get('/robots.txt')->assertSee('Sitemap: '.url('/sitemap.xml'));
        foreach (['/gio-hang', '/menu?q=tra', '/dang-nhap', '/menu?category=missing', '/track-order'] as $path) {
            $this->get($path)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_sitemap_canonicals_and_product_data_follow_availability(): void
    {
        $group = Category::create(['name' => 'Trà', 'slug' => 'tra']);
        $this->asDrink($group->products()->create(['name' => 'Trà & sữa', 'slug' => 'tra-sua', 'price' => 25000]));
        Option::where('label', 'Size S')->update(['price' => 3000]);
        $group->products()->create(['name' => 'Ẩn', 'slug' => 'an', 'price' => 10000, 'is_available' => false]);
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $urls = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        $this->assertSame([route('home'), route('menu'), route('menu', ['category' => 'tra']), route('products.show', 'tra-sua')], $urls);
        $this->get('/menu?category=tra&sort=newest')->assertSee('rel="canonical" href="'.$urls[2].'"', false);
        $html = $this->get($urls[3])->assertOk()->assertSee('Trà &amp; sữa', false)->getContent();
        preg_match('~<script type="application/ld\\+json">(.*?)</script>~s', $html, $match);
        $graph = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $this->assertSame(28000, $graph[1]['offers']['price']);
        $this->assertSame('BreadcrumbList', $graph[2]['@type']);
        $group->update(['is_active' => false]);
        $this->get('/sitemap.xml')->assertDontSee('category=tra')->assertDontSee('san-pham/');
    }
}
