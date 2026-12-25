<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\MenuTemplateRequest;
use App\Services\MenuTemplateWriter;
use App\Services\PendingProducts;
use App\Support\Text;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tạo thực đơn từ mẫu, rồi bật bán các món vừa tạo. */
class MenuTemplateApplyController extends Controller
{
    /** Giây chờ người khác áp dụng xong. */
    private const WAIT = 10;

    public function store(MenuTemplateRequest $request, MenuTemplateWriter $writer): RedirectResponse
    {
        $template = $request->template();
        try {
            // Khóa của phiên không đủ, vì hai chủ quán là hai phiên. Lấy trước khi mở giao dịch và nhả sau khi giao dịch xong,
            // để người đến sau dựng lại thực đơn có đủ các món vừa tạo.
            $result = Cache::lock('menu-template', 30)->block(self::WAIT, fn () => DB::transaction(function () use ($request, $writer, $template) {
                $writer->lockReused($request->seen());
                $draft = $request->draft();
                $request->assertFresh($draft->version());
                if ($errors = $request->groupErrors($draft)) {
                    throw ValidationException::withMessages($errors)->redirectTo($request->formPage());
                }

                return $writer->save($draft, $template, $request->boolean('open'));
            }, 3));
        } catch (LockTimeoutException) {
            $request->refuseBusy();
        } catch (UniqueConstraintViolationException) {
            $request->refuseStale(); // form món hoặc form danh mục, không lấy khóa trên, vừa lấy mất slug
        }

        $parts = array_filter(['món' => $result['products'], 'danh mục' => $result['categories'], 'nhóm lựa chọn' => $result['groups']]);
        $created = collect($parts)->map(fn (int $count, string $unit) => "$count $unit")->join(', ', ' và ');
        $response = redirect()->route('admin.products.index')->with('success', "Đã tạo $created từ mẫu {$template['name']}.");

        return $result['blocked'] ? $response->with('warning', "{$result['blocked']} món chưa bán được. Bạn xem lý do ở khung bên dưới nhé.") : $response;
    }

    /** Bật bán các món trong khung ở trang Món, hoặc "Để sau". Món nào được bật là do máy chủ nhớ, trình duyệt không gửi id. */
    public function open(Request $request, PendingProducts $pending): RedirectResponse
    {
        $response = redirect()->route('admin.products.index');
        $stale = 'Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.';
        $version = is_string($request->input('version')) ? $request->input('version') : '';
        if ($request->boolean('dismiss')) {
            return $pending->dismiss($version) ? $response : $response->with('error', $stale);
        }
        $products = $pending->open($version);

        return $products->isEmpty()
            ? $response->with('error', $stale)
            : $response->with('success', "Đã bật bán {$products->count()} món: ".Text::names($products->pluck('name')).'.');
    }
}
