# Đợt B: Nhóm lựa chọn linh hoạt. Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chủ quán tự tạo các câu hỏi cho từng món (size tô, cốt bánh, món thêm...) mà không sửa code, còn quán trà sữa đang chạy nâng cấp xong vẫn bán như cũ.

**Architecture:** Ba bảng mới `option_groups`, `options`, `option_group_product` thay cho size, đường, đá, cay, topping viết cứng. Một service `OptionSelection` là nơi duy nhất kiểm tra lựa chọn và tạo bản chụp JSON dùng chung cho giỏ hàng và đơn. Dữ liệu cũ được chuyển bằng một migration tự đối chiếu trước khi ghi nhận; bảng và cột cũ giữ nguyên nhưng không ai đọc nữa.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Vite 7, PHPUnit 11, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-25-lua-chon-mon-linh-hoat-design.md`, toàn bộ trừ những phần ghi đợt A và đợt C.

## Global Constraints

- Không thêm package composer hay npm. Blade, không SPA.
- Tiền là `int` VND, phụ thu từ 0 trở lên, luôn đọc từ cơ sở dữ liệu. `line = (giá món + tổng phụ thu) * số lượng`.
- Mỗi món tối đa 10 nhóm, mỗi nhóm tối đa 100 lựa chọn, tên nhóm 60 ký tự, tên lựa chọn 255, chữ in trên tem 40, `max_select` từ 1 đến 100.
- `is_default` chỉ có ở nhóm chọn một, bắt buộc, mỗi nhóm tối đa một. Mặc định hết hàng thì khách tự chọn, không bao giờ tự thay bằng lựa chọn khác.
- Chữ trên tem của quán trà sữa không đổi: `Size M | 50% Đường | Không đá | Topping Trân châu đen, Pudding`.
- Trang món, giỏ, đặt hàng dùng được khi tắt JavaScript. Validation trong FormRequest, attribute tiếng Việt.
- Số câu truy vấn ở trang chủ, thực đơn, giỏ, danh sách món admin không tăng theo số món.
- Chạy trên MySQL 8 và SQLite. Agent không được kết nối MySQL đang có trên máy; phần thử MySQL do người điều phối làm trên một máy chủ tạm.
- Không xóa bảng `product_sizes`, `toppings` và các cột cũ. Không sửa migration đã có.
- Test cũ được viết lại theo cấu trúc mới thì giữ nguyên số tiền và câu chữ mong đợi, trừ chỗ kế hoạch nêu.

## Review Focus

1. Form dài hơn giới hạn `max_input_vars` (1000) của PHP bị cắt phần đuôi mà không báo. Form quản trị: lựa chọn bị xóa oan. Trang món của khách: đơn thiếu lựa chọn không bắt buộc. Cả hai phải từ chối, không lưu gì và không điền lại form bằng dữ liệu thiếu. (Task 3, 4, 5)
2. Chủ quán gắn thêm nhóm bắt buộc, đổi "chọn nhiều" thành "chọn một" hay hạ "tối đa" trong lúc khách đang có món trong giỏ: khách được báo tên nhóm và chọn lại, không ra đơn sai. (Task 3)
3. Đơn cũ có dữ liệu lạ (topping thiếu `id` hoặc `price`, món đã xóa, `options_fee` nhỏ hơn tổng topping): chuyển được hoặc dừng và nêu mã đơn, không đoán. (Task 2)
4. Hai lựa chọn trùng tên trong một nhóm, hoặc tên chỉ khác chữ hoa: từ chối khi lưu, vì tem không phân biệt được. (Task 5)
5. Chủ quán mở form lúc 10:00, nhân viên tắt trân châu lúc 10:02, chủ quán lưu lúc 10:05: trân châu không được bật lại. (Task 5)
6. Chai nước không có nhóm nào: trang món, thêm nhanh, tem, bill, đặt lại đều chạy, không có dòng trống hay dấu ` | ` thừa. (Task 3, 4)

## Thứ tự và chia nhánh

| Nhánh | Task | Bắt đầu khi |
|---|---|---|
| Nền | 1 | Ngay |
| Dữ liệu | 2 | Xong 1 |
| Bán hàng | 3, rồi 4 | Xong 1 |
| Quản trị | 5, rồi 6 | Xong 1 |
| Ghép | 7 | Xong 2, 4, 6 |

Ba nhánh giữa chạy song song, mỗi nhánh một worktree. Task 6 làm sau Task 5 nên được sửa tiếp các tệp của Task 5. Ngoài ra, chỉ Task 5 sửa `routes/web.php`, `resources/js/admin.js` và `layouts/admin.blade.php`; chỉ Task 4 sửa `resources/js/app.js`.

Test cũ có hai nhánh cùng cần sửa thì chia theo hàm: nhánh quản trị chỉ xóa `ShopFeaturesTest::test_admin_manages_sizes_without_reintroducing_defaults` (thay bằng `AdminOptionGroupTest`) và chỉ sửa các dòng gọi trang topping trong `AdminAccessTest`. Mọi hàm còn lại trong hai tệp đó thuộc nhánh bán hàng. `DemoSeederTest` và `DemoOrdersCommandTest` thuộc Task 7.

---

### Task 1: Bảng, model và quy tắc chọn

**Files:**
- Create: `database/migrations/2026_12_26_000001_create_option_groups.php`, `app/Models/OptionGroup.php`, `app/Models/Option.php`, `app/Services/OptionSelection.php`, `config/option_presets.php`, `tests/Concerns/BuildsOptions.php`
- Modify: `app/Models/Product.php` (chỉ thêm; phần cũ để Task 7 gỡ)
- Test: `tests/Feature/OptionSelectionTest.php`

**Interfaces, mọi task sau dùng:**
- Bảng đúng như mục "Dữ liệu" của bản thiết kế. `option_groups.product_id` cascade theo món; `options.option_group_id` cascade theo nhóm; `option_group_product` cascade cả hai chiều. `products.image_style` string mặc định `default`; `order_items.options` JSON null.
- `OptionGroup`: `options()` xếp theo `sort_order, id`; `products()` kèm pivot `sort_order`; scope `shared()` (`product_id` null).
- `Option`: `printLabel(): string` là `label`, trống thì `name`.
- `Product`:
  - `optionGroups()` xếp theo pivot `sort_order`, rồi id nhóm. Mọi hàm dưới đây dùng quan hệ đã nạp `optionGroups.options`, không tự truy vấn thêm.
  - `defaultSelection(): list<snapshot>`: mặc định còn bán của các nhóm chọn một, bắt buộc.
  - `canQuickAdd(): bool`: mọi nhóm bắt buộc đều là chọn một và có mặc định còn bán.
  - `blockedGroup(): ?OptionGroup`: nhóm bắt buộc đầu tiên không còn lựa chọn nào bán được.
  - `displayPrice(): int` và `hasFromPrice(): bool` theo quy tắc 12.
  - `quickAddDigest(): ?string`: `Digest::of([id món, tên món, displayPrice, các mặc định xếp theo id, mỗi cái gồm id, tên, chữ in])`, null khi không thêm nhanh được.
- `OptionSelection`:
  - `resolve(Product $product, array $optionIds): list<snapshot>`. Snapshot: `{group_id, group, multiple, id, name, label, price}`, xếp theo thứ tự nhóm rồi thứ tự lựa chọn. Sai thì ném `InvalidArgumentException`.
  - `fillDefaults(Product $product, array $optionIds): array{ids: list<int>, filled: bool}`, chỉ thêm mặc định cho nhóm chọn một, bắt buộc đang trống. Dành riêng cho đặt lại đơn.
- `config('option_presets')`: khóa `size`, `duong`, `da`, `do-cay`; mỗi mẫu có `name, is_multiple, is_required, max_select, sort_order, options[{name, label, price, is_default}]`. Size: Nhỏ (S) 0, Vừa (M) 5000, Lớn (L) 10000, chữ in `Size S/M/L`. Thứ tự 10, 20, 30; độ cay 10.
- `BuildsOptions` (trait cho test): `asDrink(Product $p, array $toppings = []): Product` gắn Size riêng, Đường, Đá và Topping dùng chung (`['Kem' => 5000]`); `asSnack(Product $p): Product` gắn Độ cay; `pick(Product $p, array $labels): list<int>` tìm theo chữ in, nhóm bắt buộc không nêu thì lấy mặc định; `optionInput(Product $p, array $ids): array` trả dữ liệu form `['options' => [group_id => id hoặc [ids]]]`.

- [ ] **Step 1: Viết `OptionSelectionTest`**

- `resolve` trả đúng thứ tự khi id gửi ngược thứ tự, và đúng hình dạng snapshot.
- Các câu lỗi, đúng từng chữ:
  - `Size: bạn chưa chọn.`
  - `Size: chỉ được chọn một.`
  - `Topping: chọn tối đa 3.`
  - `Lựa chọn của món Trà đào vừa thay đổi. Bạn chọn lại giúp quán nhé.` cho id đã hết, đã xóa, thuộc nhóm không gắn với món, thuộc nhóm riêng của món khác.
- Món không có nhóm: `resolve` với `[]` trả `[]`; `canQuickAdd` đúng; `displayPrice` là giá món.
- Mặc định hết: `canQuickAdd` sai, `defaultSelection` không chứa nhóm đó, `displayPrice` cộng mức phụ thu thấp nhất còn bán, `hasFromPrice` đúng.
- Nhóm "chọn nhiều, bắt buộc": `canQuickAdd` sai, `displayPrice` cộng mức thấp nhất, `hasFromPrice` đúng.
- `quickAddDigest` đổi khi: đổi mặc định sang lựa chọn cùng giá; đổi tên hay chữ in của mặc định (Vani thành Chocolate, cùng id, cùng giá); đổi tên món. Không đổi khi chỉ đổi thứ tự nhóm hay lựa chọn.
- Nạp 50 món kèm nhóm rồi gọi mọi hàm: không phát sinh truy vấn nào thêm.
- Xóa món thì nhóm riêng và lựa chọn của nó mất theo; nhóm dùng chung còn nguyên.

- [ ] **Step 2: Chạy, thấy lỗi thiếu class** — `php artisan test --filter=OptionSelectionTest`
- [ ] **Step 3: Viết migration, model, service, config, trait**

`down()` ném `RuntimeException` khi còn dòng đơn có `options` khác null và khác `[]` mà `size, sugar, ice, spice` đều null và `toppings` null hoặc `[]` (đơn đặt sau nâng cấp). Câu báo nói rõ các đơn đó sẽ mất chi tiết và chỉ tới mục Quay lui trong `DEPLOYMENT.md`.

- [ ] **Step 4: Chạy lại** — `php artisan test`. Expected: PASS toàn bộ, test cũ không đổi. Thêm test `down()` từ chối và `down()` chạy được khi chưa có đơn mới.
- [ ] **Step 5: Commit** `Add option groups, options and selection rules`

---

### Task 2: Chuyển dữ liệu cũ

**Files:**
- Create: `database/migrations/2026_12_26_000002_convert_options.php`
- Test: `tests/Feature/ConvertOptionsTest.php`

**Interfaces:**
- Consumes: chỉ các bảng của Task 1. Migration dùng query builder và tự mang cách in cũ, không gọi model, service hay config của ứng dụng, để chạy đúng dù code về sau đổi.

- [ ] **Step 1: Viết `ConvertOptionsTest`**

Test nạp dữ liệu vào bảng cũ rồi gọi `up()` của migration. Dữ liệu mẫu: đồ uống có size không theo S/M/L, đồ uống chưa có size, món ăn, topping đang tắt, topping đã xóa nhưng còn trong đơn cũ, đơn đời đầu chỉ có size, đơn có món đã xóa.

- `test_every_old_row_prints_the_same_label`: so chữ của từng dòng đơn với chuỗi mong đợi viết sẵn trong test, gồm dòng đời đầu (`Size M`), 0% đường (`Không đường`), nhiều topping, món cay.
- `test_groups_match_the_old_menu`: đúng bảng chuyển đổi trong bản thiết kế: tên, chữ in, giá, thứ tự 10/20/30/40, bắt buộc, mặc định, còn hay hết. Topping xếp theo tên.
- `test_surcharges_add_up_to_what_was_charged`: tổng `price` trong JSON bằng `options_fee` ở mọi dòng, kể cả khi giá size hiện tại khác lúc bán.
- `test_missing_options_get_a_null_id`: topping đã xóa, size đã xóa, món đã xóa có `id` null nhưng còn tên và giá.
- `test_image_style_follows_has_options`.
- `test_topping_without_price`: phần còn lại của `options_fee` bằng 0 thì chắc chắn giá là 0, chuyển được và được đếm riêng trong bảng tóm tắt. Khác 0 thì không biết tiền thuộc size hay topping: dừng, nêu mã đơn, không đoán.
- `test_mismatch_rolls_everything_back`: một dòng có `options_fee` nhỏ hơn tổng topping: ném lỗi có mã đơn; ba bảng mới trống, `order_items.options` vẫn null; sửa dòng đó rồi chạy lại thì xong.
- `test_empty_shop_creates_nothing`.
- `test_old_columns_and_updated_at_are_untouched`.
- `test_rollback_with_new_orders_keeps_everything`: chạy thật bằng lệnh artisan: `migrate`, tạo đơn theo cấu trúc mới, `migrate:rollback --step=2` bị từ chối, hai migration vẫn còn trong lịch sử, `migrate` chạy lại không làm gì; nhóm, lựa chọn, đơn cũ và đơn mới không đổi một dòng nào.
- `test_rollback_without_new_orders_can_be_repeated`: `migrate`, `migrate:rollback --step=2`, `migrate` lại: kết quả giống lần đầu, không trùng nhóm.
- `test_second_conversion_is_refused`: xóa dòng lịch sử của migration này rồi gọi `up()` lần nữa: từ chối, không thêm nhóm, không ghi đè đơn.
- `test_migration_is_marked_for_manual_check`: nội dung tệp có `@can-kiem-tra`.

- [ ] **Step 2: Chạy, thấy lỗi** — `php artisan test --filter=ConvertOptionsTest`
- [ ] **Step 3: Viết migration**

- Tự mở `DB::transaction`, vì MySQL không bọc migration trong transaction. Duyệt đơn bằng `chunkById(500)`.
- `up()` từ chối ngay khi `option_groups` đã có dòng hoặc đã có `order_items.options` khác null.
- Topping thiếu `id` thì `id` null. Thiếu `price` thì theo `test_topping_without_price`. Phụ thu size là phần còn lại của `options_fee`. Số còn lại âm, hoặc khác 0 mà dòng không có size: dừng, nêu mã đơn và tên món.
- Trước khi kết thúc transaction, đọc lại từ cơ sở dữ liệu và đối chiếu đúng ba nhóm trong mục "Tự đối chiếu" của bản thiết kế. In bảng tóm tắt: số món, số đơn, số dòng đơn, tổng tiền, số nhóm, số lựa chọn, số dòng có lựa chọn không còn tồn tại, số dòng có topping thiếu giá.
- `down()` tự kiểm tra đơn mới bằng đúng điều kiện của migration 000001 và từ chối trước tiên. Để trống thì Laravel xóa nó khỏi lịch sử dù 000001 từ chối ngay sau đó, và lần `migrate` sau sẽ chuyển dữ liệu lần nữa. Không có đơn mới thì xóa dữ liệu trong ba bảng, đặt lại `order_items.options` và `image_style`, tất cả trong một transaction.

- [ ] **Step 4: Chạy lại** — `php artisan test`. Expected: PASS.
- [ ] **Step 5: Đo với dữ liệu lớn** trên SQLite tạm: 10.000 đơn, 20.000 dòng. Expected: dưới 60 giây, bộ nhớ dưới 128 MB. Ghi số đo vào báo cáo.
- [ ] **Step 6: Commit** `Convert sizes, levels, spice and toppings into option groups`

---

### Task 3: Giỏ hàng, đặt hàng và các nơi in đơn

**Files:**
- Modify: `app/Services/CartService.php`, `app/Services/PricingService.php`, `app/Models/OrderItem.php`, `app/Http/Controllers/CartController.php`, `CheckoutController.php`, `OrderController.php`, `app/Http/Requests/CartItemRequest.php`
- Modify: `resources/views/admin/orders/print.blade.php`, `list.blade.php`; `app/Http/Controllers/Admin/OrderController.php` (cột nạp ở danh sách)
- Modify: các test cũ gọi size, đường, đá, cay, topping qua giỏ hoặc đơn
- Test: `tests/Feature/CartOptionsTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `CartService::add(Product $product, int $quantity = 1, array $optionIds = [], ?string $replace = null): list<change>`.
  - Dòng giỏ: `product_id, name, image_url, base_price, options, options_fee, unit_price, quantity, line_total, note`. Khóa dòng: md5 của id món và các id lựa chọn đã sắp xếp.
  - `OrderItem::variantLine(array|OrderItem $item): string` chỉ đọc `options`.
  - `OrderItem::billLines(): list<string>`: một dòng cho các nhóm chọn một, rồi `+ {chữ in}` cho từng lựa chọn của nhóm chọn nhiều.
  - `OrderItem::firstChoice(): ?string`: chữ in của lựa chọn đầu tiên nếu nhóm đó là chọn một.
  - Dữ liệu gửi lên: `options[{group_id}]` hoặc `options[{group_id}][]`, `form_end` (input ẩn cuối form trang món), và `defaults` (mã của `Product::quickAddDigest()`, chỉ form thêm nhanh gửi).

- [ ] **Step 1: Viết `CartOptionsTest`**

- Cùng lựa chọn gửi khác thứ tự thì gộp dòng; khác một lựa chọn thì thành hai dòng.
- Form trang món thiếu nhóm bắt buộc, không có `defaults`: lỗi `Size: bạn chưa chọn.`, giỏ không đổi. Dữ liệu kiểu cũ (`size=M&sugar=50`) cũng không thêm được món.
- Không có `form_end` và không có `defaults`: từ chối với câu `Trang chưa gửi đủ lựa chọn. Bạn tải lại trang rồi chọn lại giúp quán nhé.`, giỏ không đổi, không giữ lại dữ liệu thiếu trong `old()`. Có test chạy thật qua `php -S` với hơn 1.000 lựa chọn, vì chỉ PHP thật mới cắt form.
- Thêm nhanh: `defaults` đúng thì thêm mặc định. Không khớp vì đổi giá, vì đổi mặc định cùng giá (vani sang chocolate), vì đổi tên mặc định, hoặc vì mặc định vừa hết: 422, câu `Giá hoặc lựa chọn của món này vừa đổi, bạn xem lại giúp quán nhé.`, JSON có `url` trang món; không JSON thì chuyển về trang món. Giỏ không đổi.
- Trong lúc món nằm trong giỏ, lần lượt: gắn thêm nhóm bắt buộc, đổi chọn nhiều thành chọn một, hạ "tối đa", tắt lựa chọn, xóa lựa chọn, gỡ nhóm. Mỗi trường hợp: không ra đơn, thông báo nêu tên món, trang giỏ vẫn mở được.
- Đổi tên nhóm chọn nhiều, tên lựa chọn hoặc chữ in: khách phải xác nhận lại, thông báo nêu tên cũ và mới. Chỉ đổi thứ tự nhóm: không hỏi lại.
- Dòng giỏ tạo trước nâng cấp (không có khóa `options`): trang giỏ mở được, đặt hàng thì báo chọn lại đúng món đó.
- Đặt lại: đơn cũ có `id` null thì bỏ qua và nêu tên; đơn đời đầu chỉ có size thì lấy mặc định đường, đá và báo `Bạn xem lại {tên món} trong giỏ, quán có thêm lựa chọn mới.`; thiếu nhóm "chọn nhiều, bắt buộc" thì bỏ qua.
- Món không có nhóm: `variantLine` là `''`, `billLines` là `[]`; bill, tem, danh sách, Telegram không có dòng trống.
- Đơn lưu `options` JSON, các cột cũ null. Sửa hay xóa nhóm sau đó không đổi chữ trên đơn.
- Giỏ 1 dòng và 10 dòng có cùng số truy vấn.

- [ ] **Step 2: Chạy, thấy lỗi**
- [ ] **Step 3: Viết lại các phần trên**

- `CartItemRequest::prepareForValidation` bỏ giá trị trống và gộp `options` thành danh sách id; rule `options` là mảng tối đa 1000, `options.*` số nguyên không trùng, `defaults` chuỗi 64 ký tự.
- `refresh()` dựng lại dòng bằng `OptionSelection::resolve`, bắt `InvalidArgumentException` thành `error` có tên món. `rowChanges` so theo id lựa chọn: tên món, tên nhóm chọn nhiều, chữ in, đơn giá.
- Mã xác nhận gồm các lựa chọn xếp theo id (id, tên nhóm nếu chọn nhiều, chữ in), để đổi thứ tự hiển thị không làm khách phải xác nhận lại.

- [ ] **Step 4: Sửa test cũ** bằng `BuildsOptions`. Số tiền và câu chữ mong đợi giữ nguyên, trừ bill K80: `100% đường (chuẩn)` thành `100% Đường`, và các test hằng số mức đường, đá, cay được thay bằng test nhóm.
- [ ] **Step 5: Chạy lại** — `php artisan test`. Expected: PASS, trừ những test trang món và thẻ món thuộc Task 4; liệt kê tên chúng trong báo cáo.
- [ ] **Step 6: Commit** `Sell products through option groups in the cart, checkout and printed orders`

---

### Task 4: Trang món, thực đơn và các giao diện

**Files:**
- Modify: `resources/views/products/show.blade.php`, `resources/views/partials/quick-add.blade.php`, `product-card.blade.php`, `resources/js/app.js`, `resources/views/layouts/search-schema.blade.php`, `layouts/app.blade.php:16`, `home.blade.php`, mọi `themes/*/card.blade.php` có in giá, `themes/{tem,dem-pho,hong-tra,kem-tuyet,nang-pho,tran-chau-no}/home.blade.php`
- Modify: `app/Http/Controllers/HomeController.php`, `MenuController.php`, `ProductController.php` (nạp `optionGroups.options` thay `sizes`)
- Create: `resources/views/partials/price.blade.php`
- Test: `tests/Feature/ProductOptionsPageTest.php`; sửa `OrderFlowTest`, `SearchTest`, `ThemeTest`, `ShopFeaturesTest` ở phần trang món

**Interfaces:**
- Consumes: Task 1 (`Product`), Task 3 (dữ liệu gửi lên, `variantLine`).
- Produces: `partials.price` nhận `$product`, in `Từ ` trước giá khi `hasFromPrice()`.

- [ ] **Step 1: Viết `ProductOptionsPageTest`**

- Bánh kem có nhóm "Cốt bánh": không có chữ "cay", "đường", "đá". Chai nước: không có `fieldset` nào, vẫn mua được.
- Mặc định được chọn sẵn dù không đứng đầu. "Để khách tự chọn" hoặc mặc định đã hết: không ô nào được chọn, ô radio có `required`.
- Nhóm không bắt buộc, chọn một: có ô "Không chọn", được chọn sẵn. Lựa chọn đã hết không hiện.
- Chữ gợi ý: `(chọn bao nhiêu cũng được)`, `(tối đa 3)`, `(chọn ít nhất 1)`, `(chọn 1 đến 3)`.
- Nhóm bắt buộc hết sạch: câu `Món này tạm chưa có lựa chọn cho Size. Bạn gọi quán giúp nhé.`, nút mua khóa, thực đơn không có nút thêm nhanh.
- Sửa món trong giỏ (`?edit=`) và khi form báo lỗi: giữ đúng lựa chọn khách đã chọn.
- Thẻ món của cả 11 giao diện: có giá đúng `displayPrice()`, có `Từ` khi cần, nút thêm nhanh hoặc link "Chọn" đúng theo `canQuickAdd()`.
- Dữ liệu tìm kiếm và `og:title` dùng `displayPrice()`; món bị chặn thì không có `offers`.
- Trang chủ và thực đơn: số truy vấn bằng nhau với 5 và 50 món.

- [ ] **Step 2: Chạy, thấy lỗi**
- [ ] **Step 3: Viết lại trang món và script**

- `form_end` là input ẩn cuối cùng trong form, sau mọi lựa chọn và ô số lượng.
- Mỗi nhóm là `<fieldset data-group="{tên}" data-multiple data-max>`; input mang `data-fee`, `data-label`. Script dựng dòng tem từ các fieldset theo đúng quy tắc của `variantLine()`, đủ "tối đa" thì khóa các ô còn lại. Nhóm bắt buộc chọn nhiều được kiểm tra ở server.
- Thêm nhanh bị từ chối thì khung thông báo có link "Xem món" tới `url` server trả về, thay cho "Xem giỏ".

- [ ] **Step 4: Sửa các giao diện** đúng theo mục "Những chỗ phải sửa theo" của bản thiết kế: `image_style` thay `has_options`; Nắng Phố có kiểu `default`; dòng dưới giá và link "Tùy chọn" theo nhóm có phụ thu. Tem dùng `defaultSelection()`. Trân Châu Nổ: câu giới thiệu và hai bước giữa chỉ nhắc size, đường, đá, topping khi thực đơn có nhóm mang tên đó; không thì `Chọn đúng ý bạn, quán làm đúng vậy.` và `Chỉnh theo ý` / `Chọn thêm nếu thích`.
- [ ] **Step 5: Chạy lại** — `php artisan test`, `npm run build`. Expected: PASS toàn bộ.
- [ ] **Step 6: Commit** `Render product choices and prices from option groups`

---

### Task 5: Trang quản trị nhóm và món

**Files:**
- Create: `app/Http/Controllers/Admin/OptionGroupController.php`, `app/Http/Requests/OptionGroupRequest.php`, `app/Services/OptionGroupWriter.php`, `resources/views/admin/option-groups/{index,create,edit,_form,_editor,_option}.blade.php`
- Modify: `app/Http/Controllers/Admin/ProductController.php`, `app/Http/Requests/ProductRequest.php`, `AvailabilityRequest.php`, `resources/views/admin/products/{_form,index}.blade.php`, `resources/js/admin.js`, `resources/views/layouts/admin.blade.php:18`, `routes/web.php`
- Delete: `app/Http/Controllers/Admin/ToppingController.php`, `app/Http/Requests/ToppingRequest.php`, `resources/views/admin/toppings/`, `resources/views/admin/products/size.blade.php`
- Test: `tests/Feature/AdminOptionGroupTest.php`; sửa `AdminAccessTest`, `ShopFeaturesTest` ở phần size và topping

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `OptionGroupWriter::save(OptionGroup $group, array $data): OptionGroup`, dùng cho cả nhóm dùng chung và nhóm riêng. Cập nhật lựa chọn theo id, tạo mới dòng không có id, xóa dòng không gửi lên.
  - Route `admin.option-groups.*` (trừ `show`), `admin.options.availability` (`POST /admin/options/{option}/availability`, trường `available`). `/admin/toppings` chuyển hướng 301 sang trang mới.
  - Form nhóm: `name, is_multiple, is_required, max_select, sort_order, default, options[k][id|name|label|price|is_available|sort_order], products[], version, form_end`. `default` là khóa `k` hoặc trống.
  - Form món: `image_style, groups[{id}][on|sort_order], own[g][...như form nhóm...], version, form_end`.
  - `OptionGroupWriter::version(OptionGroup $group): string` và `Product::formVersion(): string`: mã của mọi thứ form đó ghi đè, gồm trạng thái còn / hết. Không thêm cột.
  - `_editor.blade.php` nhận `$prefix` và `$group`, dùng chung cho hai form.

- [ ] **Step 1: Viết `AdminOptionGroupTest`**

- Chủ quán tạo "Cốt bánh" có vani đứng thứ hai và là mặc định, gắn cho hai món. Sửa tên một lựa chọn: id giữ nguyên. Bỏ một lựa chọn: chỉ dòng đó mất.
- Id lựa chọn thuộc nhóm khác, nhóm riêng của món khác, nhóm dùng chung gửi trong `own`: từ chối, không đổi gì.
- `form_end` thiếu: từ chối cả hai form với câu `Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.`, dữ liệu trong cơ sở dữ liệu nguyên vẹn. Trang mở lại lấy từ cơ sở dữ liệu, không lấy phần dữ liệu thiếu từ `old()`, và bấm lưu ngay sau đó không làm mất lựa chọn nào.
- Mở form nhóm, nhân viên tắt một lựa chọn, rồi lưu form: từ chối với câu `Nhóm này vừa được người khác cập nhật. Bạn tải lại để tránh ghi đè thay đổi nhé.`, lựa chọn vẫn hết. Hai chủ quán cùng sửa một nhóm: người sau bị từ chối. Form món cũng vậy (`Món này vừa được...`), kể cả khi nhân viên vừa tắt món. Thiếu `version` khi sửa cũng từ chối.
- Tên lựa chọn trùng trong nhóm (không phân biệt hoa thường, khoảng trắng đầu cuối), nhóm không có lựa chọn nào, quá 100 lựa chọn, `max_select` ở nhóm chọn một, món vượt 10 nhóm: báo lỗi đúng ô.
- Mặc định ở nhóm chọn nhiều hoặc không bắt buộc: bị bỏ khi lưu.
- Gắn nhóm vào món: pivot nhận `sort_order` của nhóm. Lưu lại nhóm với thứ tự khác: thứ tự ở món đã gắn giữ nguyên. Bỏ chọn món: gỡ đúng món đó.
- Xóa nhóm đang gắn 2 món: từ chối, câu có `2 món`. Gỡ hết rồi xóa được.
- Nhân viên: xem trang, bật tắt lựa chọn dùng chung được; tạo, sửa, xóa nhóm và bật tắt lựa chọn riêng thì 403. Khách: 403.
- Bấm mẫu có sẵn (`?mau=size`): form điền sẵn, chưa lưu gì.
- Form sửa nhóm có `Thay đổi này ảnh hưởng đến 2 món`.
- Tạo món mới không có nhóm: lưu được, không tự sinh size.
- Danh sách món: món bị chặn hiện `{tên nhóm}: hết lựa chọn, khách chưa mua được`. Số truy vấn bằng nhau với 1 và 15 món.

- [ ] **Step 2: Chạy, thấy lỗi**
- [ ] **Step 3: Viết controller, request, writer, view**

- `form_end` là input ẩn nằm cuối form. So `version` trong transaction sau khi khóa dòng nhóm hoặc món. Bị từ chối vì `form_end` hay `version` thì mở lại trang sửa với dữ liệu mới nhất. Lưu món và các nhóm riêng trong cùng một transaction.
- Mỗi dòng lựa chọn cho xem giá bán như ô "Giá bán" hiện nay. Nút thêm, bỏ dòng dùng `<template>` như form size hiện nay. Không có JavaScript thì vẫn sửa và lưu được các dòng đang có.
- Bỏ một lựa chọn đã lưu của nhóm đang gắn với món thì hỏi lại trước khi gửi.
- "Áp dụng cho" chia theo danh mục, có ô chọn cả danh mục, chỉ hiện ở nhóm dùng chung.

- [ ] **Step 4: Chạy lại** — `php artisan test`, `npm run build`. Expected: PASS.
- [ ] **Step 5: Commit** `Let owners manage option groups and per-product choices`

---

### Task 6: Xem trước tem

**Files:**
- Create: `app/Services/LabelSample.php`
- Modify: `app/Http/Controllers/Admin/OptionGroupController.php`, `routes/web.php`, `resources/views/admin/option-groups/_form.blade.php`, `resources/views/admin/products/_form.blade.php`, `resources/js/admin.js`
- Test: `tests/Feature/LabelPreviewTest.php`

**Interfaces:**
- Consumes: view `admin.orders.labels` và `resources/js/labels.js` của đợt A, giữ nguyên hai tệp này; tên trường form của Task 5.
- Produces: `POST /admin/label-preview` (`admin.label-preview`, chỉ chủ quán), nhận dữ liệu form chưa lưu, trả trang tem với một ly mẫu. Không ghi gì vào cơ sở dữ liệu.

- [ ] **Step 1: Viết `LabelPreviewTest`**

- Nhóm chọn một: lấy chữ in dài nhất. Nhóm chọn nhiều tối đa 2: lấy 2 lựa chọn dài nhất. Không giới hạn: lấy 3, header `X-Label-Note` là `Tem mẫu với 3 lựa chọn Topping` (mã hóa `rawurlencode`).
- Form món gửi cả nhóm dùng chung đang chọn và nhóm riêng chưa lưu: tem có đủ, đúng thứ tự.
- Tên có `<script>`: hiện thành chữ. Form trống hoặc sai kiểu dữ liệu: vẫn trả tem, không lỗi 500.
- Số bản ghi các bảng không đổi. Nhân viên: 403.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết**

Trang admin gửi form bằng `fetch`, đặt HTML trả về vào `iframe srcdoc` khổ 50 × 30 mm phóng to, chờ `labels.js` trong khung chạy xong rồi đếm `article`. Ghi `Vừa 1 tem` hoặc `Cần 2 tem, nên đặt chữ in ngắn hơn`, kèm nội dung `X-Label-Note` nếu có. Tự cập nhật sau khi ngừng gõ 500 ms; lỗi mạng thì ẩn khung, không chặn việc lưu.

- [ ] **Step 4: Chạy lại** — `php artisan test`, `npm run test:js`, `npm run build`. Expected: PASS.
- [ ] **Step 5: Commit** `Preview the longest cup label while editing options`

---

### Task 7: Dữ liệu demo, dọn phần cũ, tài liệu

**Files:**
- Modify: `database/seeders/DemoSeeder.php`, `app/Models/Product.php`, `app/Models/OrderItem.php`, `README.md`, `DEPLOYMENT.md`, `.cursor/rules/cart-pricing.mdc`, `.cursor/rules/project-core.mdc`, `.cursor/rules/laravel-php.mdc`, `.github/copilot-instructions.md`
- Delete: `app/Models/ProductSize.php`, `app/Models/Topping.php`
- Test: `tests/Feature/DemoSeederTest.php`, `DemoOrdersCommandTest.php`, `tests/Feature/OptionQueryCountTest.php`

- [ ] **Step 1: Sửa test demo trước**: dòng đơn mẫu khớp công thức tiền theo `options`; `demo:orders` chạy trên thực đơn tự tạo gồm món không nhóm, món bị chặn (bỏ qua) và nhóm "chọn nhiều, bắt buộc"; chạy hai lần cho cùng số đơn; tạo cùng dữ liệu với cùng thời điểm.
- [ ] **Step 2: Viết lại `DemoSeeder`** bằng `config('option_presets')` và một nhóm Topping dùng chung. Mọi đơn mẫu lấy lựa chọn qua `OptionSelection::resolve`. Danh mục đồ uống `image_style = cup`, món ăn `plate`.
- [ ] **Step 3: Gỡ phần cũ**: `Product::sizes()`, `sizeFee()`, `seedDefaultSizes()`, hook `saved`, `has_options` trong `fillable`/`casts`; hằng số và hàm nhãn đường, đá, cay trong `OrderItem`; model `ProductSize`, `Topping`.

Run: `git grep -nE "has_options|sizeFee|SUGAR_LEVELS|ICE_LEVELS|SPICE_LEVELS|ProductSize|Topping::|->sizes" -- app resources routes config database/seeders`
Expected: không có dòng nào.

- [ ] **Step 4: Tài liệu.** `DEPLOYMENT.md` thêm mục cho bản này: đợt A phải có trên máy chủ và đã tập khôi phục; chạy thử migration trên một bản sao cơ sở dữ liệu trước; `./deploy.sh --kiem-tra`; đọc bảng đối chiếu; đặt thử một đơn, xem tem và bill, đặt lại một đơn cũ; `php artisan up`. Nói rõ khách đang có món trong giỏ sẽ phải chọn lại. Các tệp quy tắc mô tả nhóm lựa chọn thay cho size, đường, đá, cay, topping.
- [ ] **Step 5: Chạy toàn bộ**: `php artisan test`, `npm run test:js`, `bash tests/deploy/deploy.test.sh`, `npm run build`. Expected: tất cả đạt.
- [ ] **Step 6: Commit** `Seed demo data with option groups and remove the old option code`

---

## Kiểm tra sau khi ghép (người điều phối làm)

1. **MySQL 8 tạm:** lấy code `main` trước đợt B, migrate, seed 600 đơn mẫu, ghi lại chữ trên tem và tổng phụ thu của mọi dòng đơn. Chuyển sang code đợt B, chạy `migrate`. So lại từng dòng, và đọc bảng đối chiếu. Chạy `ConvertOptionsTest` với kết nối MySQL đó.
2. **Trình duyệt, bản demo, 375 px và 1440 px:** tạo tô phở (Size tô; Thêm topping, tối đa 3) và bánh kem 7 nhóm có cốt vani là mặc định; đặt hàng, xem tem, bill, bàn đơn, đặt lại. Thử cả 11 giao diện. Chữ tem trên trang món khớp chữ trong giỏ. Không có lỗi console.
3. **Tắt JavaScript:** chọn món, sửa món, đặt hàng.
4. **Soát độc lập** toàn nhánh trước khi gộp vào `main`.

Triển khai lên quán thật chỉ sau khi đợt A đã chạy ổn trên Ubuntu và đã tập khôi phục.
