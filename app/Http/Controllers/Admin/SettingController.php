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
        $settings->save($request->validated());
        session()->forget('theme');

        return back()->with('success', 'Đã lưu cài đặt quán.');
    }
}
