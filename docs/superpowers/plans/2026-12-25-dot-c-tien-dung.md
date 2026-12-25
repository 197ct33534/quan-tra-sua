# Đợt C: Tên đầy đủ cho khách và thao tác nhanh cho quán. Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Khách đọc được tên lựa chọn đầy đủ trong khi tem vẫn gọn; chủ quán thêm món và nhóm mới từ cái có sẵn; nhân viên tắt được lựa chọn riêng của nhiều món mà không tắt nhầm.

**Architecture:** Chữ in và chữ cho khách tách thành hai hàm trong `OrderItem`, đọc cùng JSON đã lưu, không đổi cơ sở dữ liệu. Nhân bản chỉ mở form có sẵn với dữ liệu điền trước, dùng lại toàn bộ đường lưu của đợt B. Bật tắt hàng loạt là một trang riêng nhận danh sách id đã xác nhận.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Vite 7, PHPUnit 11, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-25-lua-chon-mon-linh-hoat-design.md`, mục "Đợt C", cùng các quy tắc 4, 6, 9, 14.

## Global Constraints

- Không thêm package, không thêm migration, không đổi cấu trúc JSON trong `order_items.options`.
- Tem ly giữ nguyên từng chữ: `Size M | 50% Đường | Không đá | Topping Trân châu đen, Pudding`.
- Chữ cho khách: `Size: Vừa (M) | Đường: 50% | Không đá | Topping: Trân châu đen, Pudding`.
- Tiền, phí giao, mã giảm giá không đổi. Test cũ chỉ sửa ở chuỗi chữ hiện cho khách, liệt kê từng chỗ trong báo cáo.
- Trang món, giỏ, đặt hàng và các trang quản trị dùng được khi tắt JavaScript. Vùng chạm từ 44 px, không tràn ngang ở 360, 375 và 1440 px.
- Số câu truy vấn không tăng theo số món. Validation trong FormRequest, câu báo tiếng Việt.
- Chạy trên MySQL 8 và SQLite. Agent không kết nối MySQL đang có trên máy.
- Báo số test bằng cách so với `php artisan test --list-tests`; `--filter` của PHPUnit không phân biệt hoa thường nên lọc theo tên lớp.

## Review Focus

1. Lựa chọn có tên chứa tên nhóm hoặc trùng tên nhóm, tên có `: `, ` | `, dấu phẩy hay thẻ HTML: chữ do script vẽ phải giống hệt chữ server in. (Task 1)
2. Chủ quán đổi chữ in từ "BV" sang "GB" khi khách đang đặt: không hỏi lại khách, đơn mới in "GB", đơn cũ vẫn in "BV". (Task 1)
3. Món gốc bị sửa hoặc xóa trong lúc form "món giống" đang mở: món mới vẫn lưu được và không kéo theo id của món gốc. (Task 2)
4. Hai lựa chọn chỉ khác dấu hoặc hoa thường (`Đá`, `Da`, `đá`): không gộp chung, không bật tắt nhầm, kể cả trên MySQL. (Task 3)
5. Chủ quán đang mở form món thì nhân viên tắt hàng loạt: form cũ bị từ chối như khi tắt từng món. (Task 3)
6. Chủ quán đổi tên nhóm "Đường" thành "Đá" khi khách đang thấy `Đường: 50%`: khách phải xác nhận lại ở cả đặt hàng, thêm nhanh và trang món. (Task 1)
7. Nhân viên A mở danh sách 40 món, nhân viên B tắt một món, A bấm bật cả 40: không món nào đổi. (Task 3)

## Chia nhánh

Ba nhánh chạy song song, mỗi nhánh một worktree; Task 4 làm sau khi ghép. Chỉ Task 1 sửa `resources/js/app.js`; chỉ Task 3 sửa `routes/web.php` và `resources/js/admin.js`. `admin/option-groups/index.blade.php`: Task 2 chỉ thêm link trong hàng thao tác của mỗi nhóm, Task 3 chỉ thêm một dòng `@include` ngay trước khối "Dùng mẫu có sẵn".

---

### Task 1: Chữ cho khách

**Files:**
- Create: `resources/js/choice-line.js`, `tests/fixtures/choice-lines.json`, `tests/js/choice-line.test.mjs`, `tests/Feature/CustomerTextTest.php`
- Modify: `app/Models/OrderItem.php`, `app/Models/Product.php` (`quickAddDigest`, `pageDigest`), `app/Services/CartService.php`, `app/Services/PricingService.php`, `resources/js/app.js`
- Modify: `resources/views/products/show.blade.php`, `cart/index.blade.php` (qua `rowLine`), `checkout/index.blade.php`, `orders/show.blade.php`, `partials/quick-add.blade.php`, `partials/product-card.blade.php`, `themes/tem/home.blade.php`, `admin/orders/show.blade.php`, `admin/option-groups/_editor.blade.php` (câu nhắc)
- Giữ nguyên, chỉ thêm test: `admin/orders/labels.blade.php`, `_board.blade.php`, `list.blade.php`, `app/Services/NewOrderMessage.php`, `LabelSample.php`

**Interfaces:**
- Bill K80 (`admin/orders/print.blade.php`) đã in qua `billLines()` nên chỉ cần đổi hàm này.
- `OrderItem::customerLine(array|OrderItem $item): string` và `OrderItem::customerChoice(array $option): string` (một lựa chọn của nhóm chọn một, theo quy tắc tên nhóm). `billLines()` đổi sang chữ cho khách. `variantLine()`, `firstChoice()` giữ nguyên.
- `choice-line.js`: `customerLine(groups: {name: string, multiple: boolean, names: string[]}[]): string`, không đụng DOM.
- `choice-lines.json`: danh sách `{options: [snapshot...], customer: string, label: string}`, là nguồn chung cho cả test PHP và test JavaScript.

- [ ] **Step 1: Viết `choice-lines.json`**, ít nhất: trà sữa đủ bốn nhóm; `Không đá`; `Size tô: Tô đặc biệt`; tên có chữ in khác tên (`Bò viên` / `BV`); hai nhóm chọn nhiều liền nhau khác tên và cùng tên; tên có `: `, ` | `, `, `, `<b>`; phần phụ thu cũ có tên trống; đơn chuyển từ bản cũ có `id` và `group_id` null; món không có nhóm. Cột `label` ghi đúng chữ tem hiện nay.
- [ ] **Step 2: Viết `CustomerTextTest`**

- Mọi dòng trong fixture: `customerLine` và `variantLine` khớp hai cột.
- Món "Phở" có `Bò viên` in là `BV`: trang món, giỏ, đặt hàng, đơn của khách, tra cứu đơn, bill và chi tiết đơn của nhân viên thấy `Bò viên`, không thấy `BV`; tem, bàn đơn, danh sách đơn và tin Telegram thấy `BV`.
- Đổi riêng chữ in lúc khách đang mở trang đặt hàng, trang món hoặc thực đơn: đặt hàng, thêm món, thêm nhanh đều đi tiếp không hỏi lại. Đơn lưu chữ in mới; đơn đặt trước đó giữ chữ in cũ.
- Đổi tên lựa chọn, đổi tên nhóm (chọn một và chọn nhiều), đổi kiểu chọn: phải xác nhận lại ở trang đặt hàng; thêm nhanh từ thực đơn mở trước đó bị từ chối; trang món mở trước đó vẫn thêm được nhưng báo thực đơn vừa đổi. Nhóm chọn một báo bằng chữ cho khách: `Đường: 50% nay là Đá: 50%`; cả tên nhóm và tên lựa chọn cùng đổi thì vẫn một câu.
- Chỉ đổi thứ tự nhóm hoặc lựa chọn: không hỏi lại, thêm nhanh vẫn được.
- Bill trà sữa: dòng `Size: Vừa (M) | Đường: 50% | Không đá`, rồi `+ Trân châu đen`.
- Dòng giỏ tạo trước đợt B vẫn hiện chữ cũ như hiện nay.

- [ ] **Step 3: Chạy, thấy lỗi** — `php artisan test --filter='^Tests.Feature.CustomerTextTest::'`, `npm run test:js`
- [ ] **Step 4: Viết hai hàm PHP, module JavaScript, đổi các view và mã tóm tắt.** Mỗi lựa chọn trong mã đặt hàng và mã thêm nhanh gồm `[id, kiểu chọn, tên nhóm, tên lựa chọn]`, xếp theo id, không có chữ in. `pageDigest()` bỏ chữ in, giữ các phần còn lại. `rowChanges` so theo cùng những phần đó. Trang món: input mang `data-name` thay `data-label`, script dùng `customerLine`. So "tên chứa tên nhóm" bằng `mb_strtolower` và `toLowerCase`. Câu nhắc ở ô chữ in: `Để trống thì tem in tên lựa chọn. Chỉ nhân viên thấy chữ này; khách luôn thấy tên đầy đủ.`
- [ ] **Step 5: Sửa test cũ.** Chỉ đổi chuỗi hiện cho khách và bill; test tem, bàn đơn, Telegram không được đổi. Trường hợp `chữ in` trong `CartOptionsTest` chuyển từ "phải hỏi lại" sang "không hỏi lại".
- [ ] **Step 6: Chạy toàn bộ**, `npm run build`. Expected: PASS.
- [ ] **Step 7: Commit** `Show customers full option names and keep short text for staff`

---

### Task 2: Thêm món giống món này, nhân bản nhóm

**Files:**
- Modify: `app/Http/Controllers/Admin/ProductController.php`, `OptionGroupController.php`, `app/Services/OptionGroupWriter.php`, `resources/views/admin/products/{index,edit}.blade.php`, `resources/views/admin/option-groups/index.blade.php`
- Test: `tests/Feature/AdminCopyTest.php`

**Interfaces:**
- `GET /admin/products/create?giong={id món}` và `GET /admin/option-groups/create?tu={id nhóm}`. Id không có, sai kiểu, hoặc là nhóm riêng: 404. Không thêm route.
- `OptionGroupWriter::copy(OptionGroup $group): OptionGroup`: bản nháp chưa lưu, không mang id nào, giữ mọi cột của lựa chọn kể cả mặc định và còn / hết.

- [ ] **Step 1: Viết `AdminCopyTest`**

- Trà đào có size riêng (L đang hết, M là mặc định), Đường và Topping dùng chung với thứ tự riêng: form "giống" điền đúng danh mục, giá, kiểu ảnh, thứ tự, nhóm, trạng thái; tên, mô tả, ảnh trống; không nổi bật.
- Gửi chính form đó với tên mới: món mới có nhóm riêng của nó, id khác hẳn; món gốc, nhóm và lựa chọn của món gốc không đổi. Sửa giá size ở món mới không ảnh hưởng món gốc.
- Xóa món gốc khi form đang mở rồi mới lưu: vẫn lưu được.
- Form báo lỗi (thiếu tên): giữ những gì đã gõ, không điền lại từ món gốc.
- Nhân bản nhóm: tên `Topping (bản sao)`; tên gốc 60 ký tự thì cắt để vừa 60 mà vẫn có ` (bản sao)`; không món nào được chọn; lưu xong nhóm gốc không đổi.
- Nhân viên: không thấy hai link, mở thẳng địa chỉ thì 403.
- Ảnh không còn sót: giả lập transaction lỗi sau khi đã lưu ảnh thì thư mục ảnh trống, lưu thành công thì đúng một ảnh.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết.** Nhãn link: `Thêm món giống món này` (trang sửa), `Thêm món giống` kèm `aria-label` đủ tên món (danh sách), `Nhân bản` (nhóm). Ảnh mới lưu trong `saveProduct` được xóa khi transaction thất bại hoặc chạy lại.
- [ ] **Step 4: Chạy toàn bộ. Step 5: Commit** `Start new products and groups from existing ones`

---

### Task 3: Bật tắt lựa chọn riêng của nhiều món

**Files:**
- Create: `app/Http/Controllers/Admin/OwnOptionController.php`, `app/Http/Requests/OwnOptionRequest.php`, `app/Services/OwnOptions.php`, `resources/views/admin/own-options/{show,_summary}.blade.php`
- Modify: `routes/web.php` (nhóm `staff`), `resources/views/admin/option-groups/index.blade.php`, `resources/js/admin.js`, `OptionGroupController::index` (truyền phần gộp)
- Test: `tests/Feature/OwnOptionTest.php`

**Interfaces:**
- `GET /admin/own-options?nhom={tên nhóm}&lua_chon={tên lựa chọn}&danh_muc={id}` (`admin.own-options.show`) và `PUT /admin/own-options` (`admin.own-options.update`) nhận `group, option, danh_muc, available, ids[], version, form_end`.
- `OwnOptions::summary(): list<{group, option, available, total}>`; `OwnOptions::find(string $group, string $option, ?int $category = null): Collection<Option>` kèm nhóm, món và danh mục, xếp theo id; `OwnOptions::version(Collection $options): string` là `Digest` của mọi lựa chọn trong danh sách, mỗi cái gồm id, tên lựa chọn, tên nhóm, id và tên món, id danh mục, còn hay hết. Lấy dữ liệu bằng một truy vấn rồi gộp và so tên trong PHP bằng `===`, vì collation của MySQL coi `Đá` và `Da` là một.

- [ ] **Step 1: Viết `OwnOptionTest`**

- Trà sữa và pizza cùng có `Size · Lớn (L)`, cà phê có `Size · lớn (l)`, một món có `Cỡ · Lớn (L)`: trang gộp ra ba dòng, số `còn ở x/y món` đúng. Nhóm dùng chung không xuất hiện.
- Trang danh sách: hai danh mục thì không ô nào được chọn sẵn; một danh mục thì chọn sẵn hết. Lọc `danh_muc` chỉ còn món của danh mục đó và được chọn sẵn. Mỗi món ghi `Đang còn` hoặc `Đang hết`.
- Tắt ở hai món trà sữa: chỉ hai lựa chọn đó đổi, pizza nguyên vẹn. Câu báo `Đã tắt Lớn (L) ở 2 món: Trà đào, Trà vải.` Quá 8 món thì nêu 8 tên rồi `và {n} món nữa`.
- Chọn 4 món trong đó 1 món đã hết: `Đã tắt Lớn (L) ở 3 món: .... 1 món đã hết từ trước.` Bật thì `{n} món đang còn từ trước.` Mọi món đều ở sẵn trạng thái đó: `Không có gì thay đổi: cả 4 món đã hết từ trước.`
- Tắt lựa chọn cuối cùng của nhóm bắt buộc: thêm cảnh báo nổi bật `2 món hiện không thể đặt vì nhóm Size đã hết mọi lựa chọn: Trà đào, Trà vải.` Nhóm không bắt buộc thì không cảnh báo. Món đã không đặt được từ trước lượt này thì không tính.
- Hai nhân viên: A mở danh sách, B tắt một món (từng món, hàng loạt, hoặc chủ quán lưu form món), A bấm bật tất cả: từ chối cả lượt, món B tắt vẫn hết. Cũng từ chối khi có món mới mang lựa chọn đó, món đổi tên hay đổi danh mục. Thiếu `version` cũng từ chối. Mở lại trang rồi bấm thì được.
- Từ chối cả lượt, không đổi gì, với câu `Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.` khi: có id của nhóm dùng chung; id của lựa chọn tên khác, kể cả chỉ khác dấu hoặc hoa thường; id vừa bị xóa; lựa chọn vừa được đổi tên.
- Không chọn món nào: báo `Bạn chưa chọn món nào.` Thiếu `form_end`: câu báo form bị cắt của đợt B, không đổi gì.
- Form món đang mở từ trước bị từ chối khi lưu; mã tóm tắt của trang món và thêm nhanh đổi theo.
- Nhân viên và chủ quán dùng được; khách 403; chưa đăng nhập thì về trang đăng nhập.
- Tên không tồn tại: 404. Tên có `&`, `#`, `+`, `<b>`: link và trang vẫn đúng.
- Số truy vấn của hai trang bằng nhau với 3 và 40 món.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết.** Trong transaction (thử lại 3 lần): khóa các nhóm theo id tăng dần, đọc lại cả danh sách đúng bộ lọc `danh_muc`, so `version`, kiểm tra mọi id nằm trong danh sách đó, rồi mới cập nhật những món thực sự đổi. Bị từ chối thì về lại trang danh sách với dữ liệu mới nhất, giữ bộ lọc, không giữ các ô đã chọn. Script cập nhật số trên nút `Tắt ở {n} món` và ô chọn cả danh mục (dùng lại `tickCategory`); không có script thì nút ghi `Tắt ở các món đã chọn`.
- [ ] **Step 4: Chạy toàn bộ, build. Step 5: Commit** `Let staff switch one choice across many products after reviewing the list`

---

### Task 4: Ghép và tài liệu

- [ ] `README.md` (bảng quyền, phần sử dụng), `.cursor/rules/cart-pricing.mdc`, `.github/copilot-instructions.md`: hai cách ghi chữ, và chữ in không nằm trong mã xác nhận.
- [ ] Bỏ ghi chú "(đợt C)" ở các mục trong bản thiết kế đã làm xong.
- [ ] Chạy toàn bộ test trên SQLite, so với danh sách; chạy các lớp `CustomerTextTest`, `AdminCopyTest`, `OwnOptionTest`, `AdminOptionGroupTest`, `CartOptionsTest` trên MySQL 8 tạm.
- [ ] Trình duyệt, 375 px và 1440 px: phở có "BV"; ly trà sữa ở cả 11 giao diện; thêm món giống; nhân bản nhóm; tắt size L cho trà sữa mà pizza L vẫn bán. Tắt JavaScript rồi thử lại trang món và trang bật tắt. Không lỗi console.
- [ ] Soát độc lập toàn nhánh trước khi gộp vào `main`.
