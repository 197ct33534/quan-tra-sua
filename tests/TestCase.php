<?php

namespace Tests;

use App\Services\CartService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Mã xác nhận của giỏ hiện tại, như khách vừa mở trang đặt hàng.
     *
     * @return array{seen: array{delivery: string, takeaway: string}}
     */
    protected function seen(): array
    {
        $cart = app(CartService::class);
        $pricing = app(PricingService::class);

        return ['seen' => $pricing->digests($cart->items(), $pricing->quote($cart->subtotal()))];
    }
}
