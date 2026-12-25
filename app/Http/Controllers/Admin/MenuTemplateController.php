<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MenuDraft;
use App\Services\MenuTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Chọn mẫu thực đơn theo ngành và xem trước. Không ghi gì. */
class MenuTemplateController extends Controller
{
    public function index(): View
    {
        return view('admin.menu-templates.index', ['templates' => MenuTemplates::all()]);
    }

    public function show(Request $request, string $key): View
    {
        // Chỉ dùng lại dữ liệu của chính mẫu này, không lấy nhầm của form khác hay mẫu khác vừa báo lỗi ở tab bên cạnh.
        return $this->page('show', $key, $request->old('template') === $key ? $request->old() : null);
    }

    /**
     * Tính lại từ những gì đang nhập. Script chỉ lấy phần món; nút bấm nhận thẳng cả trang chứ không chuyển hướng,
     * để tải lại trang thì trình duyệt gửi lại đúng dữ liệu đó thay vì về giá của mẫu.
     */
    public function preview(Request $request, string $key): View|RedirectResponse|Response
    {
        $this->keepFlash();
        abort_unless((bool) MenuTemplates::find($key), 404);
        // Sau khi bấm nút, địa chỉ này nằm trên thanh trình duyệt nên có thể bị mở thẳng.
        if ($request->isMethodSafe()) {
            return redirect()->route('admin.menu-templates.show', $key);
        }

        $script = $request->ajax() || $request->wantsJson();
        // Form bị PHP cắt đuôi: dòng bị mất trông như món chưa ai sửa, vẽ lại trang là đổi về giá mẫu và chọn lại món đã bỏ.
        // Trả trang riêng để những gì đã nhập còn nguyên ở trang trước.
        if (! $request->has('form_end')) {
            return response()->view('admin.menu-templates.truncated', ['script' => $script, 'key' => $key], 422);
        }

        return $this->page($script ? '_products' : 'show', $key, $request->post());
    }

    /** @param  ?array  $input  Dữ liệu form thô. Mã phiên bản luôn tính lại, không lấy từ đây. */
    private function page(string $view, string $key, ?array $input): View
    {
        $template = MenuTemplates::find($key);
        abort_unless((bool) $template, 404);

        return view("admin.menu-templates.$view", [
            'key' => $key,
            'template' => $template,
            'draft' => new MenuDraft($key, $template, $input),
            'open' => filter_var($input['open'] ?? false, FILTER_VALIDATE_BOOL),
        ]);
    }
}
