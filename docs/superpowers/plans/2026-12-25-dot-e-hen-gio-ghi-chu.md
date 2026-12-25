# Đợt E: Hẹn giờ nhận, ghi chữ theo từng bánh, ngày nghỉ. Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tiệm bánh nhận được đơn trọn vẹn qua website: biết lấy lúc nào, ghi chữ gì trên từng chiếc, và biết khi nào phải bắt tay làm.

**Architecture:** Một lớp `Schedule` không đụng cơ sở dữ liệu giữ toàn bộ quy tắc giờ; trang đặt hàng, bước tạo đơn, bàn đơn và đổi giờ cùng gọi nó. Hạn bắt đầu làm được lưu vào đơn lúc đặt. Chữ là thuộc tính của dòng giỏ và dòng đơn, tách khỏi nhóm lựa chọn và ghi chú.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Vite 7, PHPUnit 11, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-25-hen-gio-ghi-chu-banh-design.md`. Câu báo, nhãn, bảng ví dụ lấy nguyên văn từ thiết kế.

## Global Constraints

- Không thêm package. Đúng một migration, chỉ thêm cột và chỉ mục, không sửa dữ liệu; `down()` từ chối khi đã có dữ liệu cần giữ, còn lại thì bỏ đúng những gì đã thêm.
- Quán không dùng tính năng này: trang món, giỏ, đặt hàng, tem, bill, bàn đơn, tin báo giữ nguyên từng chữ. Test cũ chỉ được sửa khi thiết kế đổi câu chữ, liệt kê trong báo cáo.
- Tiền là int VND và không đổi. Validation trong FormRequest, câu báo tiếng Việt.
- Giờ theo `Asia/Ho_Chi_Minh`. Test đặt giờ bằng `travelTo`, không phụ thuộc giờ chạy.
- Dùng được khi tắt JavaScript, vùng chạm từ 44 px, không tràn ngang ở 360, 375, 1440 px.
- Số truy vấn của bàn đơn, giỏ, trang đặt hàng không tăng theo số đơn hay số món.
- Chạy trên MySQL 8 và SQLite. Agent không kết nối MySQL đang có trên máy.
- Báo số test bằng cách so với `php artisan test --list-tests`; lọc theo tên lớp.

## Review Focus

1. Đơn cần chuẩn bị 24 giờ mà bàn đơn chỉ hiện vào ngày khách lấy. (Task 1, Task 5)
2. Đổi giờ hẹn làm sai mốc "Đã xác nhận" trên trang khách, hoặc khách đang mở trang không thấy giờ mới. (Task 3, Task 5)
3. Bàn đơn mở cả tối, không có đơn mới, đồng hồ máy quán chạy sai 10 phút: nhãn vẫn đổi đúng giờ máy chủ. (Task 5)
4. Chữ hiện trên trang tem nhưng mất sau khi script chia tem. (Task 2)
5. Giỏ có từ trước lúc nâng cấp: mã dòng không đổi, không bị hỏi lại vì thiếu cột mới. (Task 2)
6. Giờ hẹn đi qua đêm, qua ngày nghỉ, quán mở qua đêm: một hàm, một kết quả ở mọi nơi. Bánh cần 6 giờ không được làm từ trước Tết. (Task 1)
7. Quán cũ không bật gì: đóng cửa thì vẫn không nhận đơn như trước. (Task 4)
8. Chủ quán bấm tạm ngưng hoặc thêm ngày nghỉ đúng lúc khách bấm đặt. (Task 4)

## Thứ tự và chia nhánh

| Lượt | Việc |
|---|---|
| 0 | Task 0, người điều phối làm và ghép trước |
| 1, song song | Task 1 (quy tắc giờ, cài đặt, ngày nghỉ), Task 2 (chữ theo từng bánh), Task 3 (lịch sử đơn) |
| 2, song song | Task 4 (khách chọn giờ), Task 5 (bàn đơn, đổi giờ) |
| 3 | Task 6 (ghép, mẫu bánh kem, tài liệu, thử thật) |

Tệp dùng chung: `admin/products/_form` do Task 2 thêm phần ô chữ, Task 4 thêm ô số giờ đặt trước. `CartService` do Task 2 sửa. `CheckoutController` do Task 4 sửa. `Admin/OrderController`, `_board`, `admin.js` do Task 5 sửa; Task 2 chỉ thêm dòng chữ vào `_board`.

---

### Task 0: Migration và model

**Files:** Create `database/migrations/2026_12_27_000001_add_schedule_and_item_text.php`; Modify `app/Models/{Product,Order,OrderItem,OrderStatusLog}.php`

- `products`: `lead_hours` unsignedSmallInteger mặc định 0, `text_prompt` string(60) null, `text_max` unsignedSmallInteger mặc định 40.
- `orders`: `scheduled_for`, `prepare_at` dateTime null, có chỉ mục; `lead_hours` unsignedSmallInteger mặc định 0.
- `order_items`: `text_prompt` string(60) null, `text` string(100) null.
- `order_status_logs`: `event_type` string(20) mặc định `status`.
- `down()` đếm `orders.scheduled_for`, `order_items.text`, `order_status_logs.event_type != status` trước; có bất kỳ thứ nào thì ném `RuntimeException` nêu số lượng, chưa bỏ cột nào. `DEPLOYMENT.md`, mục Quay lui, thêm một câu.
- [ ] Test: chạy lên, xuống, lên lại trên dữ liệu có sẵn, mọi dòng cũ giữ nguyên. Mỗi loại dữ liệu mới, đứng một mình, làm `down()` từ chối và mọi cột, mọi giá trị còn nguyên. Commit `Add columns for schedules and item text`.

---

### Task 1: Quy tắc giờ, cài đặt và ngày nghỉ

**Files:**
- Create: `app/Support/Schedule.php`, `tests/Unit/ScheduleTest.php`, `tests/Feature/HolidaySettingsTest.php`
- Modify: `app/Services/ShopSettings.php`, `app/Http/Requests/SettingsRequest.php`, `app/Http/Controllers/Admin/SettingController.php`, `resources/views/admin/settings.blade.php`, `resources/js/admin.js` (chỉ phần thêm dòng ngày nghỉ)

**Interfaces:**
- `new Schedule(string $opensAt, string $closesAt, array $holidays, int $maxDays)`; `ShopSettings::schedule(): Schedule`. `$holidays` là `list<array{from: string, to: string, name: string}>`.
- `prepareAt(CarbonInterface $slot, int $leadHours): ?CarbonImmutable`: hạn bắt đầu; null khi vi phạm quy tắc 4 của mục "Cách tính giờ".
- `accepts(CarbonInterface $slot, int $leadHours, CarbonInterface $now): bool`: mốc 30 phút, trong ca, không nghỉ, không quá `maxDays`, hạn chưa qua.
- `slots(int $leadHours, CarbonInterface $now): array<string, list<string>>`: ngày => các giờ còn chọn được. `first(...)`: `?CarbonImmutable`.
- `reachable(int $leadHours): bool`: còn đặt được khi bỏ qua ngày nghỉ. `Schedule::label(CarbonInterface $time): string` ra `17:00 chủ nhật, 27/12`, khác năm thì thêm năm.
- `ShopSettings`: khóa mới `schedule_mode` (`lead` mặc định, `all`), `schedule_days` (14), `holidays` (JSON). `isOpen()` là false trong ngày nghỉ ở mọi chế độ, tính theo ca (`Schedule::closedForHoliday(CarbonInterface $now): bool`), nên 01:00 sau ngày nghỉ của quán mở qua đêm vẫn đóng; `statusText()`, `closedMessage()` nêu ngày mở lại. `holidays(): array` gồm mọi ngày còn dùng để tính, `upcomingHolidays(): array` chỉ gồm ngày chưa qua, để hiện và để đếm giới hạn 20. Lưu cài đặt thì bỏ ngày đã qua quá 60 ngày. `fresh(): static` bỏ bộ nhớ theo request và đọc lại, khóa chia sẻ các dòng `settings` khi đang trong giao dịch.

- [ ] **Step 1: Viết `ScheduleTest`**: mọi dòng của bảng ví dụ trong thiết kế; quán mở qua đêm, slot sau nửa đêm thuộc ca hôm trước, ngày nghỉ theo ca; đủ năm mốc sau Tết (6, 24, 72, 96, 720 giờ); hai kỳ nghỉ sát nhau; ngày nghỉ trùng hoặc lồng nhau; giờ đóng cửa không phải giờ hẹn; mốc lệch 30 phút; `maxDays` đúng biên; lead 0; lead 720. Tính chất, thử vài trăm ca sinh ngẫu nhiên có hạt giống cố định: `accepts` đúng khi và chỉ khi giờ đó có trong `slots`; `first` là giờ nhỏ nhất trong `slots`; hẹn muộn hơn thì hạn bắt đầu không sớm hơn; với lead tới 72 giờ, không phút nào từ hạn tới giờ hẹn nằm trong ngày nghỉ, và hạn luôn rơi vào lúc quán có người. 60 ngày với lead 720 tính dưới 0,5 giây.
- [ ] **Step 2: Viết `HolidaySettingsTest`**: thêm, xóa, một ngày, khoảng ngày; từ sau đến, tên trống, quá 20 dòng thì báo lỗi đúng ô; ngày đã qua tự ẩn; đơn trùng ngày nghỉ được liệt kê kèm link, đơn hủy và đơn xong thì không; đơn chỉ trùng ngày phải làm (nhận 12/02, bắt đầu 11/02, nghỉ 11/02) cũng được liệt kê; không đơn nào bị đổi. Trong ngày nghỉ quán đóng, qua ngày thì mở; quán 18:00–02:00 nghỉ ngày 10 thì 01:00 ngày 11 vẫn đóng, 18:00 mới mở. Giảm "Hẹn xa nhất" làm món đang có không đặt được: báo lỗi nêu tên món. JSON hỏng thì coi như không có ngày nghỉ. Trang cài đặt lưu phần khác không làm mất ngày nghỉ. Không có JavaScript vẫn thêm được một dòng mỗi lần lưu.
- [ ] **Step 3: Viết, chạy toàn bộ. Commit** `Add shop schedule rules and holidays`

---

### Task 2: Chữ theo từng bánh

**Files:**
- Create: `tests/Feature/ItemTextTest.php`
- Modify: `app/Services/CartService.php`, `CartController.php`, `CheckoutController.php` (chỉ dòng chép vào `order_items`), `OrderController.php` (`reorder`), `app/Services/PricingService.php` (mã xác nhận), `NewOrderMessage.php`, `Product.php` (`canQuickAdd`, `pageDigest`, `formVersion`), `Admin/ProductController.php`, `ProductRequest.php`, `MenuDraft.php`, `resources/js/{app,label-pages,labels}.js`, các view: trang món, giỏ, đặt hàng, đơn của khách, chi tiết đơn, bàn đơn, bill, tem, form món
- Test: `tests/js/label-pages.test.mjs`

**Interfaces:**
- Dòng giỏ thêm `text_prompt`, `text`, `part`. `makeRowId(int $productId, array $optionIds, string $text = '', string $part = '')`: hai tham số sau trống thì ra đúng mã cũ.
- `CartService::add(..., string $text = '')`, `updateText(string $rowId, string $text)`, `split(string $rowId)`; route `cart.text`, `cart.split`.
- `OrderItem::textLine(array|OrderItem $item): ?string` ra `Chữ: "…"`; trên trang khách dùng tên ô: `Chữ ghi lên bánh: "…"`.
- `Product::canQuickAdd()` là false khi có `text_prompt`. Nhãn giá "Từ" vẫn chỉ theo `hasFromPrice()`.

- [ ] **Step 1: Viết `ItemTextTest`**
- Hai bánh giống hệt, hai lời chúc: hai dòng giỏ, hai dòng đơn, hai tem khác nhau. Cùng chữ thì gộp.
- Dòng 2 phần, bấm Tách dòng: hai dòng, tổng số và tiền không đổi, điền chữ khác nhau; hai dòng cùng chữ không tự gộp; tách dòng 1 phần thì không làm gì.
- Đặt lại đơn có hai bánh hai lời chúc: hai dòng, chữ trống, có nhắc.
- Chữ có hoa thường, emoji, `<b>`, dấu nháy, đúng số ký tự tối đa, thừa một ký tự, xuống dòng, toàn khoảng trắng. Hiện nguyên văn ở giỏ, đặt hàng, đơn khách, chi tiết đơn, bàn đơn, bill, tem, Telegram.
- Chủ quán đổi tên ô: phải xác nhận lại, đúng câu. Bỏ ô, giảm số ký tự: dòng báo sửa, chữ còn nguyên. Tăng số ký tự: không hỏi.
- Giỏ tạo trước nâng cấp: mã dòng như cũ, mở giỏ và đặt hàng không bị hỏi lại. `refresh()` đọc đủ cột mới.
- Món có ô chữ: không có thêm nhanh ở thực đơn, trang chủ của 11 giao diện, và gửi thẳng form thêm nhanh cũng bị từ chối. Trang xem trước mẫu ghi `Khách điền {tên ô}`, vẫn bật bán được.
- "Thêm món giống" chép ô chữ. Form món đang mở từ trước bị từ chối khi ô chữ vừa đổi.
- [ ] **Step 2: Test JS**: phần chữ đi qua chia tem không mất ký tự nào, khi đứng một mình, cùng ghi chú dài, và khi phải sang tem thứ hai.
- [ ] **Step 3: Viết, chạy toàn bộ, build. Commit** `Let each item carry its own text`

---

### Task 3: Lịch sử đơn có loại sự kiện

**Files:** Modify `app/Models/{Order,OrderStatusLog}.php`, `app/Services/OrderStatusService.php`, `app/Http/Controllers/Controller.php` (`orderStatus`), `resources/views/orders/show.blade.php`, `resources/views/admin/orders/show.blade.php`, `resources/js/app.js`; Create `app/Services/OrderScheduleService.php`, `tests/Feature/OrderHistoryTest.php`

**Interfaces:**
- `Order::statusLogs()`: chỉ `event_type = status`; `logs()` là tất cả. Trang khách dùng `statusLogs`, trang nhân viên dùng `logs` và viết câu theo loại.
- `OrderScheduleService::reschedule(Order $order, CarbonInterface $slot, ?string $expectedSchedule, string $expectedStatus): string`: trả về `ok`, `moved` (giờ đã bị đổi), `advanced` (trạng thái đã đổi), `closed`. Khóa dòng đơn, kiểm tra trạng thái còn `pending`, `confirmed`, `preparing`, so trạng thái và `scheduled_for` với những gì nhân viên đang thấy, tính lại `prepare_at` theo `lead_hours` của đơn, ghi `rescheduled`. Hạn tính ra null thì lưu `prepare_at` là ngay bây giờ. Nhận hàm tính hạn qua tham số để không chờ Task 1.
- `orderStatus()` thêm `scheduled_for` (chuỗi hoặc null); trang khách mang `data-scheduled` và tải lại khi khác.

- [ ] **Step 1: Viết `OrderHistoryTest`**: xác nhận 09:00, đổi giờ 11:00, trang khách vẫn ghi `09:00`; hai lần đổi giờ rồi mới làm món; đơn cũ không có `event_type` khác vẫn đúng; đơn đã giao, xong, hủy thì `closed`; người thứ hai với giờ cũ thì `moved`, giờ của người trước giữ nguyên; đơn vừa từ `confirmed` sang `preparing` thì `advanced`, giờ giữ nguyên, tải lại rồi lưu thì được; JSON đổi khi đổi giờ; bàn đơn máy khác có `version` mới.
- [ ] **Step 2: Viết, chạy toàn bộ. Commit** `Separate schedule changes from status history`

---

### Task 4: Khách chọn giờ

**Files:**
- Create: `resources/views/checkout/_schedule.blade.php`, `resources/js/schedule.js`, `tests/Feature/ScheduledCheckoutTest.php`, `tests/js/schedule.test.mjs`
- Modify: `CheckoutController.php`, `CheckoutRequest.php`, `resources/js/app.js`, `checkout/index.blade.php`, `cart/index.blade.php`, `products/show.blade.php`, `layouts/app.blade.php` (câu báo đóng cửa), form món, `ProductRequest.php`, `NewOrderMessage.php`, các trang đơn, bill, tem (dòng giờ hẹn)

**Interfaces:**
- Consumes: `ShopSettings::schedule()`, `Schedule`.
- Ô form: `when` (`asap`|`scheduled`), `schedule_date` (`Y-m-d`), `schedule_time` (`H:i`). Ngày là ngày trên lịch, kể cả giờ sau nửa đêm.
- Đặt được gì, lúc nào: đúng bảng trong thiết kế. Phần chọn giờ chỉ có khi `schedule_mode` là `all` hoặc giỏ có món `lead_hours > 0`. Một hàm trả lời cho cả trang giỏ, trang đặt hàng và bước tạo đơn.
- Bước tạo đơn gọi `ShopSettings::fresh()` là việc đầu tiên trong giao dịch, rồi kiểm tra lại tạm ngưng, giờ mở cửa, ngày nghỉ, giờ hẹn.

- [ ] **Step 1: Viết `ScheduledCheckoutTest`**
- Mọi ô trong bảng của thiết kế, mỗi ô một ca, kể cả ngày nghỉ. Quán cũ không cài gì, đang đóng, giỏ trà sữa: về giỏ với đúng câu báo cũ.
- Cài đặt đổi giữa lúc nhận yêu cầu và lúc tạo đơn (chuyển tạm ngưng, thêm ngày nghỉ, đổi giờ mở cửa): không tạo đơn, giữ dữ liệu đã nhập.
- Quán không dùng, đang mở: không có phần chọn giờ, HTML phần còn lại không đổi, đơn có `scheduled_for` null.
- Đặt 23:00 thứ sáu, quán đã đóng, bánh 24 giờ: giờ sớm nhất và lý do đúng câu; đặt 08:00 chủ nhật thì đơn lưu `prepare_at` 08:00 thứ bảy, `lead_hours` 24. Sau đó chủ quán sửa món thành 48 giờ: đơn không đổi.
- Giỏ có món 24 giờ và món 72 giờ: theo 72.
- Từ chối và giữ dữ liệu đã nhập: giờ đã qua, sớm hơn mức, ngày nghỉ, ngoài giờ, lệch mốc, quá xa, `asap` khi có món đặt trước hoặc quán đóng, thiếu ngày hoặc giờ, sai kiểu. Thêm ngày nghỉ sau khi khách mở trang: từ chối lúc đặt.
- Tạm ngưng: không nhận đơn nào. Không còn giờ nào: đúng câu, nêu lý do.
- Form món: 720 giờ với 14 ngày bị từ chối, nêu số ngày cần. Trang món ghi `Cần đặt trước 24 giờ`.
- Giao tận nơi: câu "giờ bạn muốn nhận". Giờ hẹn hiện ở trang đơn khách, chi tiết đơn, bill, tem, Telegram; đơn thường không có dòng này.
- [ ] **Step 2: Test JS**: chọn ngày thì chỉ còn giờ của ngày đó, giờ đang chọn được giữ nếu còn hợp lệ.
- [ ] **Step 3: Viết, chạy toàn bộ, build. Commit** `Let customers choose when to receive an order`

---

### Task 5: Bàn đơn và đổi giờ

**Files:**
- Create: `resources/js/order-clock.js`, `resources/views/admin/orders/{_card,_later,_reschedule}.blade.php`, `app/Http/Requests/RescheduleRequest.php`, `tests/Feature/ScheduledBoardTest.php`, `tests/js/order-clock.test.mjs`
- Modify: `Admin/OrderController.php`, `OrderFilterRequest.php`, `_board.blade.php`, `list.blade.php`, `admin/orders/show.blade.php`, `resources/js/admin.js`, `routes/web.php`

**Interfaces:**
- Consumes: `Schedule`, `OrderScheduleService`, `orders.prepare_at`.
- Thẻ mang `data-prepare`, `data-due` (giây epoch) và `data-state` (trạng thái đơn). `check-new` trả thêm `now` (giây epoch); trang mang `data-now`.
- `order-clock.js`: `dueLabel({now, prepare, due, status}): ?{text, tone}`, không đụng DOM. PHP có `Order::dueLabel(CarbonInterface $now)` cho lần vẽ đầu và khi không có script. Hai bên cùng chạy theo `tests/fixtures/due-labels.json`.

- [ ] **Step 1: Viết `due-labels.json`**: đủ bốn dòng trong bảng của thiết kế, sát từng mốc (trước, đúng, sau một phút), đơn chờ xác nhận, đang làm, sẵn sàng, đơn thường.
- [ ] **Step 2: Viết `ScheduledBoardTest`**
- Ví dụ 24 giờ của thiết kế, `travelTo` qua từng dòng bảng: thứ sáu nằm trong mục gập dưới ngày thứ bảy, 00:01 thứ bảy vào cột, nhãn đúng.
- Đơn chờ xác nhận hẹn tuần sau vẫn ở cột đầu. Bấm làm sớm từ mục gập được. Đơn đang làm không bao giờ bị giấu.
- Thứ tự trong cột. Số trên cột và tổng số đơn đang xử lý không đếm thiếu đơn trong mục gập. Lọc theo ngày hẹn.
- `version` đổi khi qua ngày và khi đổi giờ. `check-new` có `now`.
- Đổi giờ: thành công, `moved`, `advanced`, `closed`, mỗi loại đúng câu báo, giờ đã qua, sớm hơn mức và ngày nghỉ thì lưu được kèm nhắc; nhân viên và chủ quán được, khách 403. Đơn thường đổi thành đơn hẹn được.
- Số truy vấn bằng nhau với 3 và 60 đơn.
- [ ] **Step 3: Test JS**: đồng hồ máy lệch 10 phút vẫn theo giờ máy chủ; nhãn đổi khi qua mốc mà không gọi mạng; mất mạng thì vẫn chạy tiếp theo độ lệch đã biết.
- [ ] **Step 4: Viết, chạy toàn bộ, build. Commit** `Bring scheduled orders to the desk when work must start`

---

### Task 6: Ghép, mẫu bánh kem, tài liệu, thử thật

- [ ] Mẫu Bánh kem: ba bánh `lead_hours` 24, `text_prompt` "Chữ ghi lên bánh", `text_max` 40; `MenuDraft` và `MenuTemplateWriter` chép ba cột; thiết kế đợt D sửa quy tắc "mọi món đều xanh" thành "bật bán được". "Hẹn xa nhất" không đủ thì trang xem trước ghi rõ.
- [ ] `ScheduledCakeJourneyTest`, đi bằng HTML thật: quán trống, áp mẫu bánh kem, 23:00 khách đặt hai bánh giống nhau hai lời chúc, lấy 17:00 ngày kia; nhân viên xác nhận; sáng hôm sau đơn vào cột; hai tem đúng chữ; đổi giờ; khách thấy giờ mới; hoàn thành.
- [ ] Nâng cấp từ `main` có dữ liệu: đơn, giỏ, trang đang mở từ trước. Migration trên MySQL 8 tạm với 100.000 đơn: ghi lại thời gian.
- [ ] Toàn bộ test SQLite, so với danh sách; các lớp mới và lớp giỏ, đặt hàng, đơn trên MySQL 8 tạm. Trên MySQL, bằng hai tiến trình: cùng đổi giờ một đơn; đổi giờ cùng lúc đổi trạng thái; khách đặt cùng lúc chủ quán bấm tạm ngưng hoặc thêm ngày nghỉ (đơn hoặc bị từ chối, hoặc có mặt trong danh sách đơn trùng ngày nghỉ).
- [ ] Trình duyệt 375 và 1440 px: đặt bánh từ đầu tới cuối; bàn đơn để mở qua mốc mà không có đơn mới; tem hai lời chúc và lời chúc dài; tắt JavaScript. Không lỗi console.
- [ ] README, `.cursor/rules`, `.github/copilot-instructions.md`, `DEPLOYMENT.md` nếu cần.
- [ ] Soát độc lập từng nhánh và toàn bộ trước khi xin gộp.
