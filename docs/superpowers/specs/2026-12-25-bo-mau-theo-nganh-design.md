# Bộ mẫu thực đơn theo ngành (đợt D)

Ngày 25/12/2026. Tiếp theo [Lựa chọn món linh hoạt](2026-12-25-lua-chon-mon-linh-hoat-design.md), dựa trên đợt B (nhóm lựa chọn) và đợt C (nhân bản).

## Mục tiêu

Quán mới cài xong đang trống trơn: chưa danh mục, chưa món, chưa nhóm lựa chọn. Chủ quán chọn "Phở, bún", xem trước, sửa giá, bấm một nút là có thực đơn đầu tiên để chỉnh tiếp.

Ba nguyên tắc đã chốt:

1. Chủ quán xem trước và chọn những gì muốn áp dụng.
2. Áp dụng mẫu không ghi đè thực đơn đang bán.
3. Tạo xong thì mọi thứ là món, danh mục, nhóm bình thường, sửa xóa thoải mái.

**Xong khi:** từ quán trống, chủ quán có ít nhất 5 món bán được, đúng câu hỏi của ngành, mà chỉ đi qua một trang xem trước và danh sách món.

## Cách làm

1. **Mẫu chỉ có nhóm lựa chọn.** Ít việc nhất, nhưng chủ quán vẫn phải tạo từng món rồi gắn nhóm, là phần tốn công nhất. Loại.
2. **Chọn: mẫu có danh mục, món mẫu và nhóm lựa chọn, để trong file cấu hình.** Một lần bấm ra thực đơn dùng được. Thêm ngành mới là thêm một file, không đụng cơ sở dữ liệu.
3. **Nhập thực đơn từ Excel.** Hợp với quán đã có thực đơn dài, nhưng quán mới chưa có file nào để nhập. Để sau, và làm được độc lập với phần này.

Lưu mẫu trong cơ sở dữ liệu để bên bán phần mềm tự thêm mẫu: chưa cần, vì mỗi bản cài là một quán.

## Màn hình

Chỉ chủ quán thấy và dùng được.

**Lối vào:** nút "Dùng mẫu theo ngành" ở trang Món, và một khung ở Tổng quan khi quán chưa có món nào.

**Trang chọn mẫu:** sáu thẻ, mỗi thẻ ghi tên ngành, số món và tên các nhóm lựa chọn.

**Trang xem trước:**

```
Mẫu Phở, bún                                     [← Chọn mẫu khác]

Nhóm lựa chọn
┌────────────────────────────────────────────────────────────┐
│ [✓] Cỡ tô       Chọn một · bắt buộc · riêng từng món       │
│     Tô thường [0]đ (chọn sẵn)    Tô lớn [10.000]đ          │
│ [✓] Món thêm    Chọn nhiều · dùng chung                    │
│     Trứng chần [5.000]đ   Quẩy [5.000]đ   Bò viên [10.000]đ│
│ Không lấy       Quán đã có nhóm cùng tên, khác mẫu         │
│     ( ) Dùng nhóm đang có: Hành, Ngò, Đồ chua (hết)        │
│     ( ) Tạo nhóm mới, tên [Không lấy (Phở, bún)     ]      │
│     ( ) Không dùng                                         │
└────────────────────────────────────────────────────────────┘

Phở                                       [✓] Chọn cả danh mục
  [✓] Phở bò     [50.000]đ   Cỡ tô, Loại thịt, Món thêm
      Tô thường 50.000đ · Tô lớn 60.000đ        ● Thêm nhanh được
      Phở gà     Quán đã có món này

Bún   Quán đã có danh mục này, đang ẩn    [✓] Chọn cả danh mục
  [✓] Bún riêu   [45.000]đ   Cỡ tô, Món thêm
      Tô thường 45.000đ · Tô lớn 55.000đ
      ● Chưa bán được: danh mục Bún đang ẩn

[ ] Bán ngay sau khi tạo
[ Xem lại giá và tình trạng ]   [ Tạo 2 món ]
```

- **Chỉ sửa được giá** (giá món và phụ thu). Giá là thứ chắc chắn khác nhau giữa các quán, và phụ thu của nhóm riêng như size mà để sửa sau thì phải sửa từng món. Tên, chữ in, thêm bớt lựa chọn: sửa sau khi tạo.
- **Giá khách trả** hiện ngay dưới món và đổi theo giá, phụ thu đang gõ. Liệt kê theo nhóm bắt buộc đầu tiên có phụ thu (thường là size), đã cộng phụ thu chọn sẵn của các nhóm khác.
- **Tình trạng từng món**, đổi theo nhóm đang chọn:
  - Xanh, `Thêm nhanh được`.
  - Vàng, `Khách cần tự chọn {tên nhóm}`: nhóm bắt buộc không có lựa chọn chọn sẵn còn bán.
  - Đỏ, `Chưa bán được: nhóm {tên} đã hết mọi lựa chọn` hoặc `Chưa bán được: danh mục {tên} đang ẩn`.
- Giá và tình trạng do máy chủ tính, bằng đúng hàm trang bán hàng đang dùng. Có JavaScript thì tự cập nhật khi sửa; không có thì bấm "Xem lại giá và tình trạng", những gì đã nhập vẫn còn.
- Bỏ một nhóm thì các món được tạo không có nhóm đó. Bỏ một món thì không tạo món đó. Bỏ hết món của một danh mục thì không tạo danh mục đó. Nhóm dùng chung mà không món nào được chọn dùng tới thì không tạo. Không chọn món nào thì báo `Bạn chưa chọn món nào.`
- **"Bán ngay" mặc định tắt.** Giá trong mẫu chỉ là ví dụ và món chưa có ảnh, nên món mới ở trạng thái tắt bán, khách chưa thấy. Bật ô này thì chỉ món xanh và vàng được bán; món đỏ vẫn tắt, để không tự lên bán khi có người mở lại danh mục hay bật lại lựa chọn.

**Sau khi tạo** về trang Món, câu báo `Đã tạo 6 món, 1 danh mục và 4 nhóm lựa chọn từ mẫu Phở, bún.` Có món đỏ thì thêm cảnh báo nổi bật `2 món chưa bán được. Bạn xem lý do ở khung bên dưới nhé.`; tên món và lý do nằm trong khung bật bán ngay dưới đó.

**Bật bán cùng lúc.** Còn món vừa tạo đang tắt thì đầu trang Món có khung:

```
6 món vừa tạo từ mẫu Phở, bún đang tắt bán: Phở bò 50.000đ, Phở gà 45.000đ, ...
Bạn xem lại giá và ảnh trước nhé.     [Bật bán 6 món]  Để sau
```

- Chỉ đụng tới đúng những món vừa tạo và **chưa từng được bật bán**. Ai bật hoặc tắt một món, bằng công tắc hay form món, ở bất kỳ phiên nào, thì món đó ra khỏi danh sách ngay trong cùng giao dịch và không quay lại nữa. Chỉ sửa giá, ảnh thì món vẫn chờ. Nhờ vậy chủ quán bật thử Phở bò, nhân viên hết thịt nên tắt đi, thì nút này không bật lại Phở bò.
- Danh sách chờ là của cả quán, nằm trong bảng `settings` đang có (`menu_template_pending`), không nằm trong phiên đăng nhập: phiên của chủ quán không biết được phiên của nhân viên đã làm gì. Trình duyệt không gửi id lên.
- Khung mang mã phiên bản của những gì đang hiện: từng món, tên, giá, danh mục, tình trạng. Bấm nút mà có gì đã đổi thì không bật món nào, báo `Danh sách vừa thay đổi. Bạn xem lại rồi bấm lại nhé.` như trang bật tắt nhiều món.
- Món đỏ không được bật, số trên nút không tính món đó, và khung nêu lý do. Sửa xong thì khung tự tính lại.
- Khung còn đó tới khi các món đã bật hết hoặc bị xóa, hoặc chủ quán bấm "Để sau". Sau đó vẫn bật từng món như thường.

## Không ghi đè

So tên bỏ qua hoa thường, khoảng trắng thừa và cách gõ dấu, như form nhóm đang làm.

| Quán đã có | Mẫu làm gì |
|---|---|
| Danh mục cùng tên | Đặt món mới vào danh mục đó, không sửa gì ở danh mục. Danh mục đang ẩn thì ghi rõ trên trang xem trước |
| Món cùng tên, ở bất kỳ danh mục nào | Ghi "Quán đã có món này", không chọn được |
| Nhóm **dùng chung** cùng tên, nội dung tương đương | Chọn sẵn "Dùng nhóm đang có". Đổi được sang "Tạo nhóm mới" hoặc "Không dùng" |
| Nhóm **dùng chung** cùng tên, nội dung khác | Không chọn sẵn gì, chủ quán phải chọn một trong ba: dùng nhóm đang có, tạo nhóm mới với tên phân biệt, không dùng |
| Nhóm **riêng** cùng tên ở món khác | Không liên quan, món mới có nhóm riêng của nó |

- **Tương đương** là cùng kiểu chọn, cùng bắt buộc hay không, cùng số lựa chọn tối đa, và cùng tập tên lựa chọn, không kể thứ tự. Khác phụ thu vẫn là tương đương, vì giá trong mẫu chỉ là ví dụ và giá của quán mới đúng.
- Trước khi quyết định, chủ quán thấy đủ lựa chọn, phụ thu và còn hay hết của nhóm đang có. Có nhiều nhóm trùng tên thì hiện từng nhóm.
- **Khác lựa chọn chọn sẵn** thì vẫn là tương đương nhưng có cảnh báo ngay cạnh: `Nhóm này chọn sẵn Không đường, mẫu chọn sẵn 100%.` Nhóm đang có không chọn sẵn gì thì ghi `Nhóm này không chọn sẵn, khách phải tự chọn.`
- **Có từ hai nhóm tương đương trở lên** thì không chọn sẵn nhóm nào, chủ quán quyết định.
- Tên gợi ý cho nhóm mới là `{tên nhóm} ({tên mẫu})`, sửa được, tối đa 60 ký tự, không trùng nhóm dùng chung nào. Khách sẽ đọc tên này.
- Nhóm mà không món nào đang chọn dùng tới thì không phải quyết định.
- Mẫu không sửa nhóm đang có. Mẫu không bao giờ gắn nhóm vào món đang có, không sửa, không xóa, không bật tắt gì đang có.
- **Sáu mẫu không được tự đụng nhau:** hai mẫu có nhóm dùng chung cùng tên thì nội dung phải y hệt. Vì vậy là "Topping pizza" chứ không phải "Topping", và "Không lấy rau" ở bánh mì khác "Không lấy" ở phở. Có test giữ điều này.
- **Hai người cùng áp dụng, hoặc bấm hai lần:** có hai lớp.
  - Một khóa chung cho thao tác áp dụng mẫu của quán (`Cache::lock`), lấy trước khi mở giao dịch và nhả sau khi giao dịch xong. Khóa của phiên không đủ, vì hai người là hai phiên. Chờ quá 10 giây thì báo `Có người đang áp dụng mẫu. Bạn thử lại sau ít giây nhé.`
  - Trang mang mã phiên bản gồm đúng những gì đang hiện: nội dung mẫu, danh mục và món trùng tên, nhóm trùng tên với lựa chọn, phụ thu, còn hay hết. Tính lại **sau khi đã lấy khóa**; khác thì không tạo gì và yêu cầu xem lại, **giữ nguyên giá đã nhập**. Giá được giữ theo khóa của món và của lựa chọn, không theo vị trí: mẫu vừa được cập nhật thì chỉ những món, lựa chọn còn cùng khóa lấy lại giá đã nhập, thứ mới dùng giá của mẫu. Lựa chọn "Dùng nhóm đang có" chỉ được giữ lại khi nhóm đó vẫn là nhóm tương đương duy nhất; không thì chủ quán phải chọn lại, vì nội dung nhóm có thể vừa đổi mà form cũ không phân biệt được máy chọn sẵn hay chủ quán tự chọn.
- Tất cả tạo trong một giao dịch: lỗi giữa chừng thì không để lại gì.

## Nội dung sáu mẫu

"Riêng" là nhóm riêng từng món, còn lại là nhóm dùng chung. Dấu * là lựa chọn chọn sẵn. Size, Đường, Đá, Độ cay lấy từ `config/option_presets.php` đang có.

| Mẫu | Danh mục và món | Nhóm lựa chọn |
|---|---|---|
| **Trà sữa** | Trà sữa: truyền thống, matcha, khoai môn, hồng trà sữa. Trà trái cây: đào cam sả, vải, chanh dây | Size (riêng), Đường, Đá, Topping: trân châu đen, trân châu trắng, thạch, pudding, kem cheese |
| **Cà phê** | Cà phê: đen, sữa, bạc xỉu, cappuccino. Trà: trà đào, trà gừng | Size (riêng), Nóng hay đá: Đá*, Nóng. Đường. Loại sữa: Sữa thường*, Sữa yến mạch (chỉ món có sữa) |
| **Phở, bún** | Phở: bò, gà. Bún: bún bò Huế, bún riêu, bún thịt nướng | Cỡ tô (riêng): Tô thường*, Tô lớn. Loại thịt: Tái*, Chín, Tái nạm, Tái gầu (chỉ phở bò). Món thêm: trứng chần, quẩy, bò viên, thêm bánh. Không lấy: Hành, Giá đỗ, Nước béo |
| **Bánh mì** | Bánh mì: thịt, trứng, chả cá, gà xé, xíu mại | Thêm nhân: thịt, chả, trứng, pate. Nước sốt: tương ớt, mayonnaise, nước tương. Không lấy rau: Hành, Ngò, Đồ chua, Dưa leo. Độ cay |
| **Pizza** | Pizza: phô mai, bò, gà nấm, hải sản. Món kèm: khoai tây chiên, salad | Size (riêng): Nhỏ 20 cm*, Vừa 25 cm, Lớn 30 cm. Đế bánh: Đế mỏng*, Đế dày, Viền phô mai. Phô mai: Phô mai thường*, Thêm phô mai, Không phô mai. Topping pizza: xúc xích, nấm, bắp, hải sản |
| **Bánh kem** | Bánh kem: sinh nhật, trái cây, socola. Bánh nhỏ: cupcake, tiramisu | Size bánh (riêng): 16 cm*, 20 cm, 24 cm. Cốt bánh: Vani*, Socola, Trà xanh. Nhân: Dâu*, Xoài, Socola. Kem phủ: Kem tươi*, Kem bơ. Trang trí (tối đa 3): hoa tươi, thêm trái cây, thêm socola, nến số. Bánh socola có nhóm Cốt bánh riêng: Socola*, Vani, Trà xanh, không phụ thu |

- Cà phê không có nhóm "Đá" theo phần trăm: khách chọn Nóng thì câu hỏi đó vô nghĩa, mà hệ thống chưa có "chọn A mới hỏi B".
- "Không lấy" và "Không lấy rau" là nhóm chọn nhiều, không bắt buộc. Khách đọc `Không lấy: Hành, Ngò`, tem in `Không lấy Hành, Ngò`.
- **Chữ in trên tem phải tự nói lên nghĩa**, vì tem không in tên nhóm chọn một. Bánh cốt socola nhân dâu mà in `16 cm | Socola | Dâu` thì thợ làm bánh dễ nhầm cốt với nhân, nên mẫu đặt chữ in là `Cốt socola`, `Nhân dâu`. Khách vẫn đọc `Cốt bánh: Socola | Nhân: Dâu`.
- **Chọn sẵn phải đúng với tên món.** Bánh kem socola chọn sẵn cốt socola và không tính thêm tiền; bánh kem trái cây đã có trái cây trong giá, phần phụ thu ghi rõ "Thêm trái cây". Pizza phô mai không hỏi "Không phô mai". Có test giữ điều này cho mọi mẫu.
- Mẫu không kèm ảnh. Món dùng hình thay thế theo kiểu ảnh (ly, đĩa, ảnh thường) như món mới bình thường; vài món trà sữa trùng tên với ảnh có sẵn trong `public/images/products` thì hiện ảnh đó.

## Dữ liệu

- `config/menu_templates/{khóa}.php`, mỗi ngành một file: tên, danh mục (tên, màu nền, kiểu ảnh, món), nhóm (dùng chung hay riêng, các lựa chọn). Món ghi tên, giá và các nhóm nó dùng theo thứ tự hiện.
- Không thêm bảng, cột hay migration. Không lưu món nào đến từ mẫu nào, trừ danh sách món đang chờ bật bán.
- Trình duyệt chỉ gửi lên khóa, ô chọn, giá, và tên của nhóm mới khi trùng tên. Mọi thứ khác luôn đọc từ file mẫu trên máy chủ.
- Lưu nhóm qua `OptionGroupWriter::save()` như form, nên cùng một quy tắc. **File mẫu không đưa thẳng vào hàm này được:** mẫu ghi `is_default` ở từng lựa chọn, còn hàm lưu đọc `default` của nhóm và `is_available`, nên truyền thẳng thì mọi lựa chọn thành hết hàng và không có mặc định. Phần chuyển đổi đang nằm trong `OptionGroupController::presetInput()` được tách ra dùng chung cho mẫu nhóm và mẫu theo ngành.
- Xem trước và lưu dựng món từ cùng một chỗ, để thứ chủ quán thấy là thứ được tạo.
- Thứ tự danh mục mới nối sau danh mục đang có, món mới nối sau món đang có trong danh mục. Danh sách món chờ bật bán là một dòng trong bảng `settings`.
- Khóa của lựa chọn là tên viết không dấu (`Trứng chần` thành `trung-chan`), tính từ tên nên đổi tên là đổi khóa, và không trùng trong một nhóm.

## Sửa kèm

Bốn chỗ nhỏ cần cho việc bán sang ngành khác, hoặc bạn đã nêu:

1. **Tab danh mục trống.** Trang thực đơn đang hiện cả danh mục không có món nào đang bán (trang chủ thì đã ẩn). Mẫu tạo món ở trạng thái tắt bán nên khách sẽ thấy tab trống. Chỉ hiện danh mục có món đang bán; đang tìm kiếm hay lọc giá thì tab không đổi.
2. **"Đang pha chế"** hiện cho khách ở trang theo dõi đơn, không hợp với phở hay bánh kem. Đổi thành "Đang chuẩn bị", nút của nhân viên thành "Bắt đầu chuẩn bị". Giá trị lưu trong cơ sở dữ liệu giữ nguyên.
3. **Tiêu đề và mô tả trang chủ** cho Google và khi chia sẻ link đang viết cứng "Trà sữa và đồ ăn vặt" (`layouts/app.blade.php`). Quán phở lên Google sẽ thành quán trà sữa. Lấy theo tên các danh mục đang bán, ví dụ "Phở, Bún | Đặt món online".
4. **Câu hỏi lại lúc đặt hàng.** Khi không biết cụ thể điều gì đổi, trang đang nói "Giỏ hàng, mã giảm giá hoặc phí giao vừa thay đổi. Tổng mới là...", làm khách tưởng giá đổi. Thay bằng: `Thông tin đơn vừa được cập nhật. Tổng tiền là 25.000đ. Bạn xem lại rồi bấm Đặt hàng lần nữa.` Có phí giao hay giảm giá thì vẫn nêu số tiền như hiện nay. Biết rõ món nào đổi tên, đổi giá thì vẫn báo cụ thể, chỉ đổi "Tổng mới là" thành "Tổng tiền là".

## Quy tắc

1. Mọi mẫu phải lọt qua đúng các quy tắc của form món và form nhóm (tên không trùng, chữ in không trùng, giá từ 0, tối đa 10 nhóm mỗi món). Có test chạy hết các mẫu, nên thêm mẫu sai là test hỏng.
2. Áp dụng vào quán trống thì mọi món đều xanh: nhóm chọn một, bắt buộc nào cũng có lựa chọn chọn sẵn. Có test tạo thật cả sáu mẫu, thêm giỏ, đặt hàng và in tem. Dùng nhóm quán đang có thì không cam kết được điều này, nên trang xem trước báo tình trạng từng món.
3. Tem mẫu của mọi món, với lựa chọn dài nhất, in đủ chữ trên tem 50 × 30 mm.
4. Giá để trống hoặc sai, chưa quyết định nhóm trùng tên, tên nhóm mới bị trùng: báo lỗi ngay chỗ đó và giữ mọi thứ đã nhập. Thiếu `form_end` thì từ chối như các form khác, kể cả khi xem trước: vẽ lại trang từ form bị cắt thì món đã bỏ được chọn lại với giá mẫu. Script giữ nguyên trang và không cho gửi; không có script thì trả trang báo lỗi riêng, bấm lùi là còn những gì đã nhập.
5. Chỉ chủ quán xem, áp dụng và bật bán cùng lúc. Nhân viên mở địa chỉ thì 403. Khóa mẫu lạ thì 404.
6. Dùng được khi tắt JavaScript. Vùng chạm từ 44 px, không tràn ngang ở 360 px.
7. Số câu truy vấn của trang xem trước không tăng theo số món quán đang có.

## Giới hạn cần biết

**Bánh kem chưa bán trọn vẹn được.** Khách cần hẹn ngày giờ lấy và ghi chữ lên bánh. Hiện chỉ có ô ghi chú cho từng món và cho cả đơn, nên quán phải gọi lại hỏi. Mẫu vẫn dùng được cho bánh có sẵn trong ngày. Hẹn ngày giờ nhận là tính năng nên làm kế tiếp nếu nhắm tới tiệm bánh, hoa, quà.

## Ngoài phạm vi

Nhập từ Excel, mẫu lưu trong cơ sở dữ liệu, ảnh cho món mẫu, giao diện theo ngành (hình minh họa của vài giao diện vẫn là ly trà), nút hoàn tác sau khi áp dụng, hẹn ngày giờ nhận, câu hỏi phụ thuộc nhau.
