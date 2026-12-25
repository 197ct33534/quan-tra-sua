# Trà Sữa Bố Gìa

Khách xem món, chọn size, đường, đá, topping rồi đặt giao hoặc tới lấy, không cần tài khoản. Quán nhận đơn trên một bàn đơn, in tem dán ly và bill K80, xem doanh thu.

Laravel 12, PHP 8.2 trở lên, Blade, Tailwind 4, MySQL 8.

## Chạy bản demo để giới thiệu (Windows)

Cần PHP có `pdo_sqlite`, đã có thư mục `vendor` và `node_modules`.

```powershell
powershell -ExecutionPolicy Bypass -File .\demo.ps1
```

Mở http://127.0.0.1:8088. Lệnh này dùng cơ sở dữ liệu riêng `database/demo.sqlite`, không đụng tới `.env` hay MySQL. Mỗi lần chạy, dữ liệu được tạo lại theo ngày giờ hiện tại: 50 món có ảnh, 600 đơn trong 60 ngày, 8 đơn đang chờ xử lý. Thêm `-KhongReset` để giữ dữ liệu cũ.

| Vai trò | Email | Mật khẩu |
| --- | --- | --- |
| Chủ quán | `admin@trasua.test` | `password` |
| Nhân viên | `staff@trasua.test` | `password` |
| Khách | `khach@trasua.test` | `password` |

Có 11 giao diện trang bán hàng. Trong bản demo, mở http://127.0.0.1:8088/giao-dien để xem cạnh nhau hoặc dùng mục **Giao diện** trong menu. Link dạng `/giao-dien/doi-tra` chỉ đổi bản xem thử trên trình duyệt đang dùng.

Ở quán thật, chủ quán vào **Cài đặt quán → Giao diện trang bán hàng**, chọn mẫu rồi bấm **Áp dụng giao diện**. Có thể áp dụng ngay từ bản xem thử. Trang chủ và thực đơn đang mở kiểm tra thay đổi mỗi 20 giây khi khách đang xem. Các trang chọn món, giỏ hàng và thanh toán dùng giao diện mới khi chuyển trang để giữ thông tin khách đang nhập.

Thêm giao diện mới: khai báo trong `config/themes.php`, tạo `resources/views/themes/{khóa}/home.blade.php` và `card.blade.php`, `resources/css/themes/{khóa}.css`, rồi hai ảnh xem trước trong `public/images/themes/preview`.

Muốn trình diễn VietQR, vào **Cài đặt quán** nhập ngân hàng và số tài khoản. Khi chưa nhập, trang đặt hàng khóa lựa chọn chuyển khoản.

## Ai làm được gì

| | Khách | Nhân viên | Chủ quán |
| --- | --- | --- | --- |
| Đặt món, theo dõi và hủy đơn chưa pha | có | có | có |
| Bàn đơn, ghi nhận tiền, in tem và bill | | có | có |
| Bật tắt món và topping còn bán | | có | có |
| Doanh thu, báo cáo, xuất CSV | | | có |
| Sửa món, giá, danh mục, mã giảm giá, cài đặt quán | | | có |

## Cài để phát triển

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Sửa phần `DB_*` trong `.env`, rồi:

```powershell
php artisan migrate
php artisan storage:link
php artisan admin:create
npm run build
php artisan serve
```

`admin:create` hỏi tên, email, số điện thoại, mật khẩu và tạo tài khoản chủ quán. Không có dữ liệu mẫu trong bản cài thật.

Nâng cấp từ bản cũ trên máy phát triển: chạy `php artisan shop:backup {thư mục ngoài dự án}` rồi `php artisan migrate`. Trên máy chủ, `./deploy.sh` tự bật bảo trì và sao lưu, xem [DEPLOYMENT.md](DEPLOYMENT.md). Món, đơn và tài khoản cũ được giữ. Giờ hệ thống nay là giờ Việt Nam (`APP_TIMEZONE`); đơn tạo trước đó lưu theo giờ UTC nên sẽ hiện sớm hơn 7 tiếng.

## Kiểm thử

```powershell
php artisan test
```

Test dùng SQLite trong bộ nhớ.

Kiểm tra `deploy.sh` trên repo tạm, không đụng tới site thật (Linux, hoặc Git Bash trên Windows):

```bash
bash tests/deploy/deploy.test.sh
```

Triển khai lên máy chủ: xem [DEPLOYMENT.md](DEPLOYMENT.md).
