# Trà Sữa Bố Gìa

Khách xem món, chọn size, đường, đá, topping hay bất kỳ câu hỏi nào quán tự đặt ra, rồi đặt giao hoặc tới lấy, không cần tài khoản. Quán nhận đơn trên một bàn đơn, in tem dán ly và bill K80, xem doanh thu.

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

## Mẫu thực đơn theo ngành

Quán mới cài chưa có món nào. Chủ quán vào **Món → Dùng mẫu theo ngành**, chọn Trà sữa, Cà phê, Phở bún, Bánh mì, Pizza hoặc Bánh kem, xem trước rồi sửa giá:

- Mẫu tạo danh mục, món và nhóm lựa chọn thật, sửa xóa như món tự thêm. Món mới **tắt bán** cho tới khi chủ quán bấm **Bật bán N món** ở trang Món hoặc bật từng món.
- Mẫu không sửa gì đang có. Món trùng tên thì bỏ qua. Nhóm dùng chung trùng tên mà khác nội dung thì chủ quán chọn: dùng nhóm đang có, tạo nhóm mới tên khác, hay không dùng.
- Mỗi món ghi rõ giá khách trả và có bán được ngay không.

**Thêm một ngành:** tạo `config/menu_templates/{khóa}.php` theo mẫu có sẵn, thêm khóa và tên ngành vào `MenuTemplateContentTest` rồi chạy `php artisan test --filter=MenuTemplate`. Test kiểm tra tên, giá, lựa chọn chọn sẵn, chữ in trên tem và việc đặt hàng thật. Máy chủ đã `config:cache` thì phải nạp lại cache, `./deploy.sh` tự làm.

## Lựa chọn món

Mỗi câu hỏi cho khách (size, topping, cốt bánh...) là một **nhóm lựa chọn**. Chủ quán tự tạo, không cần sửa code:

- **Nhóm dùng chung** nằm ở trang **Lựa chọn món**, gắn vào nhiều món. Hết trân châu thì tắt một lần cho mọi món. Có sẵn mẫu Size, Đường, Đá, Độ cay.
- **Nhóm riêng** nằm trong form của từng món, dùng khi phụ thu mỗi món một khác, ví dụ size.
- Nhóm có thể chọn một hoặc chọn nhiều, bắt buộc hoặc không, giới hạn số lượng tối đa. Nhóm chọn một, bắt buộc đặt được lựa chọn "Chọn sẵn".
- **Tên** và **chữ in trên tem** tách riêng: ghi chữ in ngắn như "BV" thì tem và bàn đơn gọn, còn khách luôn đọc "Bò viên" kèm tên nhóm, ở mọi trang và trên bill.
- Món mới gần giống món cũ thì bấm **Thêm món giống**, nhóm mới gần giống nhóm cũ thì bấm **Nhân bản**. Chưa bấm Lưu thì chưa có gì thay đổi.
- Hết ly L thì vào **Lựa chọn món**, phần **Lựa chọn riêng của món**, mở danh sách món có "Lớn (L)", chọn món rồi tắt một lượt. Lựa chọn nằm ở nhiều danh mục thì không chọn sẵn món nào, để không tắt nhầm pizza L.
- Món không gắn nhóm nào thì khách chỉ chọn số lượng. Nhóm bắt buộc đã hết sạch lựa chọn thì món tạm chưa mua được.

Đơn lưu lại tên, chữ in và giá của lựa chọn lúc đặt. Sửa hay xóa nhóm về sau không làm đổi đơn cũ.

## Ai làm được gì

| | Khách | Nhân viên | Chủ quán |
| --- | --- | --- | --- |
| Đặt món, theo dõi và hủy đơn chưa pha | có | có | có |
| Bàn đơn, ghi nhận tiền, in tem và bill | | có | có |
| Bật tắt món và lựa chọn còn bán, kể cả nhiều món một lượt | | có | có |
| Doanh thu, báo cáo, xuất CSV | | | có |
| Sửa món, giá, nhóm lựa chọn, danh mục, mã giảm giá, cài đặt quán | | | có |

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

Nâng cấp từ bản cũ trên máy phát triển: chạy `php artisan shop:backup {thư mục ngoài dự án}` rồi `php artisan migrate`. Trên máy chủ, `./deploy.sh` tự bật bảo trì và sao lưu, xem [DEPLOYMENT.md](DEPLOYMENT.md). Size, đường, đá, độ cay, topping của bản cũ được chuyển thành nhóm lựa chọn, migration tự đối chiếu từng món và từng dòng đơn, lệch chỗ nào thì dừng và hoàn tác. Món, đơn và tài khoản cũ được giữ. Giờ hệ thống nay là giờ Việt Nam (`APP_TIMEZONE`); đơn tạo trước đó lưu theo giờ UTC nên sẽ hiện sớm hơn 7 tiếng.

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
