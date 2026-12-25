<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Giữ khóa chung trên một tệp suốt lúc xử lý yêu cầu ghi dữ liệu.
 *
 * deploy.sh bật bảo trì rồi giành khóa độc quyền trên tệp này, nên chỉ sao lưu khi mọi đơn đang ghi đã xong.
 * Phải chạy trước bước kiểm tra bảo trì: yêu cầu giữ khóa sau khi script đã giành xong sẽ gặp trang bảo trì.
 * Tiến trình chết thì hệ điều hành tự nhả khóa.
 */
class TrackWrites
{
    public static function path(): string
    {
        return storage_path('framework/dang-ghi.lock');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        // Tệp có thể do người triển khai tạo, www-data chỉ cần đọc được là khóa được.
        $file = @fopen(self::path(), 'r') ?: @fopen(self::path(), 'c');
        if (! $file || ! flock($file, LOCK_SH)) {
            // Vẫn cho khách đặt hàng, nhưng phải để lại dấu vết vì sao lưu lúc này không còn chắc chắn.
            report(new RuntimeException('Không giữ được khóa '.self::path()));
        }

        try {
            return $next($request);
        } finally {
            if ($file) {
                fclose($file);
            }
        }
    }
}
