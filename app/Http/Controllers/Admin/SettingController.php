<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SettingsRequest;
use App\Services\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(ShopSettings $settings): View
    {
        return view('admin.settings', ['shop' => $settings->all()]);
    }

    public function update(SettingsRequest $request, ShopSettings $settings): RedirectResponse
    {
        $values = $request->validated();
        $settings->save($values);
        if (isset($values['theme'])) {
            $request->session()->forget(['theme', 'theme_preview_revision']);
            $name = config('themes')[$values['theme']]['name'];

            return to_route('admin.settings.edit')
                ->with('success', "Đã áp dụng giao diện $name cho trang bán hàng.")
                ->with('theme_published', true);
        }

        return back()->with('success', 'Đã lưu cài đặt quán.');
    }
}
