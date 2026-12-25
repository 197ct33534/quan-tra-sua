# Đợt A: An toàn đơn hàng và triển khai. Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Giỏ hàng không mất món khi khách mở nhiều tab, khách không bị tính số tiền khác số đã thấy, tem không mất chữ, và `deploy.sh` có bảo trì cùng sao lưu.

**Architecture:** Khóa phiên bật cho toàn site qua cấu hình của Laravel. `CartService::refresh()` đọc lại giá từ cơ sở dữ liệu; trang đặt hàng gửi mã tóm tắt những gì khách thấy và server so lại trong transaction tạo đơn. Tem do JavaScript chia trang sau khi đo chữ. Đợt này không đổi cấu trúc cơ sở dữ liệu và vẫn dùng size, đường, đá, cay, topping như hiện nay.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Vite 7, PHPUnit 11, `node --test`, Bash.

**Spec:** `docs/superpowers/specs/2026-12-25-lua-chon-mon-linh-hoat-design.md`, các phần: Chia đợt (A), Giá đổi khi món đang trong giỏ, Tem không được mất chữ, Quy tắc 6, Quy trình triển khai, Quay lui.

## Global Constraints

- Không thêm package composer hay npm.
- Tiền là `int` VND, hiển thị bằng `@vnd` hoặc `number_format(…, 0, ',', '.').'đ'`.
- Validation nằm trong FormRequest, attribute tiếng Việt. Câu báo cho khách viết tiếng Việt, xưng "bạn" và "quán".
- Trang giỏ và đặt hàng phải dùng được khi tắt JavaScript.
- Chạy được trên MySQL 8 và SQLite. Script chạy trên Ubuntu 22.04/24.04.
- Tem 50 × 30 mm, chữ từ 9pt xuống thấp nhất 6pt.
- 121 test hiện có phải còn đạt. Chỉ sửa test cũ ở những chỗ kế hoạch nêu.
- Làm trên nhánh `dot-a-an-toan-don-hang`, không push. Mỗi commit có dòng Co-Authored-By theo quy ước của phiên. Không đưa `video-kho-mau/` và `video-tra-sua/` vào commit.

## Review Focus

1. Quán giảm giá món làm đơn tụt dưới mức tối thiểu của mã giảm giá: chặn đặt hàng, nêu lý do là mã, không lặng lẽ bỏ mã. (Task 3)
2. Khách bấm Back về trang đặt hàng cũ rồi bấm đặt: hỏi lại, không tạo đơn theo số cũ. (Task 3)
3. Tên món hoặc ghi chú là một chuỗi dài không có dấu cách, hoặc có emoji: ngắt giữa ký tự, không treo trang, không vỡ emoji. (Task 4)
4. Mật khẩu cơ sở dữ liệu có `#`, `"`, `\` hoặc dấu cách: sao lưu vẫn chạy và mật khẩu không lộ trên dòng lệnh. (Task 5)
5. Chạy lại `deploy.sh` sau khi lần trước lỗi giữa chừng và site đang bảo trì: chạy tiếp được, giữ link bí mật cũ. (Task 6)

---

### Task 1: Khóa phiên

**Files:**
- Modify: `config/session.php`, `bootstrap/app.php`, `routes/web.php:44-45`, `.env.example`
- Test: `tests/Feature/SessionLockTest.php`, `tests/Feature/CartRaceTest.php`

**Interfaces:**
- Produces: mọi route trong nhóm `web` chạy lần lượt theo phiên. Các task sau không cần tự khóa.

- [ ] **Step 1: Viết `CartRaceTest::test_concurrent_adds_are_never_lost`**

Chạy thật bốn máy chủ `php -S` dùng chung phiên. Cùng một cookie, gửi đồng thời 20 `POST /gio-hang/them` (số lượng 1, `Accept: application/json`) xen 20 `GET /robots.txt`, rồi đọc giỏ trong tệp phiên.

```php
$this->assertSame(array_fill(0, 20, 200), $addStatuses);
$this->assertSame(20, array_sum(array_column($cart, 'quantity')));
```

`GET /robots.txt` không cần Vite nhưng vẫn ghi phiên, nên bắt được cách sửa thiếu là chỉ khóa route giỏ hàng. Những điểm đã kiểm chứng khi dựng thử:
- Chạy mỗi máy chủ bằng `[PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', "127.0.0.1:$port", base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')]`, thư mục làm việc `public/`. Thiếu `variables_order` thì `LARAVEL_STORAGE_PATH` bị bỏ qua và phiên ghi vào dự án thật.
- Env: `APP_ENV=local`, `APP_KEY` tạo mới, `DB_CONNECTION=sqlite`, `DB_DATABASE` là tệp tạm đã migrate và có một món `has_options = false`, `DB_URL` trống, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `LARAVEL_STORAGE_PATH` là thư mục tạm có sẵn `framework/{views,sessions,cache/data}`, token Telegram và Zalo để trống.
- Lấy `_token` từ tệp phiên sau một lần `GET /robots.txt`. Gửi đồng thời bằng `postAsync`/`getAsync` của Guzzle.
- Chọn cổng trống lúc chạy, đợi máy chủ trả lời thay vì `sleep` cố định. Tắt máy chủ và xóa thư mục tạm trong `tearDown`.

- [ ] **Step 2: Viết `SessionLockTest`**

Giữ khóa bằng `Cache::lock('session:'.$id, 30)->get()`, gửi yêu cầu kèm cookie phiên có đúng `$id` (40 ký tự chữ và số), đặt `session.block_wait_seconds` là 0.

- `test_every_page_waits_for_the_session` với data provider: `GET /menu`, `GET /gio-hang`, `GET /thanh-toan`, `POST /gio-hang/them`, `POST /gio-hang/cap-nhat`, `POST /gio-hang/ghi-chu`, `POST /gio-hang/xoa`, `POST` và `DELETE /gio-hang/ma-giam-gia`, `POST /thanh-toan`: `->assertStatus(409)->assertSee('Quán đang xử lý thao tác trước của bạn')`.
- `test_lock_timeout_is_json_for_quick_add`: `postJson('/gio-hang/them', …)->assertStatus(409)->assertJsonStructure(['message'])`.
- `test_theme_check_does_not_wait`: `GET /giao-dien/hien-tai` trả 200 khi khóa đang bị giữ.
- `test_released_lock_lets_the_request_through`: nhả khóa rồi `GET /menu` trả 200.

- [ ] **Step 3: Chạy và thấy lỗi**

Run: `php artisan test --filter="SessionLockTest|CartRaceTest"`
Expected: FAIL. `CartRaceTest` báo số ly nhỏ hơn 20 (dựng thử được 5 đến 8), `SessionLockTest` nhận 200 hoặc 302 thay vì 409.

- [ ] **Step 4: Bật khóa**

`config/session.php`: `'block' => env('SESSION_BLOCK', true)`, `'block_store' => env('SESSION_BLOCK_STORE')`, `'block_lock_seconds' => 30`, `'block_wait_seconds' => 10`, kèm chú thích vì sao khóa mọi trang chứ không chỉ giỏ hàng. Bỏ `->block(10, 10)` ở route đặt hàng, chuyển ý của chú thích cũ (bấm hai lần không thành hai đơn) vào `config/session.php`.

- [ ] **Step 5: Báo lỗi dễ hiểu khi chờ quá lâu**

`bootstrap/app.php`, trong `withExceptions`: render `Illuminate\Contracts\Cache\LockTimeoutException` thành mã 409. JSON: `{"message": "Quán đang xử lý thao tác trước của bạn. Bạn thử lại sau vài giây nhé."}`. HTML: view `errors.minimal` với title "Bạn chờ chút nhé", cùng câu đó, link "Thử lại" trỏ về chính trang đó nếu là GET, về `/gio-hang` nếu không. Lúc này phiên chưa mở nên không dùng `back()->with()`.

- [ ] **Step 6: Chạy lại**

Run: `php artisan test`
Expected: PASS toàn bộ. Chạy riêng `CartRaceTest` 5 lần liên tiếp đều đạt.

- [ ] **Step 7: Commit** `Serialize requests per session so concurrent tabs cannot drop cart items`

---

### Task 2: Đọc lại giá trong giỏ

**Files:**
- Modify: `app/Services/CartService.php`, `app/Http/Controllers/CartController.php`, `app/Http/Controllers/OrderController.php:41-68`, `app/Http/Controllers/CheckoutController.php:35-75`
- Modify: `tests/Feature/ShopFeaturesTest.php:372` (giới hạn `/gio-hang` từ 4 lên 6, vì trang giỏ giờ đọc thêm size và topping)
- Test: `tests/Feature/CartPriceTest.php`

**Interfaces:**
- Produces:
  - `CartService::refresh(): array{changes: list<array{name: string, old: int, new: int}>, error: ?string, products: Collection<int, Product>}`. Ghi lại giỏ khi có dòng đổi. `old` và `new` là đơn giá một phần. `products` theo khóa id, chỉ gồm món còn bán.
  - `CartService::add(...): ?array{name: string, old: int, new: int}`, giữ nguyên tham số. Khác null khi dòng nhập vào đã có trong giỏ với đơn giá khác.
  - `CartService::describeChanges(array $changes): string`, static, ví dụ `Trà đào: 30.000đ nay là 35.000đ; Trà vải: 28.000đ nay là 25.000đ`.
  - Bỏ `CartService::unavailableMessage()`; `refresh()['error']` thay thế, giữ nguyên câu chữ cũ.

- [ ] **Step 1: Viết test**

Món 25.000đ, size M +5.000đ, topping Kem 5.000đ. Thêm 2 ly M có Kem, đơn giá 35.000đ.

- `test_opening_cart_updates_prices_and_names_the_change`: đổi giá món thành 27.000, size M thành 6.000, Kem thành 7.000, rồi `GET /gio-hang`: thấy `35.000đ nay là 40.000đ`; `unit_price` 40000, `options_fee` 13000, `line_total` 80000, tên topping và `size_label` theo dữ liệu mới. Mở lại lần nữa: không còn thông báo.
- `test_price_drop_is_reported_too`: 25.000 xuống 20.000, thấy `35.000đ nay là 30.000đ`.
- `test_renamed_product_updates_silently`: chỉ đổi tên món thì giỏ có tên mới, không có thông báo giá.
- `test_adding_same_item_again_reprices_the_whole_line`: đổi giá rồi `postJson` thêm 1 ly cùng cấu hình: 3 ly, `line_total` = 3 × giá mới, `message` chứa `35.000đ nay là`.
- `test_reorder_reports_a_repriced_line`: giỏ có sẵn cùng cấu hình với đơn cũ, đổi giá, bấm Đặt lại: thông báo thành công chứa `nay là`.
- `test_unsellable_row_keeps_its_snapshot`: món tắt bán thì dòng giữ nguyên giá, trang giỏ vẫn mở được, `refresh()['error']` là câu hết hàng hiện có.
- `test_checkout_page_shows_price_change`: đổi giá rồi `GET /thanh-toan`: thấy thông báo và tổng mới.

- [ ] **Step 2: Chạy và thấy lỗi**

Run: `php artisan test --filter=CartPriceTest`
Expected: FAIL, không thấy `nay là` trong trang.

- [ ] **Step 3: Viết `refresh()`, `describeChanges()` và sửa `add()`**

`refresh()` dùng một truy vấn món, một truy vấn size, một truy vấn topping cho cả giỏ; giỏ trống thì không truy vấn. Mức đường, đá, cay, ghi chú, khóa dòng và số lượng giữ nguyên. Chỉ báo khi đơn giá đổi. Kiểm tra hợp lệ dùng đúng điều kiện và thứ tự của `unavailableMessage()` cũ.

- [ ] **Step 4: Nối vào controller**

- `CartController::index`: gọi `refresh()` trước khi tính tiền, dùng lại `products` và nạp thêm `category:id,name,tone`.
- `CheckoutController::index` và `store`: thay `unavailableMessage()` bằng `refresh()`; có `error` thì về giỏ như hiện nay.
- Có thay đổi thì báo bằng `session()->now('error', 'Giá vừa thay đổi. '.CartService::describeChanges($changes).'.')`. Ở `store`, Task 3 xử lý.
- `CartController::add` và `OrderController::reorder`: nối câu trên vào thông báo thành công khi `add()` trả khác null.

- [ ] **Step 5: Chạy lại**

Run: `php artisan test`
Expected: PASS. Test đếm truy vấn vẫn cho số câu bằng nhau khi giỏ có 1 và 11 dòng.

- [ ] **Step 6: Commit** `Refresh cart prices from the menu and tell customers what changed`

---

### Task 3: Khách xác nhận đúng số tiền trước khi tạo đơn

**Files:**
- Create: `app/Support/Digest.php`
- Modify: `app/Services/PricingService.php`, `app/Http/Controllers/CheckoutController.php`, `app/Http/Requests/CheckoutRequest.php`, `resources/views/checkout/index.blade.php:12`
- Modify: `tests/TestCase.php`; mọi test gửi `POST /thanh-toan` với kỳ vọng tạo được đơn, trong `CheckoutPricingTest`, `OrderFlowTest`, `OrderNotificationTest`, `ShopFeaturesTest`, `ShopRegressionTest`, `ShopReviewTest`, `ThemeTest`
- Modify: `.cursor/rules/cart-pricing.mdc`, `.cursor/rules/laravel-php.mdc`, `.github/copilot-instructions.md` (checkout đọc lại giá từ cơ sở dữ liệu và so mã xác nhận, không còn dùng giá đã lưu trong phiên)
- Test: `tests/Feature/CheckoutConfirmTest.php`

**Interfaces:**
- Consumes: `CartService::refresh()`, `CartService::describeChanges()` từ Task 2.
- Produces:
  - `Digest::of(array $data): string`, sha256 của JSON. Đợt B dùng lại cho thêm nhanh.
  - `PricingService::digests(array $items, array $quote): array{delivery: string, takeaway: string}`. Mỗi mã gồm các dòng xếp theo khóa (khóa, số lượng, đơn giá), mã giảm giá, số tiền giảm, phí giao và tổng của cách nhận đó. Không truy vấn lại mã giảm giá.
  - Trường form `seen[delivery]`, `seen[takeaway]`.
  - `TestCase::seen(): array{seen: array{delivery: string, takeaway: string}}` tính từ giỏ hiện tại, để test cũ viết `$data + $this->seen()`.

- [ ] **Step 1: Viết test**

Mỗi test lấy `seen` bằng cách đọc hai input ẩn từ `GET /thanh-toan`, không dùng `TestCase::seen()`. "Hỏi lại" nghĩa là: chuyển về `/thanh-toan`, `orders` không có dòng nào, giỏ còn nguyên, thông tin khách nhập còn nguyên, thông báo chứa tổng mới và `bấm Đặt hàng lần nữa`.

- `test_changed_total_needs_a_second_confirmation` với data provider: tăng giá món, giảm giá món, đổi phụ thu size, đổi giá topping, đổi phí giao, đổi giá trị mã giảm giá. Lần gửi đầu: hỏi lại. Đọc `seen` mới, gửi lần hai: có đúng một đơn, `total` bằng tổng vừa hiện.
- `test_other_tab_changing_the_cart_needs_confirmation`: mở trang đặt hàng, thêm một món khác, đổi giá rồi mở `/gio-hang` (giỏ tự cập nhật ở tab kia), gửi `seen` cũ: hỏi lại.
- `test_missing_or_malformed_digest_never_creates_an_order`: không gửi `seen`; `seen` là chuỗi; `seen[takeaway]` là mảng: hỏi lại, không lỗi 500.
- `test_switching_to_pickup_orders_at_once`: mở trang (mặc định giao tận nơi), gửi `fulfillment=takeaway` với `seen` vừa đọc: tạo đơn ngay, `shipping_fee` 0.
- `test_shipping_fee_change_does_not_bother_pickup_customers`: đổi phí giao rồi đặt nhận tại quán: tạo đơn ngay.
- `test_price_drop_below_coupon_minimum_blocks_with_the_coupon_reason`: mã có đơn tối thiểu 50.000, giảm giá món để đơn còn 40.000: không tạo đơn, thông báo `Đơn chưa đạt giá trị tối thiểu của mã giảm giá.`, mã vẫn còn trong phiên.
- `test_back_button_after_change_asks_again`: đổi giá, gửi `seen` cũ hai lần liên tiếp: cả hai lần đều hỏi lại.

- [ ] **Step 2: Chạy và thấy lỗi**

Run: `php artisan test --filter=CheckoutConfirmTest`
Expected: FAIL, trang chưa có input `seen`.

- [ ] **Step 3: Viết `Digest::of`, `PricingService::digests`, hai input ẩn, rule**

`CheckoutRequest`: `'seen' => 'nullable'`, không kiểm tra sâu hơn, để giá trị hỏng dẫn tới "hỏi lại" thay vì lỗi form khó hiểu. Attribute: `mã xác nhận`.

- [ ] **Step 4: So mã trong transaction của `store()`**

Thứ tự: `refresh()`, `quote(..., lock: true)`, lý do của mã giảm giá, giới hạn tiền, rồi so `seen[fulfillment]` bằng `hash_equals`, sau cùng mới tạo đơn. Lệch thì trả về, theo cách transaction này đang trả `RedirectResponse`:

`redirect()->route('checkout.index')->withInput($request->except('seen'))->with('error', …)`

Câu báo: có thay đổi giá thì `Giá vừa thay đổi. {describeChanges}.`, không thì `Giỏ hàng, mã giảm giá hoặc phí giao vừa thay đổi.`; nối tiếp ` Tổng mới là {tổng}. Bạn xem lại rồi bấm Đặt hàng lần nữa.`

- [ ] **Step 5: Thêm `TestCase::seen()` và sửa test cũ**

Chỉ nối `+ $this->seen()` vào dữ liệu gửi; không đổi con số hay câu mong đợi nào. Test mong đợi lỗi (đóng cửa, hết hàng, mã hết lượt, sai số điện thoại) cũng gửi `seen` đúng, để chắc chắn lỗi đến từ lý do đang thử.

- [ ] **Step 6: Chạy lại**

Run: `php artisan test`
Expected: PASS toàn bộ.

- [ ] **Step 7: Thử tay trên bản demo**

Mở trang đặt hàng, đổi giá món ở admin trong tab khác, bấm Đặt hàng: thấy thông báo và tổng mới, tên và địa chỉ còn nguyên, bấm lần nữa thì ra đơn đúng tổng. Lặp lại khi tắt JavaScript. Kiểm tra ở 375 px, không lỗi console.

- [ ] **Step 8: Commit** `Require customers to confirm any change to the total before ordering`

---

### Task 4: Tem không mất chữ

**Files:**
- Create: `resources/js/label-pages.js` (chia trang, không đụng DOM), `resources/js/labels.js` (đo và vẽ)
- Modify: `resources/views/admin/orders/labels.blade.php`, `vite.config.js`, `package.json` (script `"test:js": "node --test \"tests/js/*.test.mjs\""`)
- Test: `tests/js/label-pages.test.mjs`, `tests/Feature/OrderLabelTest.php`

**Interfaces:**
- Produces, đợt B dùng lại cho phần xem trước tem:
  - `optionChunks(line: string): string[]`, tách sau ` | ` và `, `, giữ dấu phân cách ở cuối đoạn.
  - `paginate(chunks: {kind: 'name'|'options'|'note', text: string}[], fits: (page: chunks, index: number) => boolean): chunks[]`.
  - `layoutLabels(root: ParentNode): number`, xử lý mọi `article[data-cup]`, trả về số phần cần hơn một tem.

- [ ] **Step 1: Viết `label-pages.test.mjs`** với `fits` giả là tổng số ký tự không quá N

```js
assert.deepEqual(optionChunks('Size M | 50% Đường | Topping A, B'), ['Size M | ', '50% Đường | ', 'Topping A, ', 'B']);
```

- Đủ chỗ thì một trang.
- Không đủ thì ngắt giữa các lựa chọn, không ngắt giữa một lựa chọn vừa được một trang.
- Một đoạn dài hơn cả trang thì ngắt sau dấu cách.
- Chuỗi 300 ký tự không dấu cách thì ngắt giữa ký tự; `'🧋'.repeat(100)` không có ký tự nào bị vỡ (không chứa `�` hay nửa cặp surrogate).
- `fits` luôn trả `false` thì vẫn kết thúc.
- Với mọi trường hợp trên: nối `text` của mọi trang theo thứ tự bằng đúng đầu vào.

- [ ] **Step 2: Viết `OrderLabelTest`**

- `test_label_page_marks_every_part_of_each_cup`: đơn 2 ly cộng 1 phần có ghi chú 200 ký tự: có 3 `data-cup`, `1/3`, `3/3`, đủ 200 ký tự ghi chú, có `id="label-warning"` với `hidden`.
- `test_text_is_never_hidden_without_javascript`: kiểu mặc định của `article` không có `overflow: hidden` và `height: 30mm`; hai thuộc tính này chỉ nằm trong quy tắc `.ready article`.

- [ ] **Step 3: Chạy và thấy lỗi**

Run: `npm run test:js` và `php artisan test --filter=OrderLabelTest`
Expected: FAIL vì chưa có module và `data-cup`.

- [ ] **Step 4: Viết hai module và sửa view**

- Với mỗi ly: thử từ 9pt xuống 6pt, bước 0,25pt, để vừa một tem. Không được thì tìm số tem ít nhất, rồi dùng cỡ chữ lớn nhất cho số tem đó.
- Tem tiếp theo có mã đơn, tên món rút còn một dòng với dấu "…", phần chữ còn lại và chân tem. Tên khách ở chân tem một dòng, dài quá thì "…".
- Số thứ tự: `1/3` khi vừa một tem, `1/3 · tem 1/2` khi hơn một.
- `#label-warning`: `{n} phần cần in thêm tem.`, chỉ hiện trên màn hình, đứng trước nút In. Tem thuộc các phần đó viền 3px trên màn hình.
- Chờ `document.fonts.ready` rồi mới đo. Lớp `ready` gắn vào `body` trước khi đo. Nút In khóa tới khi xong; script lỗi thì nút vẫn bấm được và tem cao tự do, không mất chữ.

- [ ] **Step 5: Chạy lại**

Run: `npm run test:js`, `php artisan test`, `npm run build`
Expected: PASS và build sạch.

- [ ] **Step 6: Kiểm tra trên trình duyệt**

Trên bản demo, tạo đơn có: ly size L với 8 topping và ghi chú 200 ký tự; món tên 120 ký tự; món bình thường. Mở trang tem, chạy trong console:

```js
[...document.querySelectorAll('article')].every((a) => a.scrollHeight <= a.clientHeight)
```

Expected: `true`; món bình thường vẫn một tem; chữ ghép từ các tem khớp đơn; bản xem trước khi in có đúng một tem mỗi trang.
Cỡ 6pt có đọc được trên giấy hay không cần in bằng máy in tem thật. Chưa in thì ghi rõ "chưa kiểm tra trên máy in" khi báo cáo.

- [ ] **Step 7: Commit** `Continue long cup labels on a second label instead of cutting text`

---

### Task 5: Lệnh sao lưu cơ sở dữ liệu

**Files:**
- Create: `app/Console/Commands/BackupDatabase.php`
- Modify: `config/database.php` (`'dump_binary' => env('DB_DUMP_BINARY', 'mysqldump')`), `.env.example`
- Test: `tests/Feature/BackupDatabaseTest.php`

**Interfaces:**
- Produces: `php artisan shop:backup {dir}`. Thành công: mã 0, dòng cuối của output là đường dẫn tuyệt đối tới tệp. Chưa có bảng nào: mã 0, in `Chưa có bảng nào, bỏ qua sao lưu.`. Lỗi: mã 1, không để lại tệp dở.
- Tên tệp: `{database}-{Ymd-His}.sql.gz` cho MySQL, `.sqlite` cho SQLite. Quyền tệp 0600, thư mục 0700 nếu lệnh tự tạo.

- [ ] **Step 1: Viết test**

- `test_sqlite_backup_opens_and_has_the_same_rows`: cơ sở dữ liệu SQLite dạng tệp có 3 đơn; mở bản sao bằng PDO, đếm được 3.
- `test_mysql_password_never_reaches_the_command_line`: `Process::fake()`, mật khẩu `a b#"c\d`. Lệnh có `--defaults-extra-file=` đứng ngay sau tên chương trình, không chứa mật khẩu; nội dung tệp cấu hình lúc lệnh chạy đọc lại đúng mật khẩu theo quy tắc nháy kép và `\` của MySQL; tệp đó bị xóa sau khi xong, kể cả khi lệnh lỗi.
- `test_incomplete_dump_is_rejected`: dump giả không có dòng `-- Dump completed`: mã 1, thư mục đích trống.
- `test_failed_dump_reports_the_reason`: tiến trình giả trả mã 2 với stderr `Access denied`: mã 1, output có `Access denied`.
- `test_empty_database_is_skipped`.

- [ ] **Step 2: Chạy và thấy lỗi**

Run: `php artisan test --filter=BackupDatabaseTest`
Expected: FAIL, `There are no commands defined in the "shop" namespace.`

- [ ] **Step 3: Viết lệnh**

MySQL: `mysqldump --defaults-extra-file=… --single-transaction --quick --routines --triggers --hex-blob --no-tablespaces --result-file=…`, rồi nén theo luồng bằng `gzopen`, không nạp cả tệp vào bộ nhớ. SQLite: `VACUUM INTO`. Không đặt giới hạn thời gian cho tiến trình.

- [ ] **Step 4: Chạy lại, rồi thử với MySQL thật**

Run: `php artisan test --filter=BackupDatabaseTest`
Expected: PASS.

Sau đó sao lưu cơ sở dữ liệu MySQL trên máy phát triển vào thư mục tạm, nạp vào cơ sở dữ liệu mới `tra_sua_thu_khoi_phuc`, so số dòng của `orders`, `order_items`, `products`, `settings`, rồi xóa cơ sở dữ liệu thử đó. Không có MySQL thì ghi rõ là chưa thử.

- [ ] **Step 5: Commit** `Add a verified database backup command`

---

### Task 6: `deploy.sh` an toàn và tài liệu

**Files:**
- Modify: `deploy.sh`, `DEPLOYMENT.md`, `README.md` (phần nâng cấp)
- Test: `tests/deploy/deploy.test.sh`

**Interfaces:**
- Consumes: `php artisan shop:backup {dir}` từ Task 5.
- Produces: `./deploy.sh [--kiem-tra]`. Biến `BACKUP_DIR`, mặc định `$HOME/sao-luu/{tên thư mục dự án}`. Migration có chuỗi `@can-kiem-tra` trong nội dung thì buộc dùng `--kiem-tra`; đợt B dựa vào quy ước này.

- [ ] **Step 1: Viết `tests/deploy/deploy.test.sh`**

Tạo repo git tạm kèm repo gốc giả, đặt `php`, `composer`, `npm`, `sudo` giả lên đầu `PATH`; mỗi chương trình giả ghi lời gọi vào một tệp nhật ký. Mỗi trường hợp so nhật ký và mã thoát:

| Trường hợp | Kết quả phải có |
|---|---|
| Bình thường | Thứ tự `down`, `shop:backup`, `git pull`, `composer`, `npm`, `migrate`, cache, `chown`, `up`; mã 0 |
| `--kiem-tra` | Không gọi `up`; in link bí mật và `php artisan up`; mã 0 |
| Bản mới có migration `@can-kiem-tra` chưa chạy, thiếu cờ | Mã khác 0, không gọi `down`, code chưa bị kéo về |
| Migration đó đã chạy rồi, thiếu cờ | Chạy bình thường |
| Tham số lạ | Mã khác 0, không gọi `down` |
| Có tệp đã theo dõi bị sửa dở | Mã khác 0, không gọi `down` |
| Sao lưu lỗi | Không kéo code, không `up`, in bước lỗi |
| `migrate` lỗi | Không `up`; in bước lỗi và đường dẫn tệp sao lưu |
| Site đang bảo trì từ lần lỗi trước | Không gọi `down` lần nữa, dùng lại link bí mật cũ, xong thì `up` |
| Cài lần đầu, chưa có `vendor/` hoặc chưa có bảng migration | Bỏ qua kiểm tra dấu, `down` và sao lưu; vẫn chạy xong |
| Bản mới thay chính `deploy.sh` | Script đang chạy vẫn chạy hết bản cũ |

- [ ] **Step 2: Chạy và thấy lỗi**

Run: `bash tests/deploy/deploy.test.sh`
Expected: FAIL ngay trường hợp đầu, script hiện tại không gọi `down`.

- [ ] **Step 3: Viết lại `deploy.sh`**

- Bọc toàn bộ trong `main() { … }` và kết thúc bằng `main "$@"; exit`, để việc kéo bản `deploy.sh` mới không ảnh hưởng lần đang chạy.
- Thứ tự: đọc tham số, kiểm tra thư mục sạch, `git fetch`, kiểm tra dấu, bảo trì, sao lưu, kéo code, các bước hiện có theo đúng thứ tự cũ, `up`.
- Kiểm tra dấu: `git grep -l '@can-kiem-tra' '@{u}' -- database/migrations`, bỏ những tên đã có trạng thái `Ran` trong `php artisan migrate:status`. Lệnh này trả lỗi với `Migration table not found` là cài lần đầu; lỗi khác thì dừng, không coi là cài lần đầu.
- Bảo trì: `php artisan down --render="errors::503" --retry=60 --secret=…`, chuỗi bí mật sinh bằng `openssl rand -hex 16`. Đang bảo trì sẵn thì đọc `secret` trong `storage/framework/down`.
- Bẫy lỗi (`set -E`, `trap … ERR`) in tên bước, tệp sao lưu nếu có, và câu cho biết site đang bảo trì hay chưa bị đụng tới.

- [ ] **Step 4: Chạy lại**

Run: `bash tests/deploy/deploy.test.sh`
Expected: mọi trường hợp đạt, mã 0.

- [ ] **Step 5: Viết `DEPLOYMENT.md`**

- Mục 4: script làm gì, hai cách chạy, `BACKUP_DIR`, và lưu ý tệp sao lưu có tên cùng số điện thoại khách nên không để trong thư mục web hay gửi qua chat.
- Mục mới "Quay lui": lệnh khôi phục cho MySQL; hai trường hợp chưa mở bán và đã có đơn mới, đúng theo bản thiết kế.
- Ghi rõ: lần đầu đưa đợt A lên, máy chủ còn chạy `deploy.sh` cũ nên chưa có bảo trì và sao lưu; đợt A không đổi cơ sở dữ liệu nên chấp nhận được. Từ lần sau mới có đủ.

- [ ] **Step 6: Chạy toàn bộ kiểm tra**

Run: `php artisan test`, `npm run test:js`, `bash tests/deploy/deploy.test.sh`, `npm run build`
Expected: tất cả đạt.

- [ ] **Step 7: Commit** `Deploy behind maintenance mode with a backup and a manual check gate`

---

## Sau khi xong đợt A

Hai việc sau cần người có quyền trên máy chủ và máy in, không tính là đã xong nếu chưa làm:

1. Đưa lên bản demo, chạy `./deploy.sh` thêm một lần để dùng script mới, rồi tập khôi phục một lần từ tệp sao lưu. Đây là điều kiện để bắt đầu triển khai đợt B.
2. In thử tem dài trên máy in 50 × 30 mm để chốt cỡ 6pt.
