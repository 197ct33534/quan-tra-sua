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
│ Độ cay          Quán đã có nhóm này (4 lựa chọn, 16 món)   │
│     (•) Dùng nhóm đang có   ( ) Không dùng                 │
└────────────────────────────────────────────────────────────┘

Phở                                       [✓] Chọn cả danh mục
  [✓] Phở bò        [50.000]đ    Cỡ tô, Loại thịt, Món thêm
  [✓] Phở gà        [45.000]đ    Cỡ tô, Món thêm
      Bún bò Huế    Quán đã có món này

[ ] Bán ngay sau khi tạo
[ Tạo 6 món và 4 nhóm ]
```

- **Chỉ sửa được giá** (giá món và phụ thu). Giá là thứ chắc chắn khác nhau giữa các quán, và phụ thu của nhóm riêng như size mà để sửa sau thì phải sửa từng món. Tên, chữ in, thêm bớt lựa chọn: sửa sau khi tạo.
- Bỏ một nhóm thì các món được tạo không có nhóm đó. Bỏ một món thì không tạo món đó. Nhóm dùng chung mà không món nào được chọn dùng tới thì không tạo. Không chọn món nào thì báo `Bạn chưa chọn món nào.`
- **"Bán ngay" mặc định tắt.** Giá trong mẫu chỉ là ví dụ và món chưa có ảnh, nên món mới ở trạng thái tắt bán, khách chưa thấy.
- Tạo xong về trang Món, các món vừa tạo nằm trên cùng: `Đã tạo 6 món và 4 nhóm lựa chọn từ mẫu Phở, bún. Các món đang tắt bán, bạn xem lại rồi bật lên nhé.`

## Không ghi đè

So tên bỏ qua hoa thường, khoảng trắng thừa và cách gõ dấu, như form nhóm đang làm.

| Quán đã có | Mẫu làm gì |
|---|---|
| Danh mục cùng tên | Đặt món mới vào danh mục đó, không sửa gì ở danh mục. Danh mục đang ẩn thì ghi rõ trên trang xem trước |
| Món cùng tên, ở bất kỳ danh mục nào | Ghi "Quán đã có món này", không chọn được |
| Nhóm **dùng chung** cùng tên | Chủ quán chọn "Dùng nhóm đang có" (mặc định, có hiện các lựa chọn của nhóm đó) hoặc "Không dùng". Không sửa nhóm, không tạo nhóm thứ hai trùng tên. Có nhiều nhóm trùng tên thì chọn một |
| Nhóm **riêng** cùng tên ở món khác | Không liên quan, món mới có nhóm riêng của nó |

- Mẫu không bao giờ gắn nhóm vào món đang có, không sửa, không xóa, không bật tắt gì đang có.
- Nhóm dùng chung của mỗi ngành đặt tên đủ rõ để không trùng nhầm: "Topping pizza" chứ không phải "Topping", để quán bán cả trà sữa lẫn pizza không gắn trân châu vào pizza.
- Bấm hai lần hoặc hai người cùng áp dụng: trang mang mã phiên bản của mẫu và của những gì trùng tên (danh mục, món, nhóm). Lúc lưu tính lại, khác thì không tạo gì và yêu cầu xem lại. Mã chỉ gồm những gì trang đang hiện, nên nhân viên bật tắt món trong lúc đó không làm chủ quán phải nhập lại giá. Nhờ vậy không ra hai bộ món giống nhau.
- Tất cả tạo trong một giao dịch: lỗi giữa chừng thì không để lại gì.

## Nội dung sáu mẫu

"Riêng" là nhóm riêng từng món, còn lại là nhóm dùng chung. Dấu * là lựa chọn chọn sẵn. Size, Đường, Đá, Độ cay lấy từ `config/option_presets.php` đang có.

| Mẫu | Danh mục và món | Nhóm lựa chọn |
|---|---|---|
| **Trà sữa** | Trà sữa: truyền thống, matcha, khoai môn, hồng trà sữa. Trà trái cây: đào cam sả, vải, chanh dây | Size (riêng), Đường, Đá, Topping: trân châu đen, trân châu trắng, thạch, pudding, kem cheese |
| **Cà phê** | Cà phê: đen, sữa, bạc xỉu, cappuccino. Trà: trà đào, trà gừng | Size (riêng), Nóng hay đá: Đá*, Nóng. Đường. Loại sữa: Sữa thường*, Sữa yến mạch (chỉ món có sữa) |
| **Phở, bún** | Phở: bò, gà. Bún: bún bò Huế, bún riêu, bún thịt nướng | Cỡ tô (riêng): Tô thường*, Tô lớn. Loại thịt: Tái*, Chín, Tái nạm, Tái gầu (chỉ phở bò). Món thêm: trứng chần, quẩy, bò viên, thêm bánh. Không lấy: Hành, Giá, Nước béo |
| **Bánh mì** | Bánh mì: thịt, trứng, chả cá, gà xé, xíu mại | Thêm nhân: thịt, chả, trứng, pate. Nước sốt: tương ớt, mayonnaise, nước tương. Không lấy: Hành, Ngò, Đồ chua, Dưa leo. Độ cay |
| **Pizza** | Pizza: phô mai, bò, gà nấm, hải sản. Món kèm: khoai tây chiên, salad | Size (riêng): Nhỏ 20 cm*, Vừa 25 cm, Lớn 30 cm. Đế bánh: Đế mỏng*, Đế dày, Viền phô mai. Phô mai: Phô mai thường*, Thêm phô mai, Không phô mai. Topping pizza: xúc xích, nấm, bắp, hải sản |
| **Bánh kem** | Bánh kem: sinh nhật, trái cây, socola. Bánh nhỏ: cupcake, tiramisu | Size bánh (riêng): 16 cm*, 20 cm, 24 cm. Cốt bánh: Vani*, Socola, Trà xanh. Nhân: Dâu*, Xoài, Socola. Kem phủ: Kem tươi*, Kem bơ. Trang trí (tối đa 3): hoa tươi, trái cây, socola, nến số |

- Cà phê không có nhóm "Đá" theo phần trăm: khách chọn Nóng thì câu hỏi đó vô nghĩa, mà hệ thống chưa có "chọn A mới hỏi B".
- "Không lấy" là nhóm chọn nhiều, không bắt buộc. Khách đọc `Không lấy: Hành, Ngò`, tem in `Không lấy Hành, Ngò`.
- **Chữ in trên tem phải tự nói lên nghĩa**, vì tem không in tên nhóm chọn một. Bánh cốt socola nhân dâu mà in `16 cm | Socola | Dâu` thì thợ làm bánh dễ nhầm cốt với nhân, nên mẫu đặt chữ in là `Cốt socola`, `Nhân dâu`. Khách vẫn đọc `Cốt bánh: Socola | Nhân: Dâu`.
- Mẫu không kèm ảnh. Món dùng hình thay thế theo kiểu ảnh (ly, đĩa, ảnh thường) như món mới bình thường; vài món trà sữa trùng tên với ảnh có sẵn trong `public/images/products` thì hiện ảnh đó.

## Dữ liệu

- `config/menu_templates/{khóa}.php`, mỗi ngành một file: tên, danh mục (tên, màu nền, kiểu ảnh, món), nhóm (dùng chung hay riêng, các lựa chọn). Món ghi tên, giá và các nhóm nó dùng theo thứ tự hiện.
- Không thêm bảng, cột hay migration. Không lưu món nào đến từ mẫu nào.
- Trình duyệt chỉ gửi lên khóa, ô chọn và giá. Tên và cấu trúc luôn đọc từ file mẫu trên máy chủ.
- Lưu nhóm qua `OptionGroupWriter::save()` như form, nên cùng một quy tắc. Thứ tự danh mục mới nối sau danh mục đang có.

## Sửa kèm

Bốn chỗ nhỏ cần cho việc bán sang ngành khác, hoặc bạn đã nêu:

1. **Tab danh mục trống.** Thực đơn đang hiện cả danh mục không có món nào đang bán. Mẫu tạo món ở trạng thái tắt bán nên khách sẽ thấy tab trống. Chỉ hiện danh mục có món đang bán; đang tìm kiếm hay lọc giá thì tab không đổi.
2. **"Đang pha chế"** hiện cho khách ở trang theo dõi đơn, không hợp với phở hay bánh kem. Đổi thành "Đang chuẩn bị", nút của nhân viên thành "Bắt đầu chuẩn bị". Giá trị lưu trong cơ sở dữ liệu giữ nguyên.
3. **Tiêu đề và mô tả trang chủ** cho Google và khi chia sẻ link đang viết cứng "Trà sữa và đồ ăn vặt" (`layouts/app.blade.php`). Quán phở lên Google sẽ thành quán trà sữa. Lấy theo tên các danh mục đang bán, ví dụ "Phở, Bún | Đặt món online".
4. **Câu hỏi lại lúc đặt hàng.** Khi không biết cụ thể điều gì đổi, trang đang nói "Giỏ hàng, mã giảm giá hoặc phí giao vừa thay đổi. Tổng mới là...", làm khách tưởng giá đổi. Thay bằng: `Thông tin đơn vừa được cập nhật. Tổng tiền là 25.000đ. Bạn xem lại rồi bấm Đặt hàng lần nữa.` Biết rõ món nào đổi tên, đổi giá thì vẫn báo cụ thể như hiện nay.

## Quy tắc

1. Mọi mẫu phải lọt qua đúng các quy tắc của form món và form nhóm (tên không trùng, chữ in không trùng, giá từ 0, tối đa 10 nhóm mỗi món). Có test chạy hết các mẫu, nên thêm mẫu sai là test hỏng.
2. Mỗi món trong mẫu phải thêm nhanh được và đặt được ngay khi bật bán: nhóm chọn một, bắt buộc thì có lựa chọn chọn sẵn.
3. Tem mẫu của mọi món, với lựa chọn dài nhất, in đủ chữ trên tem 50 × 30 mm.
4. Giá để trống hoặc sai thì báo lỗi ngay ô đó và giữ mọi thứ đã nhập. Thiếu `form_end` thì từ chối như các form khác.
5. Nhân viên mở địa chỉ thì 403. Khóa mẫu lạ thì 404.
6. Dùng được khi tắt JavaScript. Vùng chạm từ 44 px, không tràn ngang ở 360 px.
7. Số câu truy vấn của trang xem trước không tăng theo số món quán đang có.

## Giới hạn cần biết

**Bánh kem chưa bán trọn vẹn được.** Khách cần hẹn ngày giờ lấy và ghi chữ lên bánh. Hiện chỉ có ô ghi chú cho từng món và cho cả đơn, nên quán phải gọi lại hỏi. Mẫu vẫn dùng được cho bánh có sẵn trong ngày. Hẹn ngày giờ nhận là tính năng nên làm kế tiếp nếu nhắm tới tiệm bánh, hoa, quà.

## Ngoài phạm vi

Nhập từ Excel, mẫu lưu trong cơ sở dữ liệu, ảnh cho món mẫu, giao diện theo ngành (hình minh họa của vài giao diện vẫn là ly trà), nút hoàn tác sau khi áp dụng, hẹn ngày giờ nhận, câu hỏi phụ thuộc nhau.
