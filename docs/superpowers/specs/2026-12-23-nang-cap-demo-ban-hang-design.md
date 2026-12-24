# Nâng cấp website quán trà sữa để đi chào khách hàng

Ngày 23/12/2026. Người đọc: người viết code (Codex) và người review.

## Mục đích

Dự án sẽ được demo cho **chủ quán trà sữa / đồ ăn vặt** để bán giải pháp. Trong 10 phút demo, chủ quán phải thấy:
khách đặt món dễ, quán xử lý đơn nhanh, và chủ quán biết hôm nay bán được bao nhiêu, món nào chạy.
Mọi con số và nút trên màn hình phải thật: không đánh giá giả, không "Bán chạy" gắn bừa, không nút chết.

## Cách làm đã cân nhắc

1. Viết lại từ đầu bằng SPA (React/Vue): bỏ phần lõi đang đúng, trái `.cursor/rules/project-core.mdc`. Loại.
2. Chỉ thay CSS: nhanh, nhưng chủ quán hỏi "đổi giá size ở đâu", "tạo mã giảm giá ở đâu" là hết bài. Loại.
3. **Chọn:** giữ lõi Laravel (giỏ, tính tiền, luồng đơn), bổ sung chức năng còn thiếu, làm lại toàn bộ giao diện, thêm data mẫu.

Giữ nguyên các quy tắc trong `.cursor/rules/*.mdc`: tiền là `int` VND, FormRequest với attribute tiếng Việt, `@vnd`,
Blade không SPA, không thêm UI kit, công thức tính tiền không đổi. Không thêm package composer.

## Phần A. Nghiệp vụ

### A1. Lỗi phải sửa (mỗi lỗi một test hồi quy)

| # | Lỗi hiện tại | Kết quả đúng |
|---|---|---|
| 1 | Xóa danh mục kéo theo xóa sạch sản phẩm (cascade) | Danh mục còn sản phẩm thì không xóa được, báo lỗi rõ và gợi ý ẩn danh mục |
| 2 | Danh mục đã ẩn nhưng món vẫn hiện ở menu, trang chi tiết, thêm giỏ và đặt được | Món thuộc danh mục ẩn coi như không bán, ở mọi chỗ |
| 3 | "Đang được gọi nhiều" / "Bán chạy" thực ra là món mới tạo | Xếp theo số lượng bán thật (đơn không hủy, 30 ngày); chưa có đơn thì dùng `is_featured` và không gắn nhãn "Bán chạy" |
| 4 | Cộng dồn giỏ vượt 50 ly/món | Tối đa 50 mỗi dòng, báo cho khách |
| 5 | SĐT lưu nguyên văn, tra cứu `0900 000 002` không khớp `0900000002` | Chuẩn hóa (bỏ khoảng trắng, chấm, gạch; `+84`/`84` → `0`) và validate `0` + 9 số, ở checkout, tra cứu, đăng ký, hồ sơ. Đơn cũ lưu SĐT có dấu cách vẫn tra được |
| 6 | Không giới hạn số lần thử ở đăng nhập và tra cứu đơn | `throttle` hợp lý, thông báo tiếng Việt |
| 7 | Đơn nhận tại quán vẫn hiện "Đang giao" | Hiện "Sẵn sàng lấy" cho `takeaway` (giữ mã trạng thái `delivering`) |
| 8 | Chân trang hardcode "0900 000 000", "123 Đường ABC"; header luôn "Đang mở cửa" | Lấy từ cài đặt quán, trạng thái mở cửa tính thật |
| 9 | Hai người cùng đổi trạng thái / khách hủy lúc quán xác nhận | Khóa dòng trong transaction, kiểm tra lại trạng thái |
| 10 | `DatabaseSeeder` tạo tài khoản mật khẩu `password` | Tách `DemoSeeder`; từ chối chạy khi `APP_ENV=production` |

### A2. Chức năng còn thiếu

1. **Cài đặt quán** (`/admin/settings`, admin). Bảng `settings` (key unique, value). Service `ShopSettings` đọc một lần mỗi request,
   có giá trị mặc định khi bảng trống: tên quán, slogan, SĐT, địa chỉ, giờ mở/đóng, chế độ nhận đơn (`auto` theo giờ | `always` | `paused`),
   phí ship, ngưỡng miễn ship, ngân hàng + số TK + tên chủ TK VietQR, link Facebook/Zalo (trống thì ẩn).
   `PricingService` và VietQR đọc từ đây; mặc định 15.000 / 150.000 và fallback `config/services.php`.
   Quán đóng thì chặn checkout ở server với thông báo có giờ mở lại; vẫn xem menu và thêm giỏ được. Hỗ trợ giờ qua nửa đêm.
2. **Mã giảm giá** (`/admin/coupons`, admin): CRUD, bật/tắt, thêm `starts_at`, `usage_limit`, `description`. Lượt dùng = số đơn không hủy có mã đó,
   kiểm tra trong transaction có khóa dòng coupon. Phần trăm 1–100. Mã lưu in hoa. Mã đang có hiệu lực hiện ở trang giỏ để khách bấm áp dụng.
3. **Giá theo size** ngay trong form sản phẩm (admin): thêm/sửa/xóa dòng size (mã, tên, phụ thu, thứ tự); đồ uống phải còn ít nhất một size; mã không trùng. Thêm ô `is_featured`.
4. **Thanh toán**: `orders.paid_at`. Đơn VietQR có nút "Đã nhận tiền" (staff + admin), hoàn tác được. COD tự ghi `paid_at` khi hoàn thành. Hiện trạng thái thanh toán ở mọi nơi có đơn.
5. **Nhật ký trạng thái**: bảng `order_status_logs` (order_id, from_status, to_status, user_id null, note, created_at). Thêm `completed_at`, `cancel_reason` vào orders.
   Gom việc đổi trạng thái vào một service `OrderStatusService`, mọi controller dùng chung. Hủy ở admin bắt buộc lý do.
6. **Bàn điều hành đơn** (`/admin/orders`): dạng cột theo trạng thái (Chờ xác nhận / Đã xác nhận / Đang pha chế / Đang giao – Sẵn sàng lấy), mỗi thẻ có đúng một nút chính sang bước kế.
   Có chế độ danh sách với lọc trạng thái, ngày, tìm theo mã / tên / SĐT. Poll 20 giây vẫn giữ và phát hiện cả thay đổi trạng thái, không chỉ đơn mới; poll không làm mất thao tác đang dở.
7. **In tem ly** (`/admin/orders/{order}/labels`): mỗi ly/phần một tem 50×30 mm: mã đơn, tên món, size, đường, đá hoặc mức cay, topping, số thứ tự 1/3, tên khách. Giữ bill K80.
8. **Tổng quan + Báo cáo**: dashboard hôm nay (doanh thu, số đơn, giá trị đơn trung bình, so với hôm qua cùng khung giờ), biểu đồ doanh thu 7 ngày, đơn cần xử lý, món bán chạy.
   `/admin/reports` (chỉ admin): chọn khoảng ngày (hôm nay, 7 ngày, 30 ngày, tùy chọn tối đa 366 ngày), doanh thu theo ngày, theo khung giờ, top món, tỉ lệ giao/tại quán, COD/VietQR, tỉ lệ hủy, xuất CSV mở đúng tiếng Việt trong Excel (BOM UTF-8, chống CSV injection).
   Doanh thu = `total` của đơn `completed` theo `completed_at`. Phải chạy trên cả MySQL và SQLite. Staff không xem được doanh thu.
9. **Tài khoản khách** (`/tai-khoan`): sửa tên/SĐT/địa chỉ, đổi mật khẩu (cần mật khẩu cũ). Nút **Đặt lại** từ đơn cũ: thêm món còn bán theo giá hiện tại, báo món nào không thêm được.
10. **Sửa món trong giỏ** từ trang giỏ (mở lại trang món với lựa chọn cũ, lưu thì thay dòng), và thêm nhanh từ thẻ món bằng cấu hình mặc định, không rời trang.
11. **Theo dõi đơn**: trang đơn của khách tự làm mới trạng thái mỗi 15 giây (JSON, cùng quy tắc quyền như trang xem đơn), dừng khi đơn kết thúc.

### A3. Data mẫu

- `DemoSeeder` tất định (seed ngẫu nhiên cố định), mốc thời gian tương đối theo `now()`, không có đơn ở tương lai.
- Quán demo hư cấu "Trà Sữa Bố Gìa". Chế độ nhận đơn `always` để demo được mọi giờ. SĐT dạng `0900000xxx`, email `@trasua.test`. VietQR để trống tài khoản và giao diện nói rõ là chưa cấu hình.
- 4 danh mục, 18 món (danh sách ở phần C), 8 topping, 5 mã giảm giá (có 1 hết hạn, 1 hết lượt), khoảng 24 khách, khoảng 600 đơn trong 60 ngày:
  cuối tuần đông hơn, cao điểm 11–13h và 17–21h, khoảng 5% hủy có lý do, có khách quen. Đơn đang xử lý hôm nay có đủ mọi trạng thái, cả giao và tại quán.
- Tiền trong từng đơn phải khớp công thức; có test kiểm tra điều đó.
- Tài khoản: `admin@trasua.test`, `staff@trasua.test`, `khach@trasua.test`, mật khẩu `password`. `khach@` có lịch sử đơn đủ để thử Đặt lại.
- `demo.ps1` chạy bản demo bằng SQLite riêng (`database/demo.sqlite`, `APP_ENV=demo`, cổng 8088), không đụng MySQL và `.env` hiện có.

## Phần B. Giao diện

Làm lại toàn bộ view storefront, auth, trang lỗi, admin. Bỏ hướng nền kem + hổ phách hiện tại.

**Ý tưởng chủ đạo: "tem ly".** Ở quán thật, mỗi ly có một tem in: tên món, size, % đường, đá, topping, giá. Tem đó là yếu tố nhận diện:
trang món có tem cập nhật trực tiếp theo lựa chọn của khách; giỏ hàng, theo dõi đơn và bàn điều hành dùng lại đúng tem đó; admin in ra đúng tem đó.
Tem: nền trắng, viền mảnh, chữ đậm, một cạnh răng cưa hoặc lỗ bấm; làm bằng CSS, dùng chung một Blade component.

**Màu** (biến CSS trong `@theme`):

| Tên | Hex | Dùng cho |
|---|---|---|
| ink (trân châu) | `#24161F` | chữ, sidebar admin, chân trang |
| paper | `#FFFFFF` | thẻ, tem |
| mist | `#F8F5FB` | nền trang |
| taro | `#CDB6EE` | mảng màu danh mục Trà sữa, màu nhận diện |
| matcha | `#C9DC7B` | mảng màu Trà trái cây, trạng thái tốt |
| sate | `#D93A1F` | nút hành động chính, mức cay, cảnh báo |
| ember | `#FF9A6B` | mảng màu Bánh tráng trộn |
| yolk | `#FFC93C` | mảng màu Bánh tráng nướng, điểm nhấn |

Mảng màu phẳng, lớn, theo danh mục; không gradient, không bóng mờ lan, không glassmorphism, không emoji làm icon.
Mỗi vùng nhìn chỉ có một nút `sate`. Chữ trên mảng màu là ink. Tương phản tối thiểu 4.5:1.

**Chữ:** tiêu đề `Bricolage Grotesque` 700/800 (có subset vietnamese), nội dung và số `Be Vietnam Pro`; số tiền dùng `tabular-nums`. Hai font đã cài qua `@fontsource`. Kiểm tra dấu tiếng Việt không bị cắt (line-height tiêu đề ≥ 1.1).

**Trang chủ:** mở đầu là mảng màu taro tràn ngang, tên món nổi bật rất lớn, ảnh món, giá và nút đặt; không slogan rỗng. Ngay dưới là món bán chạy thật, rồi từng danh mục là một dải màu riêng, rồi thông tin quán (giờ, địa chỉ, phí ship, ngưỡng miễn ship) lấy từ cài đặt.
**Menu:** thanh danh mục dính, tìm kiếm, lưới 2 cột trên điện thoại. **Trang món:** ảnh bên trái, lựa chọn bên phải, tem cập nhật trực tiếp, thanh mua dính đáy ở điện thoại.
**Giỏ/Checkout:** cột tem các món + hóa đơn; chọn giao/tại quán cập nhật tiền ngay; thanh tiến độ tới miễn ship. **Theo dõi đơn:** các bước theo nhật ký thật, có giờ.
**Admin:** sidebar ink, nền mist, dày thông tin, chữ ≥ 13px; biểu đồ vẽ bằng SVG/CSS trong Blade, một màu, có nhãn trục, giá trị và bảng thay thế cho trình đọc màn hình.

Bắt buộc: chạy tốt ở 375 px và 1440 px không tràn ngang; vùng chạm ≥ 44 px; `:focus-visible` rõ; form dùng được khi tắt JS (thêm giỏ, checkout);
`prefers-reduced-motion`; ảnh có `width/height`, `loading="lazy"` trừ ảnh đầu; `alt` đúng nội dung.
Chữ giao diện tiếng Việt, viết như người bán nói với khách; nút nói đúng việc nó làm; không dùng câu quảng cáo không kiểm chứng được.

## Phần C. Ảnh

19 ảnh do Codex sinh, WebP, ≤ 200 KB, trong `database/seeders/images/`. Tên file = slug món. Vuông 1024×1024, nền phẳng một màu theo danh mục, ánh sáng ban ngày, bóng đổ rõ, không chữ, không logo, không người.

- Trà sữa (nền `#CDB6EE`): `tra-sua-truyen-thong`, `tra-sua-tran-chau-duong-den`, `tra-sua-matcha`, `tra-sua-khoai-mon`, `hong-tra-sua`, `tra-sua-o-long-nuong`
- Trà trái cây (nền `#C9DC7B`): `tra-dao-cam-sa`, `tra-vai-hoa-hong`, `tra-chanh-day`, `tra-dau-tam`
- Bánh tráng trộn (nền `#FF9A6B`): `banh-trang-tron-dac-biet`, `banh-trang-tron-sa-te`, `banh-trang-tron-bo`, `banh-trang-tron-muoi-tom`
- Bánh tráng nướng (nền `#FFC93C`): `banh-trang-nuong-thap-cam`, `banh-trang-nuong-trung`, `banh-trang-nuong-pho-mai`, `banh-trang-nuong-bo-kho`
- `hero` (nền `#CDB6EE`, ngang 1536×1024): ly trà sữa trân châu đường đen lớn, lệch phải, chừa nửa trái trống.

Món không có ảnh dùng SVG cục bộ, không gọi `placehold.co`.

## Ngoài phạm vi

Bán tại quầy (POS), tích điểm, đánh giá món, quên mật khẩu qua email, đối soát ngân hàng tự động, nhiều chi nhánh, SMS, API giao hàng.

## Tiêu chí xong

Toàn bộ test pass; `npm run build` sạch; migrate chạy được trên DB cũ có dữ liệu và có `down()`; 0 lỗi console; mọi nút trên màn hình đều hoạt động.
