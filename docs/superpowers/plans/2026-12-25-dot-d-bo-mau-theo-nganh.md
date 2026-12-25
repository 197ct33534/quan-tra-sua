# Đợt D: Bộ mẫu thực đơn theo ngành. Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Từ quán trống, chủ quán chọn ngành, xem trước, sửa giá và bấm một nút là có danh mục, món và nhóm lựa chọn để bán.

**Architecture:** Mẫu là file cấu hình. `MenuDraft` dựng món chưa lưu từ mẫu, từ thực đơn quán đang có và từ những gì chủ quán chọn; trang xem trước và bước lưu cùng dùng nó, nên giá và tình trạng chủ quán thấy là do chính các hàm của trang bán hàng tính ra. Lưu qua `OptionGroupWriter` trong một giao dịch, bên trong một khóa chung của cả quán.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Vite 7, PHPUnit 11, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-25-bo-mau-theo-nganh-design.md`. Kế hoạch này không chép lại câu chữ trong đó; câu báo, nhãn và nội dung sáu mẫu lấy nguyên văn từ thiết kế.

## Global Constraints

- Không thêm package, migration, bảng hay cột.
- Mẫu không sửa, xóa, bật tắt hay gắn thêm gì vào danh mục, món, nhóm đang có.
- Tiền là int VND. Validation trong FormRequest, câu báo tiếng Việt.
- Chỉ chủ quán. Mọi route mới nằm trong nhóm `admin`.
- Dùng được khi tắt JavaScript. Vùng chạm từ 44 px, không tràn ngang ở 360, 375 và 1440 px.
- Số câu truy vấn của trang xem trước và trang Món không tăng theo số món.
- Chạy trên MySQL 8 và SQLite; so tên trong PHP, không dựa vào collation. Agent không kết nối MySQL đang có trên máy.
- Báo số test bằng cách so với `php artisan test --list-tests`; lọc theo tên lớp `^Tests.Feature.TênLớp::`.

## Review Focus

1. Mẫu đi thẳng vào `OptionGroupWriter::save()`: mọi lựa chọn thành hết hàng, không có mặc định, mà không báo lỗi. (Task 1, Task 6)
2. Quán đã có nhóm cùng tên khác nội dung, đủ kiểu: khác hoa thường, gõ dấu kiểu khác, trùng hai nhóm, đang hết sạch. Không bao giờ tự dùng lại. (Task 1)
3. Hai chủ quán ở hai phiên bấm cùng lúc, và một người bấm hai lần: chỉ một bộ món. (Task 4)
4. Chủ quán đã sửa 12 giá thì bị từ chối vì danh sách vừa đổi: giá đã nhập còn nguyên. (Task 4)
5. Món tạo ra nằm trong danh mục đang ẩn, hoặc dùng nhóm đã hết: "Bán ngay" và "Bật bán N món" đều không bật, và nói rõ vì sao. (Task 1, Task 4)

## Thứ tự và chia nhánh

| Lượt | Chạy song song |
|---|---|
| 1 | Task 1 (dựng mẫu), Task 2 (nội dung sáu mẫu), Task 3 (sửa kèm) |
| 2, sau khi ghép lượt 1 | Task 4 (lưu và bật bán), Task 5 (trang xem trước) |
| 3 | Task 6 (ghép, thử thật, tài liệu) |

Mỗi nhánh một worktree. Task 4 và Task 5 dùng hai controller riêng và cùng theo bảng **Tên ô trong form** ở Task 1. Trong `routes/web.php` mỗi bên chỉ thêm route của mình.

---

### Task 1: Dựng mẫu thành món chưa lưu

**Files:**
- Create: `app/Services/MenuDraft.php`, `app/Services/MenuTemplates.php`, `app/Support/Text.php`, `tests/Feature/MenuDraftTest.php`
- Modify: `app/Services/OptionGroupWriter.php`, `app/Http/Controllers/Admin/OptionGroupController.php` (dùng `fromPreset`), `app/Http/Requests/ChecksOptionGroups.php` (dùng `Text::comparable`), `tests/Concerns/BuildsOptions.php` nếu cần

**Interfaces:**
- `OptionGroupWriter::fromPreset(array $preset): array`: chuyển mẫu thành đúng dữ liệu mà `save()` và `draft()` nhận (`default` là khóa dòng, `is_available` là true, `sort_order` 10, 20...). Thay cho `presetInput()`.
- `Text::comparable(string $text): string`: chuyển nguyên hàm private đang có trong `ChecksOptionGroups`.
- `MenuTemplates::all(): array` (khóa => mẫu, xếp theo `sort_order`), `MenuTemplates::find(string $key): ?array`. Nhóm ghi bằng chuỗi được thay bằng mẫu cùng khóa trong `option_presets`.
- **Cấu trúc một mẫu** (Task 2 viết theo đúng dạng này):

```php
return [
    'name' => 'Phở, bún', 'sort_order' => 30,
    'groups' => [
        'to' => ['own' => true] + Preset::single('Cỡ tô', 10, [...]),
        'do-cay' => 'do-cay', // lấy từ option_presets, luôn là nhóm dùng chung
    ],
    'categories' => [
        'pho' => ['name' => 'Phở', 'tone' => 'ember', 'image_style' => 'plate', 'products' => [
            'pho-bo' => ['name' => 'Phở bò', 'price' => 50000, 'groups' => ['to', 'thit', 'mon-them', 'khong-lay']],
        ]],
    ],
];
```

- **Tên ô trong form**, dùng chung cho Task 4 và Task 5. `{g}`, `{p}` là khóa trong mẫu, `{i}` là vị trí lựa chọn:

| Ô | Giá trị |
|---|---|
| `products[{p}][on]`, `products[{p}][price]` | `0`/`1`, số |
| `groups[{g}][use]` | `new`, `none`, hoặc id nhóm đang có |
| `groups[{g}][prices][{i}]` | phụ thu, chỉ dùng khi `use` là `new` |
| `groups[{g}][name]` | tên nhóm mới, chỉ có khi trùng tên |
| `open`, `version`, `form_end` | bán ngay, mã phiên bản, ô chốt cuối form |

- Đã thử: `Product` và `OptionGroup` chưa lưu, gắn quan hệ bằng `setRelation`, dùng được `displayPrice`, `priceLabel`, `canQuickAdd`, `blockedGroup` mà không có truy vấn nào.
- `new MenuDraft(string $key, array $template, ?array $input = null)`; `$input` null là giá trị ban đầu, sai kiểu thì bỏ qua như `OptionGroupWriter::draft`. Nạp mọi thứ cần từ cơ sở dữ liệu một lần. Thuộc tính đọc:
  - `groups()`: mỗi nhóm gồm `key, own, group` (nhóm nháp, đã áp phụ thu), `matches` (nhóm dùng chung trùng tên, kèm lựa chọn), `same` (id nhóm tương đương đầu tiên hoặc null), `use` (null là chưa quyết định), `name`, `needed` (có món đang chọn dùng tới).
  - `categories()`: mỗi danh mục gồm `key, name, existing` (`?Category`), `products`; mỗi món gồm `key, product` (`Product` chưa lưu, đã gắn sẵn quan hệ `optionGroups` theo `use`), `exists`, `on`, `state` (`ready|choose|blocked`), `reason`, `prices` (`list<array{name, total}>`).
  - `version(): string`.
- Tĩnh, dùng lại ở Task 4: `MenuDraft::state(Product $product, ?Category $category): array{state, reason}`, dựa trên `blockedGroup()` và `hasFromPrice()`.

- [ ] **Step 1: Viết `MenuDraftTest`** với hai mẫu nhỏ đặt bằng `config()->set('menu_templates', ...)`

- `fromPreset` rồi `save()` với cả bốn mẫu nhóm: mọi lựa chọn còn bán, đúng một mặc định, thứ tự và phụ thu đúng. Truyền thẳng mẫu vào `save()` không còn chỗ nào trong code.
- Quán trống: mọi nhóm `use` là `new`, mọi món được chọn và `ready`.
- Trùng tên theo bảng trong thiết kế, mỗi dòng một ca. Tương đương: khác thứ tự, khác phụ thu, khác chữ in, khác hoa thường, NFD. Không tương đương: thừa hoặc thiếu một lựa chọn, khác kiểu chọn, khác bắt buộc; khi đó `use` là null.
- Hai nhóm đang có trùng tên: nhóm tương đương được chọn sẵn dù đứng sau.
- `use` trỏ tới id lạ, id nhóm riêng, id nhóm tên khác, hay sai kiểu: thành null.
- Tình trạng: mặc định đang hết thì `choose`; hết sạch thì `blocked`; danh mục đang ẩn thì `blocked`; bỏ nhóm đó đi thì trở lại `ready`. `reason` đúng câu chữ.
- `prices`: phở gốc 50.000 với tô lớn 10.000 ra `Tô thường 50.000`, `Tô lớn 60.000`; pizza cộng cả phụ thu chọn sẵn của nhóm khác; không có nhóm bắt buộc nào có phụ thu thì một dòng giá; tổng của dòng chọn sẵn bằng `displayPrice()`.
- `version` đổi khi: mẫu đổi, đổi tên hay ẩn danh mục trùng tên, thêm món hay nhóm trùng tên, đổi lựa chọn, phụ thu, còn hay hết của nhóm trùng tên. Không đổi khi: sửa món, nhóm, danh mục không liên quan, hay bật tắt món.
- Số truy vấn bằng nhau với 3 và 60 món đang có. Không có câu ghi nào.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết. Step 4: Chạy toàn bộ.** Expected: PASS, test cũ của form nhóm không đổi.
- [ ] **Step 5: Commit** `Build menu template drafts from config and the current menu`

---

### Task 2: Nội dung sáu mẫu

**Files:**
- Create: `config/menu_templates/{tra-sua,ca-phe,pho-bun,banh-mi,pizza,banh-kem}.php`, `app/Support/Preset.php`, `tests/Feature/MenuTemplateContentTest.php`
- Modify: `config/option_presets.php` (dùng `Preset`, kết quả giữ nguyên từng giá trị)

**Interfaces:**
- `Preset::option(string $name, ?string $label = null, int $price = 0, bool $default = false): array`, `Preset::single(string $name, int $sortOrder, array $options): array`, `Preset::multiple(string $name, int $sortOrder, array $options, ?int $max = null): array`. Cùng dạng mảng với `option_presets` hiện nay.
- Cấu trúc file theo Task 1. Danh mục, món, nhóm, lựa chọn chọn sẵn theo bảng trong thiết kế; giá là số tròn nghìn hợp lý ở Việt Nam.

- [ ] **Step 1: Viết `MenuTemplateContentTest`**, chạy cho từng mẫu

- `config('option_presets')` trước và sau giống hệt.
- Có 5 đến 12 món; mọi khóa nhóm món nhắc tới đều tồn tại và mọi nhóm đều có món dùng; tối đa 10 nhóm mỗi món; `tone` và `image_style` hợp lệ.
- Mỗi nhóm, mỗi món lọt qua quy tắc của `OptionGroupRequest` và `ProductRequest` (gửi thật qua form thêm nhóm và thêm món, không chép lại quy tắc).
- Nhóm chọn một, bắt buộc có đúng một lựa chọn chọn sẵn; nhóm khác thì không có.
- Không trùng tên món, tên nhóm trong một mẫu. Hai mẫu có nhóm dùng chung cùng tên thì nội dung y hệt (`Text::comparable` chưa có ở nhánh này: so bằng `mb_strtolower`).
- Bánh kem: cốt socola và nhân socola in ra hai chữ khác nhau.
- `php artisan config:cache` chạy được với thư mục mới; xóa cache sau test.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết. Step 4: Chạy toàn bộ. Step 5: Commit** `Add six menu templates`

---

### Task 3: Bốn chỗ sửa kèm

**Files:**
- Modify: `app/Http/Controllers/MenuController.php`, `app/Models/Order.php`, `resources/views/admin/orders/advance.blade.php`, `resources/views/layouts/app.blade.php`, `app/Http/Controllers/CheckoutController.php`
- Test: `tests/Feature/AnyTradeTest.php`; sửa chuỗi trong `CheckoutConfirmTest`, `CustomerTextTest`

- [ ] **Step 1: Viết `AnyTradeTest`**

- Thực đơn không có tab của danh mục đang ẩn món hết, món tắt bán hết, hay chưa có món; bật một món thì tab hiện. Tìm kiếm, lọc giá không làm mất tab. Mở thẳng địa chỉ danh mục trống: xử lý như hiện nay với danh mục không tồn tại.
- Trạng thái `preparing`: khách thấy `Đang chuẩn bị`, nhân viên thấy nút `Bắt đầu chuẩn bị`; đơn đang ở trạng thái đó vẫn chuyển tiếp được. Không còn chữ `pha chế` trong `app` và `resources/views`.
- Trang chủ: quán có danh mục Phở và Bún thì tiêu đề là `Phở, Bún | Đặt món online — {tên quán}`, mô tả nhắc hai tên đó. Tối đa ba danh mục đang có món bán. Chưa có món nào thì `Đặt món online — {tên quán}`. Tên có ký tự đặc biệt được thoát đúng. Không thêm truy vấn.
- Đặt hàng khi không rõ điều gì đổi: đúng câu trong thiết kế, có phí giao và giảm giá thì vẫn nêu số tiền; biết rõ thì vẫn báo cụ thể. Không còn chữ `Tổng mới là`.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết. Step 4: Chạy toàn bộ. Step 5: Commit** `Drop drink-only wording and empty menu tabs`

---

### Task 4: Lưu mẫu và bật bán cùng lúc

**Files:**
- Create: `app/Http/Controllers/Admin/MenuTemplateApplyController.php`, `app/Http/Requests/MenuTemplateRequest.php`, `app/Services/MenuTemplateWriter.php`, `app/Support/UniqueSlug.php`, `resources/views/admin/menu-templates/_created.blade.php`, `tests/Feature/MenuTemplateApplyTest.php`, `tests/Feature/MenuTemplateRaceTest.php`
- Modify: `routes/web.php`, `Admin/ProductController.php` (truyền phần khung, dùng `UniqueSlug`), `Admin/CategoryController.php` (dùng `UniqueSlug`), `resources/views/admin/products/index.blade.php` (một dòng `@include`)

**Interfaces:**
- Consumes: `MenuDraft`, `MenuTemplates`, `OptionGroupWriter::fromPreset`, `RefusesStaleForms`.
- `POST /admin/menu-templates/{key}` (`admin.menu-templates.store`), `POST /admin/menu-templates-open` (`admin.menu-templates.open`, có `dismiss=1` cho "Để sau").
- Trang xem trước là `admin.menu-templates.show` với tham số `key` (Task 5). Nhánh này khai báo tạm route đó để chuyển hướng được, khi ghép giữ bản của Task 5.
- `MenuTemplateWriter::save(MenuDraft $draft, bool $open)`: trả về món đã tạo, số danh mục, số nhóm mới, các món không bật được kèm lý do.
- `UniqueSlug::for(string $model, string $name, ?int $ignoreId = null): string`: gộp hai hàm `uniqueSlug` đang trùng nhau.
- Phiên: `menu_template_created` = `['name' => tên mẫu, 'ids' => list<int>]`; áp dụng thêm mẫu khác thì nối thêm id.

- [ ] **Step 1: Viết `MenuTemplateApplyTest`**

- Quán trống, giữ nguyên mọi thứ: đúng số danh mục, món, nhóm; nhóm riêng mỗi món một bản; nhóm dùng chung chỉ một bản và gắn đúng món, đúng thứ tự; món tắt bán; câu báo đúng.
- Bỏ một món, cả một danh mục, một nhóm: không tạo thứ đó, không tạo danh mục hay nhóm dùng chung không còn ai dùng.
- Giá món và phụ thu đã sửa được lưu, ở mọi bản của nhóm riêng. Tên, chữ in, giá của nhóm `use` khác `new` gửi kèm thì bị bỏ qua.
- Quán đang có thực đơn, đủ ca trùng tên: sau khi áp dụng, mọi dòng cũ của `categories`, `products`, `option_groups`, `options`, `option_group_product` giữ nguyên từng giá trị.
- Dùng nhóm đang có, tạo nhóm mới với tên khác, không dùng: đúng cả ba. Chưa quyết định nhóm có món dùng tới: báo lỗi ở nhóm đó; nhóm không món nào dùng tới thì không báo. Tên nhóm mới trống, quá 60 ký tự, trùng nhóm dùng chung khác: báo lỗi.
- Giá trống, âm, chữ, quá lớn: báo lỗi đúng ô, giữ mọi thứ đã nhập. Không chọn món nào, thiếu `form_end`, khóa mẫu lạ, nhân viên, khách: đúng thiết kế.
- Danh sách vừa đổi: không tạo gì, báo yêu cầu xem lại, `old()` còn đủ giá đã nhập. Bấm lại từ trang mới thì được.
- Gửi hai lần cùng một form: một bộ món.
- `open=1`: món xanh, vàng được bán và đặt hàng được; món đỏ vẫn tắt, có cảnh báo nêu tên và lý do.
- Lỗi giữa chừng (giả lập ở món cuối): không để lại dòng nào, khóa được nhả.
- Trùng slug với món hay danh mục khác tên: slug thêm số.
- Khung ở trang Món: chỉ gồm món vừa tạo còn tắt; bật một món bằng tay thì số giảm; xóa món thì không lỗi; món đỏ không tính vào nút và có lý do, sửa nguyên nhân thì tính lại; bấm nút chỉ đổi đúng các món đó; "Để sau" thì khung mất; phiên khác không thấy khung. Id gửi kèm từ trình duyệt bị bỏ qua.
- Số truy vấn của trang Món không tăng theo số món vừa tạo.

- [ ] **Step 2: Viết `MenuTemplateRaceTest`** theo `CartRaceTest` (`RunsRealServer`, nhiều tiến trình PHP): hai chủ quán ở hai phiên cùng gửi form đã mở từ trước, 5 lượt trên quán trống. Mỗi lượt đúng một người thành công, người kia được yêu cầu xem lại (không phải lỗi 500), đúng một bộ món.
- [ ] **Chứng minh có khóa bằng test riêng**, vì test trên chạy SQLite có thể vẫn xanh khi bỏ khóa: SQLite chỉ cho một bên ghi và Laravel tự chạy lại. Hai test cần có: (a) giữ sẵn `Cache::lock('menu-template')` rồi gửi form thì không tạo gì và báo có người đang áp dụng (thời gian chờ đọc từ một hằng số để test không phải đợi 10 giây); (b) câu truy vấn đọc thực đơn chỉ chạy sau khi đã có khóa, và khóa chỉ được nhả sau khi giao dịch đã commit. Bằng chứng trên MySQL để ở Task 6.
- [ ] **Step 3: Chạy, thấy lỗi. Step 4: Viết.** Thứ tự: `Cache::lock('menu-template', 30)->block(10)` → mở giao dịch (thử lại 3 lần) → câu đầu tiên khóa đọc các nhóm đang có sẽ dùng lại → dựng lại `MenuDraft` → so `version` → tạo. Hết giờ chờ khóa thì báo đúng câu trong thiết kế, giữ dữ liệu đã nhập. Form thêm món, thêm danh mục bình thường không lấy khóa này, nên trùng slug lúc ghi (`UniqueConstraintViolationException`) thì hủy cả lượt và báo như danh sách vừa đổi, không để thành lỗi 500. Khi bật bán cùng lúc: khóa món theo id tăng dần, nạp lại nhóm, tính lại tình trạng rồi mới bật.
- [ ] **Step 5: Chạy toàn bộ. Step 6: Commit** `Create a menu from a template without touching the current one`

---

### Task 5: Trang chọn mẫu và xem trước

**Files:**
- Create: `app/Http/Controllers/Admin/MenuTemplateController.php`, `resources/views/admin/menu-templates/{index,show,_products}.blade.php`, `tests/Feature/MenuTemplatePageTest.php`
- Modify: `routes/web.php`, `resources/js/admin.js`, `resources/views/admin/products/index.blade.php` (nút ở đầu trang), `resources/views/admin/dashboard.blade.php`, `Admin/DashboardController.php`, `resources/views/layouts/admin.blade.php` (menu Món sáng ở trang mới)

**Interfaces:**
- Consumes: `MenuDraft`, `MenuTemplates`, bảng **Tên ô trong form**.
- `GET /admin/menu-templates` (`index`), `GET /admin/menu-templates/{key}` (`show`), `POST /admin/menu-templates/{key}/preview` (`preview`): dựng lại trang từ dữ liệu đang nhập, không ghi gì. Yêu cầu nhận JSON hay HTML rời (`Accept: text/html` kèm `X-Requested-With`) thì chỉ trả phần `_products`; bấm nút thường thì trả cả trang. `keepFlash()` như `labelPreview`.
- Form gửi tới `admin.menu-templates.store` (Task 4). Nhánh này khai báo tạm route đó, khi ghép giữ bản của Task 4.

- [ ] **Step 1: Viết `MenuTemplatePageTest`**

- Trang chọn: sáu thẻ đúng tên, số món, tên nhóm. Lối vào ở trang Món chỉ chủ quán thấy; khung ở Tổng quan chỉ hiện khi quán chưa có món nào.
- Trang xem trước quán trống: mọi món được chọn, giá mẫu, giá khách trả và tình trạng đúng. Form gửi lên đúng các tên ô đã định; `form_end` là ô cuối.
- Ba ca trùng nhóm: tương đương thì chọn sẵn, khác thì không chọn sẵn; hiện đủ lựa chọn, phụ thu, còn hay hết của nhóm đang có. Món và danh mục đã có hiện đúng câu.
- `preview` với giá và lựa chọn đã sửa: giá khách trả, tình trạng tính lại, mọi thứ đã nhập còn nguyên, kể cả ô bỏ chọn; không ghi gì vào cơ sở dữ liệu; dữ liệu sai kiểu không gây lỗi 500.
- Mở lại sau khi báo lỗi: giữ dữ liệu đã nhập, lỗi nằm cạnh đúng ô, `version` là bản mới.
- Tên quán đặt có `<b>`, `&`, dấu nháy: thoát đúng. Nhân viên 403, khóa lạ 404.
- Số truy vấn bằng nhau với 3 và 60 món.

- [ ] **Step 2: Chạy, thấy lỗi. Step 3: Viết.** Script: sửa ô nào thì sau 300 ms gửi form tới `preview` và thay phần tình trạng, giá; không thay ô đang gõ; câu trả lời cũ về sau thì bỏ; lỗi mạng thì giữ nguyên và vẫn lưu được. Ô chọn cả danh mục dùng lại `watchCategories`. Số trên nút `Tạo {n} món` đổi theo; không có script thì nút ghi `Tạo các món đã chọn`. Khóa nút sau khi bấm như trang bật tắt nhiều món.
- [ ] **Step 4: Chạy toàn bộ, build. Step 5: Commit** `Preview menu templates with live prices and selling state`

---

### Task 6: Ghép, thử thật, tài liệu

**Files:** Create `tests/Feature/MenuTemplateJourneyTest.php`; Modify `README.md`, `.cursor/rules/{project-core,cart-pricing,blade-ui}.mdc`, `.github/copilot-instructions.md`

- [ ] **`MenuTemplateJourneyTest`**, chạy cho cả sáu mẫu, đi bằng đúng HTML máy chủ trả về: quán trống → mở trang xem trước → gửi form với "Bán ngay" → thực đơn của khách có đủ món → thêm nhanh từng món → đặt hàng → đơn đúng tiền và đúng chữ cho khách → trang tem có đủ chữ in. Mọi món đều `ready`. Rồi áp dụng lần hai: mọi món đều ghi đã có.
- [ ] **Hai mẫu trong một quán:** trà sữa rồi cà phê (dùng chung Đường), phở rồi bánh mì (không dùng chung gì), trà sữa rồi pizza (hai nhóm topping riêng). Dữ liệu của mẫu đầu không đổi.
- [ ] Toàn bộ test trên SQLite, so với danh sách. Các lớp mới cùng `AdminOptionGroupTest`, `AdminCopyTest`, `CheckoutConfirmTest` trên MySQL 8 tạm. Hai tiến trình PHP thật cùng áp dụng một mẫu trên MySQL tạm, 20 lượt: luôn đúng một bộ món, không lỗi 500. Bỏ khóa thì phải thấy hỏng, để biết phép thử có tác dụng.
- [ ] Trình duyệt, 375 px và 1440 px: từ quán trống tới đơn đầu tiên với mẫu phở; quán trà sữa thêm mẫu bánh mì và pizza; ba tình trạng xanh, vàng, đỏ đổi khi chọn nhóm; tắt JavaScript rồi làm lại. Tem bánh kem đủ chữ. Không lỗi console.
- [ ] Tài liệu: cách dùng mẫu, cách thêm một ngành mới (một file, chạy `MenuTemplateContentTest`), quy tắc không ghi đè.
- [ ] Soát độc lập từng nhánh và toàn bộ trước khi xin gộp.
