<?php

namespace App\Http\Controllers;

use App\Services\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ThemeController extends Controller
{
    public function __construct(protected ShopSettings $settings) {}

    public function index(): View
    {
        abort_unless($this->settings->canPreviewTheme(), 404);

        return view('themes.index', ['themes' => config('themes')]);
    }

    /** Xem thử trên máy người bấm, không đổi giao diện của quán. */
    public function preview(string $theme): RedirectResponse
    {
        abort_unless($this->settings->canPreviewTheme() && ($theme === 'thoat' || config()->has("themes.$theme")), 404);

        $theme === 'thoat' ? session()->forget('theme') : session(['theme' => $theme]);

        // Đổi ngay tại trang đang xem. Mở link từ nơi khác hoặc từ trang trưng bày thì về trang chủ.
        $back = url()->previous(route('home'));
        $stay = str_starts_with($back, url('/').'/') && ! str_starts_with($back, route('themes.index'));

        return redirect()->to($stay ? $back : route('home'));
    }
}
