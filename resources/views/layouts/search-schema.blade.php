@php
    $home = route('home');
    $graph = [['@type' => 'WebSite', '@id' => $home.'#site', 'url' => $home,
        'name' => $shop['name'], 'inLanguage' => 'vi-VN']];
    if (request()->routeIs('home') && filled($shop['address']) && filled($shop['phone'])) {
        $graph[] = [
            '@type' => 'FoodEstablishment', '@id' => $home.'#shop',
            'name' => $shop['name'], 'url' => $home, 'telephone' => $shop['phone'],
            'image' => $ogImage, 'hasMenu' => route('menu'),
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => $shop['address'], 'addressCountry' => 'VN'],
        ];
    }
    if (request()->routeIs('menu', 'products.show')) {
        // Trang thực đơn còn sót $product từ vòng lặp món, chỉ trang món mới được dùng nó.
        $category = request()->routeIs('products.show') ? $product->category : ($activeCategory ?? null);
        $trail = [['Trang chủ', $home], ['Thực đơn', route('menu')]];
        if ($category) {
            $trail[] = [$category->name, route('menu', ['category' => $category->slug])];
        }
        if (request()->routeIs('products.show')) {
            $trail[] = [$product->name, $canonical];
            $details = [
                '@type' => 'Product', 'name' => $product->name, 'category' => $category->name,
                'url' => $canonical, 'image' => $ogImage, 'description' => $metaDescription,
            ];
            if (! $product->blockedGroup()) {
                $details['offers'] = [
                    '@type' => 'Offer', 'url' => $canonical, 'priceCurrency' => 'VND',
                    'price' => $product->displayPrice(),
                    'availability' => 'https://schema.org/InStock',
                ];
            }
            $graph[] = $details;
        }
        $crumbs = [];
        foreach ($trail as $i => [$label, $link]) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $label, 'item' => $link];
        }
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $crumbs];
    }
    $schema = ['@context' => 'https://schema.org', '@graph' => $graph];
@endphp
<script type="application/ld+json">@json($schema)</script>
