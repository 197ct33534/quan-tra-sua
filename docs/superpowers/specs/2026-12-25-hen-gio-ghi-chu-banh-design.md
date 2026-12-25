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
- **Ngày nghỉ:** danh sách một ngày hoặc một khoảng ngày, kèm tên, tối đa 20 dòng.

```
Ngày nghỉ
  05/02/2027 – 10/02/2027   Nghỉ Tết    Xóa
      ⚠ 2 đơn đã hẹn trúng ngày nghỉ: ORD-…  08:00 06/02, ORD-…  17:00 07/02
  30/04/2027                Nghỉ lễ     Xóa
  [+ Thêm ngày nghỉ]
```

- Khách không hẹn được vào ngày nghỉ, và trong ngày nghỉ quán coi như đóng cửa: không đặt được "Càng sớm càng tốt"; đơn được hẹn giờ thì vẫn hẹn được cho sau kỳ nghỉ. Muốn ngưng hẳn thì dùng "Tạm ngưng" như hiện nay.
- Thêm ngày nghỉ trùng đơn đã nhận, **trùng giờ nhận hoặc trùng ngày phải làm món** (nhận ngày 12, phải bắt đầu ngày 11, mà nghỉ ngày 11), thì vẫn lưu, cảnh báo và liệt kê các đơn đó kèm link. **Không tự hủy hay dời đơn.** Danh sách này luôn hiện cạnh ngày nghỉ, không chỉ lúc vừa lưu, vì khách có thể đặt đúng lúc chủ quán đang thêm ngày nghỉ. Ngày nghỉ đã qua thì ẩn khỏi danh sách này nhưng **vẫn được giữ để tính giờ** thêm 60 ngày: ca đêm của ngày nghỉ còn kéo sang hôm sau, và hạn chuẩn bị của đơn sắp tới có thể lùi qua nó.

**Cấu hình khiến món không bao giờ đặt được** (cần đặt trước 720 giờ, mà chỉ cho hẹn xa 14 ngày): form món báo lỗi, không cho lưu, nêu số ngày cần có. Giảm "Hẹn xa nhất" làm món đang có rơi vào cảnh đó thì trang cài đặt báo lỗi và nêu tên món. Chỉ vì ngày nghỉ mà tạm thời hết giờ thì không phải lỗi cấu hình: trang món ghi `Hiện chưa có giờ nhận phù hợp` và trang đặt hàng nêu lý do.

Mẫu Bánh kem được cập nhật: ba bánh kem cần đặt trước 24 giờ và có ô "Chữ ghi lên bánh"; cupcake, tiramisu thì không. "Thêm món giống" chép cả hai cài đặt này.

## Khách đặt hàng

**Trang món:** ô chữ nằm dưới các nhóm lựa chọn, đếm ký tự, không bắt buộc. Số lượng từ 2 thì có câu: `Cả 2 phần ghi giống nhau. Muốn ghi khác nhau, bạn thêm từng phần vào giỏ nhé.` Món cần đặt trước ghi rõ `Cần đặt trước 24 giờ`.

**Giỏ:** cùng món, cùng lựa chọn mà **khác chữ là hai dòng riêng**; cùng chữ thì gộp số lượng. Dòng có từ 2 phần thì có nút **Tách dòng**: tách ra một phần thành dòng riêng để ghi chữ khác. Hai dòng đã tách không tự gộp lại dù chữ giống nhau. Chữ hiện nguyên văn trong ngoặc kép, sửa ngay trong giỏ như ghi chú món. Ghi chú món vẫn riêng như cũ.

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
- Khi nào đặt được gì (ngày nghỉ tính như đang đóng):

| Cài đặt | Giỏ hàng | Đang mở | Đang đóng |
|---|---|---|---|
| Chỉ khi có món cần đặt trước | Không có món đó | Đặt ngay | Không nhận, như hiện nay |
| Chỉ khi có món cần đặt trước | Có ít nhất một món đó | Hẹn giờ | Hẹn giờ |
| Mọi đơn | Không có món đó | Đặt ngay hoặc hẹn giờ | Hẹn giờ |
| Mọi đơn | Có ít nhất một món đó | Hẹn giờ | Hẹn giờ |
| Tạm ngưng | Bất kỳ | Không nhận | Không nhận |

  Quán cũ mặc định ở dòng đầu, nên không tự nhận đơn ngoài giờ sau khi nâng cấp.
- Giao tận nơi thì ghi rõ đây là **giờ khách mong muốn**, không phải cam kết: `Giờ bạn muốn nhận. Quán giao quanh giờ này.` Phần mềm chưa tính quãng đường.
- Không có JavaScript thì hai ô chọn hiện đủ ngày và giờ, máy chủ kiểm tra và báo giờ sớm nhất. Có JavaScript thì ngày nào chỉ hiện giờ của ngày đó.

## Quán nhận và làm đơn

- **Hai mốc trên mỗi đơn hẹn:** giờ khách nhận, và **hạn bắt đầu chuẩn bị**. Hạn này được tính và lưu vào đơn lúc đặt, nên chủ quán sửa số giờ đặt trước của món về sau không làm đổi đơn đã nhận.
- Đơn đã xác nhận mà hạn bắt đầu từ ngày mai trở đi thì nằm trong mục gập "Đơn hẹn các ngày sau (5)", nhóm theo ngày phải bắt đầu làm. **Tới ngày phải bắt đầu làm, không phải ngày khách lấy, thì đơn tự vào lại cột.** Nhân viên bấm làm sớm hơn ngay trong mục đó cũng được. Đơn chờ xác nhận luôn ở cột đầu.

| Lúc | Thẻ đơn hẹn 08:00 chủ nhật, cần 24 giờ |
|---|---|
| Thứ sáu | Trong mục gập, dưới ngày thứ bảy |
| Thứ bảy, trước 08:00 | Trong cột, `Cần chuẩn bị hôm nay, trước 08:00` |
| Thứ bảy, sau 08:00, chưa bắt đầu làm | `Quá hạn chuẩn bị 2 giờ`, nền vàng đậm |
| Chủ nhật, sau 08:00, chưa sẵn sàng | `Trễ hẹn 15 phút`, nền đỏ |

- Thẻ luôn có dòng `Hẹn 08:00 chủ nhật, 27/12`. Món không cần đặt trước (tô phở hẹn 18:00) thì không có hạn bắt đầu riêng: đơn vào cột từ đầu ngày hẹn và chỉ có nhãn `Trễ hẹn` khi quá giờ. Trong cột chờ xác nhận và đã xác nhận, xếp theo hạn bắt đầu; các cột sau xếp theo giờ hẹn; đơn thường tính theo lúc đặt.
- **Nhãn tự đổi khi đồng hồ chạy qua mốc**, không cần có đơn mới. Bàn đơn đã có nhịp 20 giây để đếm "5 phút trước"; nhịp đó cập nhật luôn các nhãn này, không tải lại bàn. Lấy giờ máy chủ làm chuẩn (gửi kèm trong mỗi lần kiểm tra đơn mới), vì đồng hồ máy tính ở quán có thể sai. Qua ngày mới thì bàn vẫn tự tải lại như hiện nay, và đó là lúc đơn trong mục gập vào cột.
- Danh sách đơn lọc được theo ngày hẹn.
- **Tem:** thêm giờ hẹn cạnh mã đơn, và chữ ghi lên bánh in đậm một dòng riêng, nguyên văn từng chữ hoa thường: `Chữ: "Chúc mừng sinh nhật bé Na"`. Hai bánh hai lời chúc ra hai tem khác nhau. Dài quá thì sang tem tiếp như hiện nay, không cắt chữ. Script chia tem dựng lại tem từ từng phần nó biết (tên, lựa chọn, ghi chú), nên phần chữ phải thêm vào cả script chứ không chỉ vào trang; thiếu là mất chữ lúc in.
- **Bill, chi tiết đơn, tin Telegram, Zalo:** có giờ hẹn ở đầu và chữ của từng món.
- **Đổi giờ:** khách gọi xin dời thì nhân viên đổi giờ hẹn ở trang chi tiết đơn, khi đơn chưa chuyển sang giao. Hạn bắt đầu được tính lại theo số giờ đã lưu trong đơn. Nhân viên chọn được giờ sớm hơn mức đặt trước và cả ngày nghỉ, vì họ biết quán làm kịp không; trang nhắc trước khi lưu.
  - Lưu thì khóa dòng đơn, kiểm tra lại cả trạng thái lẫn giờ hẹn mà nhân viên đang nhìn thấy. Khác thì không ghi, báo `Giờ hẹn vừa được đổi thành 10:00 chủ nhật, 27/12. Bạn xem lại rồi lưu lại nhé.` hoặc `Đơn vừa chuyển sang Đang chuẩn bị. Bạn hỏi lại người làm rồi lưu lại nhé.`, để người đổi giờ biết thợ đã bắt tay làm.
  - Lịch sử ghi ai đổi, từ giờ nào sang giờ nào, là **loại sự kiện riêng**. Mốc "Đã xác nhận 09:00" trên trang khách phải giữ nguyên 09:00.
  - Trang đơn của khách đang mở thì tự tải lại và thấy giờ mới, như khi đổi trạng thái.

## Cách tính giờ

Một hàm duy nhất trả lời: đơn hẹn lúc này thì **muộn nhất phải bắt đầu làm lúc nào**. Trang đặt hàng, bước tạo đơn, bàn đơn và đổi giờ cùng dùng nó.

1. Từ giờ hẹn, lùi lại đúng số giờ của món cần lâu nhất. Giờ ban đêm quán đóng cửa vẫn được tính (bánh nằm trong tủ).
2. **Gặp ngày nghỉ thì đồng hồ dừng:** cả ngày nghỉ không được tính.
3. Rơi vào lúc quán đóng cửa thì lùi tiếp về giờ đóng cửa gần nhất trước đó, vì lúc đó không có ai để làm.
4. **Món cần tới 72 giờ thì phải làm trọn vẹn sau kỳ nghỉ:** từ hạn bắt đầu (đã điều chỉnh ở bước 3) tới giờ hẹn không được chạm ngày nghỉ nào. Bánh kem là đồ tươi, làm trước Tết giao sau Tết thì không bán được. Món cần lâu hơn (quà đặt riêng) được bắt đầu trước kỳ nghỉ, nhưng 72 giờ cuối phải ở sau; nếu không thì món 30 ngày sẽ không bán được cả tháng sau mỗi ngày nghỉ.

Một giờ hẹn hợp lệ khi: nằm trong giờ mở cửa của ngày không nghỉ, và hạn bắt đầu chưa qua. Quán mở qua đêm (18:00 đến 02:00) thì 01:00 tính là ca của ngày hôm trước, kể cả khi xét ngày nghỉ.

Đã thử thuật toán, quán mở 08:00 đến 22:00, nghỉ 05/02 đến 10/02:

| Đặt lúc | Cần | Sớm nhất nhận được | Bắt đầu làm |
|---|---|---|---|
| 23:00 thứ sáu 25/12 | 24 giờ | 08:00 chủ nhật 27/12 | 08:00 thứ bảy |
| 10:00 thứ sáu 25/12 | 24 giờ | 10:00 thứ bảy 26/12 | ngay |
| 23:00 thứ bảy 26/12 | 6 giờ | 14:00 chủ nhật 27/12 | 08:00 chủ nhật |
| hẹn trước, 08:00 chủ nhật | 6 giờ | | trước 22:00 thứ bảy |
| 09:00 ngày 04/02 | 24 giờ | 08:00 ngày 12/02 | 08:00 ngày 11/02 |
| trước kỳ nghỉ, muốn lấy sau Tết | 6 giờ | 14:00 ngày 11/02 | 08:00 ngày 11/02 |
| như trên | 72 giờ | 08:00 ngày 14/02 | 08:00 ngày 11/02 |
| như trên | 96 giờ | 08:00 ngày 14/02 | 08:00 ngày 04/02 |

Quán mở 18:00 đến 02:00, nghỉ ngày 10/02: 23:00 ngày 10 nghỉ, 01:00 ngày 11 **vẫn nghỉ**, 18:00 ngày 11 mở lại.

## Dữ liệu

Một migration chỉ thêm cột, không đổi dữ liệu đang có:

| Bảng | Cột |
|---|---|
| `products` | `lead_hours` (mặc định 0), `text_prompt`, `text_max` |
| `orders` | `scheduled_for` (null là càng sớm càng tốt), `prepare_at`, `lead_hours`; chỉ mục trên hai mốc giờ |
| `order_status_logs` | `event_type`, mặc định `status`; đổi giờ là `rescheduled` |
| `order_items` | `text_prompt`, `text` (chép lúc đặt, chủ quán đổi tên ô về sau không ảnh hưởng đơn cũ) |

Ngày nghỉ là một dòng JSON trong bảng `settings`. Dòng đổi giờ trong `order_status_logs` ghi giờ cũ, giờ mới vào `note`; bàn đơn ở máy khác nhờ đó cũng tự làm mới. Mọi nơi đọc mốc trạng thái chỉ đọc `event_type = status`. Giờ lưu theo giờ Việt Nam như các cột hiện nay.

## Quay lui

`down()` từ chối **trước khi bỏ bất kỳ cột nào** nếu đã có đơn hẹn giờ, chữ ghi trên món của đơn, hay nhật ký đổi giờ, và nêu số lượng từng loại: quay lui lúc đó thì đơn và tiền còn nhưng mất giờ nhận và lời chúc. Chưa có thì quay lui được; cài đặt số giờ đặt trước và ô chữ của món bị bỏ. Cùng cách làm với migration đợt B; `DEPLOYMENT.md` ghi rõ.

## Quy tắc

1. Giờ hẹn, giờ mở cửa, ngày nghỉ và chế độ nhận đơn được **đọc lại từ cơ sở dữ liệu** và kiểm tra lại trong giao dịch tạo đơn (cài đặt quán đang được nhớ suốt một yêu cầu, nên đọc bình thường là bản cũ): trong giờ mở cửa, đúng mốc 30 phút, không sớm hơn giờ sớm nhất, không xa quá số ngày cho phép. Sai thì chưa tạo đơn, nêu giờ sớm nhất, giữ mọi thứ đã nhập.
2. Khách mở trang lâu làm giờ đã chọn trôi qua thì báo lại chứ không tự dời giờ.
3. Mã dòng giỏ chỉ thêm phần chữ khi có chữ, nên giỏ đang có lúc nâng cấp không đổi mã.
4. Chữ được bỏ khoảng trắng thừa và xuống dòng, còn lại giữ nguyên văn. Quá số ký tự thì báo lỗi, không tự cắt.
5. Chủ quán bỏ ô chữ, hoặc giảm số ký tự xuống dưới chữ đã nhập, khi món đang trong giỏ khách: dòng đó báo khách sửa lại, không tự bỏ hay cắt chữ. **Đổi tên ô chữ** thì phải xác nhận lại lúc đặt, dù chữ không đổi: `Chữ ghi lên bánh nay là Lời nhắn trên thiệp`.
6. Mã xác nhận đặt hàng gồm cả tên ô chữ và chữ của từng dòng, để giỏ bị sửa ở tab khác thì phải xác nhận lại.
7. Đặt lại đơn cũ **không** chép lời chúc và giờ hẹn cũ. Đơn cũ có hai bánh hai lời chúc thì vào giỏ vẫn là hai dòng, để khách điền lại từng bánh.
8. Đơn cũ và quán không dùng tính năng này: trang món, giỏ, đặt hàng, tem, bill giữ nguyên từng chữ.
9. Báo cáo doanh thu vẫn tính theo ngày hoàn thành.
10. Dùng được khi tắt JavaScript, ở 360 px, vùng chạm từ 44 px. Số truy vấn của bàn đơn không tăng theo số đơn.

## Ngoài phạm vi

Đặt cọc (đợt F), giới hạn số đơn mỗi khung giờ, ngày nghỉ lặp hằng năm, lịch riêng từng nhân viên, tính thời gian giao theo quãng đường, nhắc tự động trước giờ hẹn, ảnh mẫu khách gửi, chữ có tính tiền (dùng nhóm lựa chọn có phụ thu), nhiều ô chữ cho một món.
