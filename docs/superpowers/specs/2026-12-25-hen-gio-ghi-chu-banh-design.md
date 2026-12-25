# Hẹn giờ nhận và ghi chữ theo từng chiếc bánh (đợt E)

Ngày 25/12/2026. Tiếp theo [Bộ mẫu theo ngành](2026-12-25-bo-mau-theo-nganh-design.md). Đợt sau là F, đặt cọc.

## Mục tiêu

Tiệm bánh nhận được đơn trọn vẹn qua website, không phải gọi lại hỏi "lấy lúc nào, ghi chữ gì". Dùng được luôn cho hoa (thiệp), quà, và quán ăn muốn nhận đặt trước.

**Xong khi:** 23 giờ, quán đã đóng cửa, khách vẫn đặt được hai bánh kem giống hệt nhau với hai lời chúc khác nhau, lấy 17:00 ngày kia; thợ bánh nhìn tem và bàn đơn là làm đúng, không cần hỏi lại. Quán trà sữa không bật gì thì không thấy khác hôm nay.

## Hiện trạng ảnh hưởng tới thiết kế

- Quán đóng cửa thì trang đặt hàng bị chặn hẳn, nên không đặt trước cho ngày mai được.
- Giỏ gộp hai dòng cùng món, cùng lựa chọn làm một và nối ghi chú lại với nhau.
- Bàn đơn xếp theo lúc đặt. Đơn cho tuần sau sẽ nằm trên đầu cột, che đơn cần làm ngay.

## Cách làm

**Giờ nhận:**

1. Ghi trong ô ghi chú. Không kiểm tra được giờ mở cửa hay thời gian chuẩn bị, không xếp được bàn đơn. Loại.
2. Hẹn giờ riêng cho từng món. Một đơn có thể giao nhiều lần, kéo theo nhiều phí giao, nhiều trạng thái. Loại; khách cần hai giờ khác nhau thì đặt hai đơn.
3. **Chọn: một giờ nhận cho cả đơn.** Giờ sớm nhất tính theo món cần chuẩn bị lâu nhất trong giỏ.

**Chữ ghi lên bánh:**

1. Dùng ghi chú món đang có. Ghi chú lẫn lời dặn ("ít ngọt, ghi Chúc mừng"), không giới hạn độ dài, và bị nối khi gộp dòng. Loại.
2. Thêm kiểu nhóm lựa chọn "điền chữ". Hợp lý về lâu dài, nhưng động tới mọi chỗ đang đọc nhóm lựa chọn (giá, mặc định, bật tắt, nhóm trùng tên) chỉ để có một ô chữ. Loại.
3. **Chọn: mỗi món có thể có một ô chữ riêng.** Chủ quán đặt tên ô ("Chữ ghi lên bánh", "Lời nhắn trên thiệp") và số ký tự tối đa.

## Chủ quán cài đặt

Trong form món, thêm một phần "Đặt trước và ghi chữ", mặc định trống:

- **Cần đặt trước** bao nhiêu giờ, 0 đến 720. Bỏ trống hoặc 0 là làm ngay được.
- **Ô chữ khách điền:** tên ô (tối đa 60 ký tự; bỏ trống là không hỏi) và số ký tự tối đa (1 đến 100, mặc định 40).

Trong Cài đặt quán:

- **Nhận đơn hẹn giờ:** "Chỉ khi có món cần đặt trước" (mặc định) hoặc "Mọi đơn".
- **Hẹn xa nhất** bao nhiêu ngày, 1 đến 60, mặc định 14.

Mẫu Bánh kem được cập nhật: ba bánh kem cần đặt trước 24 giờ và có ô "Chữ ghi lên bánh"; cupcake, tiramisu thì không. "Thêm món giống" chép cả hai cài đặt này.

## Khách đặt hàng

**Trang món:** ô chữ nằm dưới các nhóm lựa chọn, đếm ký tự, không bắt buộc. Số lượng từ 2 thì có câu: `Cả 2 phần ghi giống nhau. Muốn ghi khác nhau, bạn thêm từng phần vào giỏ nhé.` Món cần đặt trước ghi rõ `Cần đặt trước 24 giờ`.

**Giỏ:** cùng món, cùng lựa chọn mà **khác chữ là hai dòng riêng**; cùng chữ thì gộp số lượng. Chữ hiện nguyên văn trong ngoặc kép, sửa bằng nút "Sửa món" đang có. Ghi chú món vẫn riêng như cũ.

**Thêm nhanh:** món có ô chữ không có nút thêm nhanh mà có nút "Chọn", vì thêm nhanh là khách không biết quán có ghi chữ. Trang xem trước mẫu của đợt D ghi `Khách điền Chữ ghi lên bánh` (màu vàng) cho các món này.

**Trang đặt hàng**, khi quán nhận hẹn giờ cho đơn này:

```
Bạn nhận lúc nào?
  ( ) Càng sớm càng tốt
  (•) Hẹn giờ     [Chủ nhật, 27/12 ▾]  [17:00 ▾]
      Sớm nhất 08:00 chủ nhật, 27/12, vì Bánh kem socola cần đặt trước 24 giờ.
```

(Ví dụ: khách đặt lúc 23:00 thứ sáu, 25/12. Đủ 24 giờ là 23:00 thứ bảy, lúc đó quán đã đóng cửa, nên sớm nhất là giờ mở cửa chủ nhật.)

- Giờ chia mỗi 30 phút, trong giờ mở cửa của quán, kể cả quán mở qua đêm. Chế độ "Luôn nhận đơn" vẫn dùng giờ mở cửa cho đơn hẹn, vì phải có người ở quán.
- Có món cần đặt trước thì không có "Càng sớm càng tốt".
- **Quán đang đóng cửa:** vẫn đặt được đơn hẹn giờ, không đặt được "Càng sớm càng tốt". Quán **tạm ngưng** thì không nhận đơn nào, như hiện nay.
- Giao tận nơi thì giờ hẹn là giờ giao. Nhãn đổi theo cách nhận: "Giờ lấy", "Giờ giao".
- Không có JavaScript thì hai ô chọn hiện đủ ngày và giờ, máy chủ kiểm tra và báo giờ sớm nhất. Có JavaScript thì ngày nào chỉ hiện giờ của ngày đó.

## Quán nhận và làm đơn

- **Bàn đơn:** thẻ đơn có dòng nổi bật `Hẹn 17:00 chủ nhật, 27/12`. Trong mỗi cột, xếp theo lúc cần xong: đơn hẹn theo giờ hẹn, đơn thường theo lúc đặt.
- Đơn **đã xác nhận** mà hẹn từ ngày mai trở đi rời khỏi cột, nằm trong mục gập "Đơn hẹn các ngày sau (5)", nhóm theo ngày. Đến ngày hẹn thì tự vào lại cột. Đơn chờ xác nhận luôn ở cột đầu, dù hẹn ngày nào.
- Quá giờ hẹn mà chưa sẵn sàng thì thẻ ghi `Trễ hẹn` nền đỏ.
- Danh sách đơn lọc được theo ngày hẹn.
- **Tem:** thêm giờ hẹn cạnh mã đơn, và chữ ghi lên bánh in đậm một dòng riêng, nguyên văn từng chữ hoa thường: `Chữ: "Chúc mừng sinh nhật bé Na"`. Hai bánh hai lời chúc ra hai tem khác nhau. Dài quá thì sang tem tiếp như hiện nay, không cắt chữ.
- **Bill, chi tiết đơn, tin Telegram, Zalo:** có giờ hẹn ở đầu và chữ của từng món.
- **Đổi giờ:** khách gọi xin dời thì nhân viên đổi giờ hẹn ở trang chi tiết đơn, tới khi đơn chuyển sang giao. Ghi vào lịch sử đơn ai đổi, từ giờ nào sang giờ nào. Nhân viên được chọn giờ sớm hơn mức đặt trước, vì họ biết quán làm kịp không.

## Dữ liệu

Một migration chỉ thêm cột, không đổi dữ liệu đang có:

| Bảng | Cột |
|---|---|
| `products` | `lead_hours` (mặc định 0), `text_prompt`, `text_max` |
| `orders` | `scheduled_for` (null là càng sớm càng tốt), có chỉ mục |
| `order_items` | `text_prompt`, `text` (chép lúc đặt, chủ quán đổi tên ô về sau không ảnh hưởng đơn cũ) |

Nhật ký đổi giờ dùng bảng `order_status_logs` đang có, ghi vào cột `note`; bàn đơn ở máy khác nhờ đó cũng tự làm mới. Giờ lưu theo giờ Việt Nam như các cột hiện nay.

## Quy tắc

1. Giờ hẹn được kiểm tra lại lúc tạo đơn, theo giỏ và cài đặt lúc đó: trong giờ mở cửa, đúng mốc 30 phút, không sớm hơn giờ sớm nhất, không xa quá số ngày cho phép. Sai thì chưa tạo đơn, nêu giờ sớm nhất, giữ mọi thứ đã nhập.
2. Khách mở trang lâu làm giờ đã chọn trôi qua thì báo lại chứ không tự dời giờ.
3. Mã dòng giỏ chỉ thêm phần chữ khi có chữ, nên giỏ đang có lúc nâng cấp không đổi mã.
4. Chữ được bỏ khoảng trắng thừa và xuống dòng, còn lại giữ nguyên văn. Quá số ký tự thì báo lỗi, không tự cắt.
5. Chủ quán bỏ ô chữ hoặc giảm số ký tự khi món đang trong giỏ khách: dòng đó báo khách chọn lại, không tự bỏ chữ.
6. Mã xác nhận đặt hàng gồm cả chữ của từng dòng, để giỏ bị sửa ở tab khác thì phải xác nhận lại.
7. Đặt lại đơn cũ **không** chép lời chúc và giờ hẹn cũ. Món có ô chữ thì nhắc khách điền lại.
8. Đơn cũ và quán không dùng tính năng này: trang món, giỏ, đặt hàng, tem, bill giữ nguyên từng chữ.
9. Báo cáo doanh thu vẫn tính theo ngày hoàn thành.
10. Dùng được khi tắt JavaScript, ở 360 px, vùng chạm từ 44 px. Số truy vấn của bàn đơn không tăng theo số đơn.

## Ngoài phạm vi

Đặt cọc (đợt F), giới hạn số đơn mỗi khung giờ, lịch nghỉ lễ, nhắc tự động trước giờ hẹn, ảnh mẫu khách gửi, chữ có tính tiền (dùng nhóm lựa chọn có phụ thu), nhiều ô chữ cho một món.

**Nên biết trước Tết:** chưa có lịch nghỉ thì quán nghỉ Tết vẫn bị hẹn vào ngày nghỉ. Cách tạm là giảm "Hẹn xa nhất". Nếu quán thật dùng trước Tết thì nên đưa lịch nghỉ vào đợt này.
