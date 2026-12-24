<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ShopSettings
{
    public function indexable(): bool
    {
        if (!config('shop.indexable') || app()->environment('demo', 'local')) {
            return false;
        }

        $shop = $this->all();

        return filled($shop['name']) && filled($shop['phone']) && filled($shop['address']);
    }

    public function all(): array
    {
        $attributes = request()->attributes;
        if (! $attributes->has('shop_settings')) {
            $attributes->set('shop_settings', DB::table('settings')->pluck('value', 'key')->all());
        }

        return $attributes->get('shop_settings') + [
            'theme_revision' => '0',
            'theme' => 'tem', 'name' => config('app.name'), 'slogan' => 'Đặt món online, giao tận nơi hoặc nhận tại quán.',
            'phone' => config('shop.phone'), 'address' => config('shop.address'), 'opens_at' => '08:00', 'closes_at' => '22:00', 'mode' => 'always',
            'shipping_fee' => PricingService::SHIPPING_FEE, 'free_shipping_from' => PricingService::FREE_SHIPPING_FROM,
            'bank_id' => config('services.vietqr.bank_id'), 'account_no' => config('services.vietqr.account_no'),
            'account_name' => config('services.vietqr.account_name'), 'facebook' => config('shop.facebook'),
            'instagram' => config('shop.instagram'), 'zalo' => config('shop.zalo'),
        ];
    }

    public function save(array $values): void
    {
        // Lưu cùng một lần để các phiên xem thử biết khi nào quán áp dụng giao diện mới.
        if (isset($values['theme'])) {
            $values['theme_revision'] = (string) Str::uuid();
        }

        $rows = [];
        foreach ($values as $key => $value) {
            $rows[] = compact('key', 'value');
        }
        DB::table('settings')->upsert($rows, ['key'], ['value']);
        request()->attributes->remove('shop_settings');
    }

    public function themeRevision(): string
    {
        return DB::table('settings')->where('key', 'theme_revision')->value('value') ?? '0';
    }

    public function theme(): string
    {
        $shop = $this->all();
        $theme = $shop['theme'];
        if ($this->canPreviewTheme() && session()->has('theme')) {
            if (session('theme_preview_revision') === $shop['theme_revision']) {
                $theme = session('theme');
            } else {
                session()->forget(['theme', 'theme_preview_revision']);
            }
        }

        return isset(config('themes')[$theme]) ? $theme : 'tem';
    }

    /** Bản demo cho ai cũng thử được giao diện. Quán thật chỉ chủ quán thử được. */
    public function canPreviewTheme(): bool
    {
        return app()->environment('demo') || request()->user()?->role === 'admin';
    }

    public function isOpen(): bool
    {
        $shop = $this->all();
        $start = $shop['opens_at'];
        $end = $shop['closes_at'];
        $time = now()->format('H:i');

        return match ($shop['mode']) {
            'always' => true,
            'auto' => $start < $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end),
            default => false,
        };
    }

    public function statusText(): string
    {
        $shop = $this->all();
        if (! $this->isOpen()) {
            return $shop['mode'] === 'paused' ? 'Tạm ngưng nhận đơn' : 'Đã đóng cửa, mở lại '.$shop['opens_at'];
        }

        return $shop['mode'] === 'always' ? 'Đang nhận đơn' : 'Đang mở cửa, đến '.$shop['closes_at'];
    }

    public function closedMessage(): string
    {
        $shop = $this->all();

        return $shop['mode'] === 'paused'
            ? 'Quán tạm ngưng nhận đơn. Giờ mở cửa thường lệ là '.$shop['opens_at'].'.'
            : 'Quán đã đóng cửa, mở lại lúc '.$shop['opens_at'].'.';
    }
}
