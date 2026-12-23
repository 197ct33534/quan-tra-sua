<section class="border-t-(length:--stroke) border-edge bg-paper">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 lg:grid-cols-[1fr_1.4fr] lg:px-8 lg:py-16">
        <h2 class="text-3xl lg:text-4xl">Nhận món thế nào?</h2>
        <dl class="grid gap-6 sm:grid-cols-2">
            <div>
                <dt class="flex items-center gap-2 text-lg font-bold"><x-icon name="truck" class="size-6 shrink-0" />Giao tận nơi</dt>
                <dd class="mt-1">Phí giao @vnd($shop['shipping_fee']). Đơn từ @vnd($shop['free_shipping_from']) quán giao miễn phí.</dd>
            </div>
            <div>
                <dt class="flex items-center gap-2 text-lg font-bold"><x-icon name="store" class="size-6 shrink-0" />Tự ghé lấy</dt>
                <dd class="mt-1">Đặt trước, khỏi xếp hàng.@if($shop['address']) Quán ở {{ $shop['address'] }}.@endif</dd>
            </div>
        </dl>
    </div>
</section>
