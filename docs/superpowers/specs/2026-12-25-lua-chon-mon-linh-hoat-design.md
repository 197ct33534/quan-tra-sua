# Lựa chọn món linh hoạt

Ngày 25/12/2026. Trạng thái: **đã duyệt**. Người đọc: người lập kế hoạch, người viết code và người review.

## Mục đích

Phần mềm sẽ được bán cho nhiều ngành hơn trà sữa: trước hết là đồ ăn, đồ uống, sau đó là tiệm bánh, hoa, quà.
Điểm chặn hiện nay: mỗi món chỉ thuộc một trong hai kiểu viết cứng trong code. "Đồ uống" có size, đường, đá, topping. Mọi món còn lại luôn bị hỏi độ cay.
Bánh kem cũng bị hỏi "cay ít hay cay nhiều", còn tô phở thì không chọn được tô lớn hay thêm trứng.

Sau thay đổi này, chủ quán tự tạo các câu hỏi cho từng món mà không cần sửa code.

**Mục tiêu**

1. Bán được cà phê, bánh mì, cơm, phở, pizza, bánh kem với đúng câu hỏi của ngành đó.
2. Món không cần hỏi gì thì không hỏi gì (chai nước, gói bánh).
3. Quán trà sữa đang chạy nâng cấp xong vẫn bán như cũ: cùng món, cùng giá, cùng lựa chọn mặc định, cùng chữ trên tem ly. Đơn cũ vẫn xem, in và đặt lại được.

**Không được xảy ra**

- Khách bị tính một số tiền khác số đã thấy khi bấm đặt.
- Quán nhận đơn thiếu lựa chọn bắt buộc, hoặc tem in thiếu chữ, mà không ai biết.
- Mất chi tiết món trên đơn cũ.
- Chủ quán thấy khó dùng hơn hiện nay khi chỉ muốn thêm một topping.

## Cách làm đã cân nhắc

1. **Thêm công tắc cho từng kiểu câu hỏi** (có size, có đường, có cay, có cốt bánh...). Nhanh nhất lúc đầu, nhưng mỗi ngành mới lại phải sửa code. Loại.
2. **Mỗi món tự giữ danh sách lựa chọn riêng.** Dễ hiểu, nhưng 40 món có topping thì hết trân châu phải tắt 40 lần. Loại.
3. **Chọn: nhóm lựa chọn dùng chung, kèm nhóm riêng của món.** Topping, đường, đá tạo một lần rồi gắn vào nhiều món. Size có phụ thu khác nhau theo món thì để riêng trong món đó. Tốn công hơn hai cách trên vì phải chuyển dữ liệu cũ.

Chủ dự án đã chọn cách 3 và yêu cầu bổ sung bốn điểm trước khi viết code: lựa chọn mặc định do chủ quán đặt, kiểm tra lại giá khi đặt hàng, tem không mất chữ, quy trình nâng cấp an toàn. Bản này đã có đủ bốn điểm, cùng ba điểm chốt thêm: khóa phiên giỏ hàng, so lựa chọn mặc định khi thêm nhanh, phạm vi khi tắt hàng loạt.

## Chia đợt

Mỗi đợt là một lần triển khai riêng, xong đợt trước mới sang đợt sau.

| Đợt | Nội dung | Vì sao tách |
|---|---|---|
| A | Khóa phiên giỏ hàng; kiểm tra lại giá khi đặt hàng; tem không mất chữ; `deploy.sh` có bảo trì và sao lưu | Không đổi cơ sở dữ liệu, sửa lỗi đang có ở bản hiện tại. `deploy.sh` mới phải có sẵn trên máy chủ trước đợt B: lúc triển khai, máy chủ chạy bản script cũ rồi mới kéo bản mới về |
| B | Nhóm lựa chọn, chuyển dữ liệu, các trang quản trị và trang khách | Phần lõi |
| C | Nhân bản nhóm, thêm món giống món có sẵn, nhân viên tắt lựa chọn riêng | Tiện dụng, không chặn việc bán hàng |

## Chủ quán và khách sẽ thấy gì

### Trang "Lựa chọn món" (thay trang Topping)

```
Lựa chọn món                                   [+ Thêm nhóm]
┌──────────────────────────────────────────────────────────┐
│ Topping      Chọn nhiều · không bắt buộc · 40 món   Sửa  │
│   Trân châu đen     +5.000đ   [Còn]                      │
│   Pudding trứng     +7.000đ   [Hết]                      │
├──────────────────────────────────────────────────────────┤
│ Đường        Chọn một · bắt buộc · 40 món           Sửa  │
│   100%  70%  50%  30%  Không đường                       │
└──────────────────────────────────────────────────────────┘
Dùng mẫu có sẵn: [Size] [Đường] [Đá] [Độ cay]
```

- Nhân viên bật tắt Còn / Hết từng lựa chọn, như topping hiện nay. Chỉ chủ quán thêm, sửa, xóa.
- Nhóm dùng chung có nút "Nhân bản" (đợt C): mở form nhóm mới đã điền sẵn, chưa gắn vào món nào.
- Phần dưới của trang là "Lựa chọn riêng của món" (đợt C), gộp theo tên nhóm và tên lựa chọn. Hết ly L thì nhân viên bấm một lần cho mọi món, hoặc mở ra tắt từng món:

```
Lựa chọn riêng của món
  Size · Lớn (L)     còn ở 38/40 món    [Tắt nhiều món]   Xem từng món
```

  Cùng tên chưa chắc cùng nguyên liệu: hết ly L không có nghĩa là hết pizza L. Vì vậy "Tắt nhiều món" (và "Bật nhiều món") mở danh sách món bị ảnh hưởng, lọc được theo danh mục, bỏ chọn được từng món, và nút xác nhận ghi rõ số món: "Tắt Lớn (L) ở 32 món". Không có nút tắt tất cả mà không qua danh sách này.

- Địa chỉ cũ `/admin/toppings` chuyển hướng sang trang mới.

### Form nhóm

- Tên nhóm (khách nhìn thấy), kiểu "Chọn một" hoặc "Chọn nhiều", bắt buộc hay không. "Chọn nhiều" có thêm ô "Tối đa" (để trống là không giới hạn).
- Thứ tự mặc định của nhóm. Khi gắn nhóm vào món, món nhận số này; sửa nhóm về sau không đổi thứ tự ở những món đã gắn. Mẫu có sẵn và dữ liệu chuyển sang dùng 10, 20, 30, 40 để chen được nhóm mới vào giữa.
- Danh sách lựa chọn: tên, cộng thêm (đ), chữ in trên tem (để trống thì in tên), còn bán, thứ tự.
- Nhóm "Chọn một, bắt buộc" có cột "Chọn sẵn": chủ quán đánh dấu một lựa chọn, hoặc chọn "Để khách tự chọn". Tiệm bánh đặt được cốt vani là mặc định dù chocolate đứng đầu.
- Nhóm đang gắn với món thì đầu form báo "Thay đổi này ảnh hưởng đến 40 món". Bỏ một lựa chọn thì hỏi lại trước khi lưu.
- "Áp dụng cho": danh sách món chia theo danh mục, có nút chọn cả danh mục.

### Form món

```
Khách được chọn gì
  [x] Đường      [x] Đá      [x] Topping      [ ] Độ cay
Lựa chọn riêng của món này
  Size   (Chọn một, bắt buộc)
    Nhỏ (S)    +0đ       Size S
    Vừa (M)    +5.000đ   Size M        [+ Thêm lựa chọn]
                                        [+ Thêm nhóm riêng]
```

Mỗi nhóm có ô thứ tự; khách thấy các nhóm theo thứ tự đó, số nhỏ trước. Món không có nhóm nào thì trang món chỉ có số lượng.

Form món có thêm mục "Kiểu ảnh", chọn bằng hình minh họa: ly, đĩa, hoặc ảnh thường. Nó chỉ để giao diện chọn cách bày ảnh, không ảnh hưởng tới lựa chọn hay giá.

Danh sách món có nút "Thêm món giống món này" (đợt C): mở form món mới đã điền sẵn danh mục, giá, kiểu ảnh, nhóm dùng chung và bản sao các nhóm riêng. Tên và ảnh để trống.

**Xem trước tem.** Form món hiện tem mẫu 50 × 30 mm: chữ dài nhất của mỗi nhóm chọn một, và với nhóm chọn nhiều là các lựa chọn dài nhất, số lượng bằng "Tối đa". Nhóm không giới hạn thì lấy 3 và ghi rõ "Tem mẫu với 3 lựa chọn {tên nhóm}", vì khách có thể chọn nhiều hơn. Dưới tem ghi "Vừa 1 tem" hoặc "Cần 2 tem, nên đặt chữ in ngắn hơn". Form nhóm hiện tem mẫu chỉ có nhóm đó. Xem trước và trang in dùng chung một đoạn mã, để kết quả giống nhau.

### Trang món của khách

- Mỗi nhóm là một khối, tiêu đề là tên nhóm. "Chọn nhiều" ghi thêm "(chọn bao nhiêu cũng được)" hoặc "(tối đa 3)"; nếu bắt buộc thì ghi "(chọn ít nhất 1)".
- "Chọn một, bắt buộc" chọn sẵn lựa chọn mặc định. Không có mặc định, hoặc mặc định đã hết, thì không chọn sẵn gì và khách phải tự chọn. Hệ thống không bao giờ tự thay mặc định bằng lựa chọn khác.
- "Chọn một, không bắt buộc" có thêm ô "Không chọn", được chọn sẵn.
- Lựa chọn đã hết không hiện.
- Tem và giá đổi ngay theo lựa chọn. Form vẫn dùng được khi tắt JavaScript.

### Thêm nhanh từ thực đơn

- Nút thêm nhanh có khi mọi nhóm bắt buộc đều là "Chọn một" và mặc định còn bán. Món không có nhóm bắt buộc cũng thêm nhanh được.
- Các trường hợp còn lại, nút thành link "Chọn" sang trang món.
- Form thêm nhanh gửi kèm mã tóm tắt gồm giá và các lựa chọn mặc định khách đang thấy. Khác với server, hoặc mặc định vừa hết, thì không thêm vào giỏ mà báo "Giá hoặc lựa chọn của món này vừa đổi, bạn xem lại giúp quán nhé." kèm link sang trang món. Nhờ vậy quán đổi cốt mặc định từ vani sang chocolate cùng giá thì khách cũng không nhận nhầm. Mã chỉ để so, không bao giờ dùng để tính tiền.
- Nhóm bắt buộc mà mọi lựa chọn đều hết: món chưa mua được. Trang món báo "Món này tạm chưa có lựa chọn cho {tên nhóm}. Bạn gọi quán giúp nhé.", nút mua bị khóa, thực đơn không có nút thêm nhanh.

### Giá đổi khi món đang trong giỏ

Hiện nay giỏ giữ giá lúc thêm món và đơn dùng luôn giá đó, dù quán đã sửa. Cách mới:

- Mở giỏ hoặc trang đặt hàng thì tên, giá món và phụ thu được đọc lại từ cơ sở dữ liệu. Có đổi thì báo từng món: "Trà đào: 30.000đ nay là 35.000đ".
- Thêm tiếp một món đã có trong giỏ cũng vậy: cả dòng tính theo giá mới và báo giá cũ, giá mới.
- Bấm đặt hàng mà có gì khác với trang khách đang xem (giá, món, số lượng, mã giảm giá, phí giao) thì **chưa tạo đơn**. Khách quay lại trang đặt hàng với thông tin đã nhập còn nguyên, thấy thay đổi và tổng mới, rồi bấm đặt lần nữa để đồng ý.
- Giá giảm cũng báo và xử lý như giá tăng.

### Tem, bill, tin báo đơn

Từ đợt C có hai cách ghi: **chữ in** cho nhân viên và **chữ cho khách** (mục "Đợt C" bên dưới). Đợt B dùng chữ in ở mọi nơi.

Quy tắc của chữ in, dùng cho tem ly, bàn đơn, danh sách đơn, Telegram và Zalo:

- Nhóm "Chọn một": in chữ in trên tem của lựa chọn, để trống thì in tên.
- Nhóm "Chọn nhiều": in tên nhóm rồi chữ in của các lựa chọn (để trống thì in tên), cách nhau bằng dấu phẩy.
- Các nhóm nối bằng ` | `. Ví dụ, đúng như hiện nay: `Size M | 50% Đường | Không đá | Topping Trân châu đen, Pudding`.

Bill K80 dùng cùng chữ đó: một dòng cho các nhóm chọn một, sau đó mỗi lựa chọn của nhóm chọn nhiều một dòng `+ tên`.
Thay đổi nhỏ so với hiện nay: "100% đường (chuẩn)" trên bill thành "100% Đường".

**Tem không được mất chữ.** Tem hiện tự thu chữ tới 4pt rồi ẩn phần thừa. Cách mới:

- Chữ thu nhỏ tới mức thấp nhất là 6pt, kể cả dòng đầu và chân tem. Con số này cần in thử trên máy in tem thật rồi mới chốt.
- Vẫn không đủ thì phần còn lại sang tem tiếp theo của cùng phần đó. Ngắt giữa các lựa chọn; một đoạn quá dài thì ngắt giữa các từ.
- Mỗi tem có mã đơn, tên món (tem tiếp theo rút còn một dòng) và số thứ tự: `1/3 · tem 1/2`, `1/3 · tem 2/2`. Số ly không đổi. Ghi chú của khách luôn được in đủ.
- Trên màn hình, trước nút In, báo "2 phần cần in thêm tem" và viền đậm các tem đó. Dòng báo không in ra giấy.

Danh sách đơn dạng bảng hiện "size" sau tên món; nay hiện lựa chọn của nhóm đầu tiên nếu đó là nhóm chọn một.

## Đợt C

### Khách thấy tên đầy đủ

Chủ quán ghi "BV" để tem gọn thì khách cũng thấy "BV" trong giỏ. Ba cách đã cân nhắc:

1. **Chỉ hiện tên lựa chọn.** Ly trà sữa thành `Vừa (M) | 50% | 70%`, không biết 50% là đường hay đá. Loại.
2. **Giữ chữ in, nhắc chủ quán viết dễ hiểu** (cách của đợt B). Tem gọn và khách dễ hiểu là hai yêu cầu ngược nhau. Loại.
3. **Chọn: tên nhóm kèm tên lựa chọn.** `Size: Vừa (M) | Đường: 50% | Không đá | Topping: Trân châu đen, Pudding`.

Quy tắc của chữ cho khách:

- Nhóm "Chọn một": `{tên nhóm}: {tên}`. Tên đã chứa tên nhóm (không phân biệt hoa thường) thì chỉ ghi tên: `Không đá`, không ghi `Đá: Không đá`.
- Nhóm "Chọn nhiều": `{tên nhóm}: ` rồi các tên cách nhau bằng dấu phẩy. Các nhóm nối bằng ` | `.
- Đơn cũ đã có sẵn tên nhóm và tên trong JSON nên không phải chuyển dữ liệu.

| Nơi | Cách ghi |
|---|---|
| Trang món, thẻ món, thêm nhanh, giỏ, đặt hàng, đơn của khách, tra cứu đơn, bill K80 | Chữ cho khách |
| Tem ly, xem trước tem, bàn đơn, danh sách đơn, Telegram, Zalo | Chữ in |
| Trang chi tiết đơn của nhân viên | Chữ cho khách, để nhân viên gọi điện cho khách và tra được "BV" là gì |

Bill K80: một dòng cho các nhóm chọn một, rồi mỗi lựa chọn của nhóm chọn nhiều một dòng `+ {tên}`.

Mã xác nhận đi theo đúng những gì khách đọc:

- Khách không còn thấy chữ in, nên chỉ đổi chữ in thì **không** phải xác nhận lại. Chữ in mới vẫn được lưu vào đơn lúc đặt.
- Khách bắt đầu đọc tên nhóm, nên đổi tên nhóm **chọn một** cũng phải xác nhận lại như nhóm chọn nhiều. `Đường: 50%` thành `Đá: 50%` là món khác dù cùng id, cùng giá. Điều này thay quyết định của đợt B, khi tên nhóm chọn một chưa hiện ra ở đâu.
- Đổi tên lựa chọn hoặc kiểu chọn: phải xác nhận lại. Chỉ đổi thứ tự: không.
- Áp dụng cho cả đặt hàng, thêm nhanh và trang món đang mở.

### Thêm món giống món này

- Link ở danh sách món và trang sửa món, chỉ chủ quán thấy. Mở form món mới đã điền: danh mục, giá, kiểu ảnh, thứ tự, các nhóm dùng chung đang bật kèm thứ tự, bản sao các nhóm riêng (giữ trạng thái còn / hết và lựa chọn chọn sẵn).
- Để trống: tên, mô tả, ảnh. Không đánh dấu nổi bật. Chưa lưu gì cho tới khi bấm Lưu. Sửa bản mới không ảnh hưởng món gốc.

### Nhân bản nhóm

- Link ở mỗi nhóm dùng chung. Mở form nhóm mới đã điền, tên thêm ` (bản sao)` và không quá 60 ký tự, chưa gắn vào món nào.

### Bật tắt lựa chọn riêng của nhiều món

- Trang "Lựa chọn món" có phần dưới gộp lựa chọn riêng theo đúng tên nhóm và tên lựa chọn: `Size · Lớn (L)   còn ở 38/40 món   [Bật, tắt]`. So tên phân biệt hoa thường và dấu, không để MySQL gộp `Đá` với `Da`.
- Nút mở trang danh sách món có lựa chọn đó, chia theo danh mục, ghi rõ món nào đang còn, món nào đang hết. Có ô chọn cả danh mục và lọc theo danh mục.
- Lựa chọn nằm trong một danh mục thì chọn sẵn mọi món. Nằm ở nhiều danh mục thì **không chọn sẵn gì**, vì đó chính là trường hợp ly L và pizza L.
- Hai nút: `Tắt ở 32 món`, `Bật ở 32 món`, số là số món đang được chọn.
- Làm xong báo riêng số món **thực sự đổi** và số món đã ở sẵn trạng thái đó: `Đã tắt Lớn (L) ở 25 món. 15 món đã hết từ trước.` Món nào vì vậy hết sạch lựa chọn của nhóm bắt buộc thì cảnh báo nổi bật: `3 món hiện không thể đặt vì nhóm Size đã hết mọi lựa chọn`, kèm tên món.
- Trang mang theo mã phiên bản của **cả danh sách đang xem**: id lựa chọn, tên món, danh mục, tên nhóm, tên lựa chọn, còn hay hết. Lúc lưu, khóa các nhóm rồi tính lại mã. Khác thì không đổi gì và yêu cầu xem lại, để người bấm sau không bật lại món mà người khác vừa tắt. Danh sách quá dài bị PHP cắt cũng bị từ chối.
- Nhân viên và chủ quán đều dùng được. Không có nút bật tắt mà không qua danh sách này.

## Dữ liệu

| Bảng | Cột chính |
|---|---|
| `option_groups` | `name`, `is_multiple`, `is_required`, `max_select` (null là không giới hạn), `product_id` (null là dùng chung; có giá trị là nhóm riêng của món đó, xóa món thì xóa theo), `sort_order` |
| `options` | `option_group_id`, `name`, `label` (chữ in trên tem, null được), `price`, `is_available`, `is_default`, `sort_order` |
| `option_group_product` | `product_id`, `option_group_id` (cặp duy nhất), `sort_order` |
| `order_items.options` | JSON, null được |
| `products.image_style` | chuỗi: `cup` (ly), `plate` (đĩa), `default` (ảnh thường, dùng cho món mới). Thay phần "có phải đồ uống không" của `has_options` trong các giao diện |

Nhóm riêng cũng có dòng trong `option_group_product`, để mọi nơi đọc lựa chọn của món theo một đường.

Mỗi phần tử trong dòng giỏ hàng và trong `order_items.options` có cùng hình dạng, đã xếp theo thứ tự nhóm rồi thứ tự lựa chọn:

```json
{"group_id": 1, "group": "Topping", "multiple": true, "id": 12, "name": "Pudding", "label": null, "price": 7000}
```

Đơn cũ chỉ đọc JSON này. Sửa hay xóa nhóm về sau không làm đổi đơn đã đặt.

## Quy tắc

1. **Tiền:** `line = (giá món + tổng phụ thu các lựa chọn) * số lượng`. Phụ thu là `int` từ 0 trở lên, luôn đọc từ cơ sở dữ liệu. Công thức mã giảm giá và phí giao không đổi.
2. **Dữ liệu gửi lên:** `options[{group_id}]` cho chọn một, `options[{group_id}][]` cho chọn nhiều. FormRequest bỏ giá trị trống và gộp thành danh sách id trước khi kiểm tra.
3. **Kiểm tra khi thêm giỏ:** mọi id phải thuộc nhóm đang gắn với món và còn bán; chọn một thì tối đa 1; chọn nhiều không vượt `max_select`; nhóm bắt buộc phải có ít nhất 1. Sai thì báo lỗi, nêu tên nhóm.
4. **Mặc định chỉ dùng khi được yêu cầu:** `is_default` chỉ có ở nhóm chọn một, bắt buộc, mỗi nhóm tối đa một. Form thêm nhanh gửi `defaults` là mã tóm tắt của món, giá hiển thị và các lựa chọn mặc định (id, tên nhóm, kiểu chọn, tên lựa chọn) xếp theo id, server mới tự chọn mặc định; mặc định hết hoặc mã không khớp thì từ chối. Dùng chung hàm tạo mã với trang đặt hàng (quy tắc 6). Thiếu trường này mà thiếu lựa chọn thì báo lỗi. Nhờ vậy trang món mở từ trước khi nâng cấp không âm thầm tạo đơn sai size.
5. **Dòng giỏ:** khóa dòng gồm món và danh sách id lựa chọn đã sắp xếp. Cùng cấu hình thì cộng số lượng.
6. **Làm mới giỏ:** một hàm trong `CartService` dựng lại mọi dòng từ cơ sở dữ liệu (tên, giá, phụ thu, chữ in), kiểm tra lại quy tắc 3 và trả về danh sách thay đổi giá, đổi tên. Gọi khi mở giỏ, mở trang đặt hàng và ngay trước khi tạo đơn. Dòng không còn hợp lệ thì yêu cầu khách sửa hoặc xóa, nêu tên món. Số câu truy vấn không tăng theo số dòng.
   **Xác nhận khi đặt:** trang đặt hàng mang theo hai mã tóm tắt, một cho giao tận nơi và một cho nhận tại quán. Mỗi mã gồm các dòng (tên món, từng lựa chọn gồm id, tên nhóm, kiểu chọn và tên, ghi chú, số lượng, đơn giá), mã giảm giá, số tiền giảm, phí giao và tổng tiền của cách nhận đó. Lúc tạo đơn, server làm mới giỏ, tính lại mã giảm giá và phí giao, rồi so với mã của đúng cách nhận khách chọn. Nhờ vậy khách đổi cách nhận không bị hỏi lại vô cớ, và quán đổi phí giao không làm phiền khách tới lấy. Khác hoặc thiếu mã thì không tạo đơn. Đổi tên topping mà giữ giá cũng phải hỏi lại, để khách không nhận nhầm món; đổi lại, quán sửa lỗi chính tả thì vài khách phải bấm đặt hai lần. Cách này đúng cả khi khách mở hai tab. Mã giảm giá không còn dùng được vẫn chặn đặt hàng và báo lý do như hiện nay.
   **Khóa phiên:** mọi yêu cầu trong cùng một phiên chạy lần lượt. Không chỉ khóa các route giỏ hàng, vì Laravel ghi lại toàn bộ phiên ở cuối mọi yêu cầu, kể cả trang chỉ xem; một trang tải chậm vẫn ghi đè giỏ vừa đổi. Đã đo trên code hiện tại: 20 yêu cầu thêm món đồng thời chỉ còn 5 đến 8 ly, bật khóa toàn phiên thì đủ 20. Chờ khóa quá lâu thì báo khách thử lại, không hiện trang lỗi.
7. **Giỏ cũ trong phiên:** dòng không có khóa `options` (tạo trước nâng cấp) bị coi là không còn hợp lệ, báo khách chọn lại món đó. Trang giỏ vẫn mở được.
8. **Đặt lại đơn cũ:** dùng id trong JSON và giá hiện tại. Có id null, đã xóa hoặc đã hết thì bỏ qua món đó và báo tên, như hiện nay. Nhóm "chọn một, bắt buộc" mà đơn cũ không có lựa chọn nào (đơn đặt trước khi có đường, đá, cay, hoặc nhóm quán mới thêm) thì lấy mặc định, và báo khách xem lại món đó trong giỏ. Đây là ngoại lệ duy nhất của quy tắc 4. Không có mặc định, mặc định đã hết, hoặc thiếu nhóm "chọn nhiều, bắt buộc" thì bỏ qua món.
9. **Sửa món:** cập nhật lựa chọn theo id, không xóa rồi tạo lại, để giỏ của khách và nút đặt lại không hỏng. Id gửi lên phải thuộc đúng nhóm, nhóm riêng phải thuộc đúng món. Dữ liệu đã bị người khác đổi từ lúc mở form (kể cả nhân viên vừa tắt một lựa chọn) thì không lưu, yêu cầu tải lại. Form bị PHP cắt vì quá dài thì từ chối, ở cả trang quản trị và trang món.
10. **Xóa:** nhóm dùng chung còn gắn với món thì không xóa được, báo số món đang dùng.
11. **Giới hạn:** mỗi món tối đa 10 nhóm, mỗi nhóm tối đa 100 lựa chọn, tên nhóm tối đa 60 ký tự, tên lựa chọn tối đa 255 ký tự, chữ in trên tem tối đa 40 ký tự, `max_select` từ 1 đến 100.
12. **Giá hiển thị:** giá món cộng phụ thu của lựa chọn mặc định trong các nhóm chọn một, bắt buộc. Nhóm bắt buộc không có mặc định còn bán thì cộng mức phụ thu thấp nhất còn bán và ghi "Từ" trước giá. Dùng cho thẻ món, trang chủ, ảnh chia sẻ và dữ liệu tìm kiếm. Tính ở một chỗ trong `Product`.
13. **Số câu truy vấn** ở trang chủ, thực đơn, danh sách món admin không tăng theo số món.
14. **Quyền:** nhân viên chỉ đổi được còn / hết, ở nhóm dùng chung (đợt B) và nhóm riêng (đợt C). Bật tắt nhiều món nhận danh sách id lựa chọn đã xác nhận, không nhận tên; id phải thuộc nhóm riêng có đúng tên nhóm và tên lựa chọn đang xem.

## Nâng cấp quán đang chạy

### Chuyển dữ liệu

Hai migration tách nhau: một tạo bảng và cột, một chuyển dữ liệu trong transaction để lỗi giữa chừng thì chạy lại được.

| Dữ liệu cũ | Thành |
|---|---|
| Size của từng món đồ uống | Nhóm riêng "Size" của món đó, chọn một, bắt buộc. Tên giữ nguyên, chữ in là `Size {mã}` |
| Món đồ uống chưa có size | Nhóm "Size" trống, món vẫn chưa mua được như hiện nay |
| Mức đường, mức đá | Hai nhóm dùng chung, chọn một, bắt buộc, gắn với mọi món đồ uống. Tên và chữ in: `50%` và `50% Đường`; mức 0 là `Không đường`, chữ in để trống |
| Bảng topping | Nhóm dùng chung "Topping", chọn nhiều, gắn với mọi món đồ uống. Giữ giá và trạng thái còn / hết. Xếp theo tên như hiện nay |
| Độ cay | Nhóm dùng chung "Độ cay", chọn một, bắt buộc, gắn với mọi món còn lại |
| Món trong đơn cũ | Điền `order_items.options`. Phụ thu size = `options_fee` trừ tổng giá topping, để tổng phụ thu khớp đúng tiền đã thu. Không tìm được lựa chọn tương ứng thì `id` là null. Đơn đời đầu không có đường, đá, cay thì để thiếu, không tự điền |
| Lựa chọn mặc định | Giữ đúng hiện nay: size đầu tiên, 100% đường, 100% đá, không cay |
| `products.has_options` | Bật thành `image_style = cup`, tắt thành `plate`, để hình ảnh các giao diện giữ nguyên |

- Thứ tự nhóm: Size 10, Đường 20, Đá 30, Topping 40. Độ cay 10.
- Cài mới, chưa có món và topping: không tạo nhóm nào.
- Các cột cũ (`products.has_options`, `order_items.size/sugar/ice/spice/toppings`) và bảng cũ (`product_sizes`, `toppings`) được giữ nguyên nhưng code không đọc hay ghi nữa. Xóa chúng là việc của một lần nâng cấp sau.
- Chạy được trên MySQL 8 và SQLite.

### Tự đối chiếu

Bảng và cột cũ còn nguyên nên so được trước và sau ngay trong migration chuyển dữ liệu, trước khi ghi nhận transaction:

- Số món, số đơn, số dòng đơn, tổng tiền các đơn: không đổi.
- Từng món: giá hiển thị, số size, số topping và lựa chọn mặc định khớp cách tính cũ.
- Từng dòng đơn: chữ trên tem khớp cách in cũ, tổng phụ thu trong JSON bằng `options_fee`.

In bảng tóm tắt ra màn hình. Lệch bất kỳ chỗ nào thì dừng, nêu món hoặc đơn bị lệch, và hoàn tác phần chuyển dữ liệu.

### Quy trình triển khai

`deploy.sh` (đợt A) làm lần lượt:

1. Kiểm tra thư mục code không có sửa đổi dở dang.
2. Bật bảo trì bằng `php artisan down` với trang 503 của quán và một link bí mật để người triển khai vẫn vào được. Lúc này không ai đặt hàng hay sửa thực đơn được.
3. Chờ mọi yêu cầu đang ghi dữ liệu xong, bằng khóa tệp mà mỗi yêu cầu ghi đều giữ, rồi sao lưu cơ sở dữ liệu ra thư mục nằm ngoài dự án, tên có ngày giờ, chỉ người triển khai đọc được. Sao lưu lỗi hoặc file không trọn vẹn thì dừng.
4. Kéo code, cài thư viện, build, migrate, nạp cache.
5. Mở bán lại. Chạy với `--kiem-tra` thì giữ bảo trì, in link bí mật để đặt thử, và nhắc lệnh `php artisan up`.

Cài lần đầu, khi chưa có thư viện hay bảng nào, thì bỏ qua bước 2 và 3.

Lỗi ở bất kỳ bước nào từ bước 2 thì giữ nguyên bảo trì, in ra bước bị lỗi và đường dẫn file sao lưu.

Migration cần kiểm tra tay có dòng đánh dấu `@can-kiem-tra`. Trước khi bật bảo trì, `deploy.sh` xem bản sắp kéo về có migration nào mang dấu này mà chưa chạy không; có mà thiếu `--kiem-tra` thì từ chối và không đụng gì tới quán đang bán. Migration chuyển dữ liệu của đợt B mang dấu này.

Với đợt B, người triển khai đọc bảng đối chiếu, đặt thử một đơn, xem tem và bill, hủy đơn thử, rồi mới mở bán.

### Quay lui

- **Chưa mở bán lại:** khôi phục file sao lưu và quay về bản code trước. Không mất gì.
- **Đã mở bán và có đơn mới:** không khôi phục sao lưu, vì sẽ mất các đơn đó. Sửa lỗi trên bản mới; nếu lỗi nặng thì để quán ở chế độ tạm ngưng nhận đơn trong lúc sửa.
- Migration chuyển dữ liệu ghi id đơn cuối cùng vào bảng `settings`. `down()` từ chối khi có đơn nào sau mốc đó, kể cả đơn đã hủy và đơn chỉ có món không có lựa chọn, và nói rõ lý do. Chuyển dữ liệu lần thứ hai cũng bị từ chối.
- `DEPLOYMENT.md` ghi cả quy trình triển khai, cách khôi phục và hai trường hợp trên. Phải tập khôi phục một lần trên bản demo trước đợt B.

## Những chỗ phải sửa theo

- Mẫu nhóm có sẵn (Size, Đường, Đá, Độ cay) nằm trong một file config, để bước "bộ mẫu theo ngành" dùng lại. Bấm mẫu sẽ mở form nhóm đã điền sẵn, chủ quán xem rồi mới lưu.
- `DemoSeeder` và lệnh `demo:orders` tạo dữ liệu theo cấu trúc mới, cả trên bản demo đang chạy có thực đơn riêng.
- Giao diện Hồng Trà, Kem Tuyết và Nắng Phố (cả thẻ món) đang dùng `has_options` để biết món nào là ly; đổi sang `image_style = cup`, hình ảnh giữ nguyên. Riêng thẻ món Nắng Phố: `plate` dùng cảnh bàn nhìn từ trên như hiện nay, `default` để ảnh phủ kín khung, không có cảnh bàn. Dòng "Size S" dưới giá ở thẻ Nắng Phố hiện chữ in của lựa chọn mặc định trong nhóm "chọn một, bắt buộc" đầu tiên có phụ thu; không có thì ẩn. Link "Tùy chọn" hiện khi món có ít nhất một nhóm có phụ thu và thẻ không có nút "Chọn", vì hai nút cùng mở trang món và đứng cạnh nhau thì tràn khỏi thẻ trên điện thoại. Giao diện Tem và phần giới thiệu của Trân Châu Nổ đọc lựa chọn thật của món, không nhắc size, đường, đá khi món không có.
- `.cursor/rules/cart-pricing.mdc`, `.cursor/rules/project-core.mdc`, `.github/copilot-instructions.md`, `README.md`: cập nhật quy tắc.
- Bỏ hẳn: việc tự tạo size S/M/L khi lưu món, các hằng số mức đường, đá, cay, trang và route topping cũ (trừ chuyển hướng).

## Ngoài phạm vi

Bộ mẫu theo ngành, đổi tên trạng thái "Đang pha chế", hẹn ngày giao, đặt cọc, ảnh khách gửi, tồn kho, phụ thu âm, lựa chọn phụ thuộc nhau (chọn A mới hiện B), chọn một lựa chọn nhiều lần (2 phần trân châu), mặc định cho nhóm không bắt buộc, chép lựa chọn đè lên một món đã có.

## Tiêu chí xong

1. Toàn bộ test hiện có vẫn đạt (hiện là 121). Test nào gọi size, đường, đá, cay, topping kiểu cũ thì viết lại theo cấu trúc mới, giữ nguyên số tiền mong đợi.
2. Test mới:
   - Quy tắc 3, 4, 6, 7, 8, 9, 10 và 14, mỗi quy tắc ít nhất một trường hợp đúng và một trường hợp sai.
   - Khóa phiên: 20 yêu cầu thêm món chạy thật sự đồng thời, xen với yêu cầu chỉ xem trang, giỏ phải đủ 20.
   - Đổi cách nhận hàng: mở trang với giao tận nơi rồi chọn nhận tại quán thì đặt được ngay, phí giao 0đ.
   - Mặc định: đổi mặc định sang lựa chọn cùng giá thì thêm nhanh bị từ chối. Size S hết thì thêm nhanh bị từ chối, giỏ không đổi, không có món 30.000đ nào được thêm.
   - Giá đổi: sửa giá món, phụ thu, phí giao hoặc mã giảm giá sau khi khách mở trang đặt hàng thì lần bấm đầu không tạo đơn, lần bấm sau tạo đơn đúng tổng mới. Có cả trường hợp giá giảm và hai tab.
   - Chuyển dữ liệu: dựng dữ liệu cũ gồm đơn đời đầu, topping đã xóa, món chưa có size; chạy migration trên SQLite và MySQL; bảng đối chiếu khớp. Cố ý làm lệch một dòng thì migration dừng và hoàn tác.
   - `down()` từ chối khi đã có đơn mới.
   - Số câu truy vấn của thực đơn bằng nhau khi có 5 món và 50 món, của giỏ bằng nhau khi có 1 dòng và 10 dòng.
3. Chữ trên tem do JavaScript vẽ khớp chữ do server in, thử bằng tay trên trang món có cả nhóm chọn một và chọn nhiều.
4. Thử tay trên bản demo: tạo tô phở (Size tô, Thêm topping tối đa 3) và bánh kem 7 nhóm (Size, Cốt, Độ ngọt, Nhân, Trang trí, Phụ kiện, Hộp), đặt hàng, xem tem, bill, đặt lại. Tem bánh kem và tem có ghi chú 200 ký tự phải đủ chữ, đối chiếu từng chữ với đơn. Kiểm tra ở 375 px và 1440 px, không lỗi console.
5. In thử tem trên máy in 50 × 30 mm để chốt cỡ chữ thấp nhất. Chưa có máy in thì ghi rõ là chưa kiểm tra.
6. Chạy thử `deploy.sh` trên bản demo: một lần thành công, một lần cố ý cho migration lỗi để thấy bảo trì vẫn bật, và một lần khôi phục từ file sao lưu.
7. `npm run build` sạch.
