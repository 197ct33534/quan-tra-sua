# Triển khai production

Ubuntu 22.04 hoặc 24.04, một domain đã trỏ A record về IP máy chủ. Thay `example.com` và mật khẩu bên dưới bằng giá trị thật.

## 1. Gói hệ thống

```bash
sudo apt update
sudo apt install -y nginx mysql-server git unzip curl
sudo ufw allow OpenSSH
sudo ufw allow "Nginx Full"
sudo ufw enable
```

Ubuntu 22.04 mặc định PHP 8.1, không đủ cho Laravel 12. Cả hai bản Ubuntu dùng kho PHP 8.3:

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-gd php8.3-intl
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
```

Vite 7 cần Node 20.19+ hoặc 22.12+.

## 2. MySQL

```bash
sudo mysql
```

```sql
CREATE DATABASE tra_sua_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'trasua'@'localhost' IDENTIFIED BY 'mat-khau-manh';
GRANT ALL PRIVILEGES ON tra_sua_shop.* TO 'trasua'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 3. Code và `.env`

```bash
sudo mkdir -p /var/www/quan-tra-sua
sudo chown "$USER":www-data /var/www/quan-tra-sua
git clone <url-repo> /var/www/quan-tra-sua
cd /var/www/quan-tra-sua
cp .env.example .env
composer install --no-dev --optimize-autoloader
php artisan key:generate
sudo usermod -aG www-data "$USER"
```

Đăng nhập lại để nhóm `www-data` có hiệu lực. Sửa `.env`:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
APP_TIMEZONE=Asia/Ho_Chi_Minh
APP_LOCALE=vi

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tra_sua_shop
DB_USERNAME=trasua
DB_PASSWORD=mat-khau-manh
```

Tài khoản VietQR, phí giao, giờ mở cửa và thông tin quán nhập trong trang **Cài đặt quán** sau khi đăng nhập.

Muốn nhận tin nhắn Telegram khi có đơn mới, tạo bot với @BotFather rồi điền `TELEGRAM_BOT_TOKEN` và `TELEGRAM_CHAT_ID` trong `.env`. Bỏ trống thì tính năng này tắt.

Muốn nhận qua Zalo (dùng riêng hoặc song song với Telegram):

1. Trong app Zalo, tìm OA **Zalo Bot Manager**, chọn **Tạo bot** và đặt tên bắt đầu bằng "Bot". Zalo gửi token vào tin nhắn của bạn.
2. Dùng tài khoản Zalo sẽ nhận đơn nhắn cho bot một tin bất kỳ.
3. Chạy `curl -X POST "https://bot-api.zaloplatforms.com/bot<TOKEN>/getUpdates"` và lấy `result.message.chat.id`. Lệnh này không chạy nếu bot đã đặt webhook.
4. Điền `ZALO_BOT_TOKEN` và `ZALO_CHAT_ID` trong `.env`, rồi chạy `php artisan config:cache`.

Mỗi tin tính vào hạn mức tháng của bot. Tin dài quá 2.000 ký tự được rút bớt món và ghi rõ còn bao nhiêu món. Gửi lỗi thì đơn vẫn được lưu, lý do nằm trong `storage/logs`.

`SESSION_DRIVER` và `CACHE_STORE` giữ `database`. Bảng được tạo lúc migrate. Khóa giữ giỏ hàng khi khách mở nhiều tab nằm trong `CACHE_STORE`: đặt `array` hoặc `null` thì khóa mất tác dụng và khách có thể mất món.

## 4. Deploy

```bash
chmod +x deploy.sh
./deploy.sh
```

Script làm lần lượt, lỗi ở bước nào thì dừng ở bước đó:

1. Kiểm tra trước khi đụng tới site. Script từ chối chạy nếu: một lần triển khai khác đang chạy, có tệp code bị sửa mà chưa commit, máy chủ có commit chưa đẩy lên repo, bản mới sẽ ghi đè một tệp lạ đang có trên máy chủ, hoặc `BACKUP_DIR` không hợp lệ.
2. Xem bản mới có migration nào phải kiểm tra tay không (tệp migration có dòng `@can-kiem-tra`).
3. Bật bảo trì, rồi chờ mọi yêu cầu đang ghi dữ liệu xong. Khách thấy trang "Trang đang bảo trì". Chờ quá 2 phút thì script dừng và chưa sao lưu, chạy lại là được.
4. Sao lưu cơ sở dữ liệu và kiểm tra bản sao trọn vẹn.
5. Kéo code, `composer install`, `npm ci`, `npm run build`, `php artisan migrate --force`, tạo `public/storage` nếu chưa có, nạp lại config/route/view cache, rồi `chown`/`chmod` `storage` và `bootstrap/cache` cho `www-data`.
6. Mở bán lại.

Cài lần đầu, khi cơ sở dữ liệu chưa có bảng nào, script bỏ qua bước 2, 3, 4 và 6. Chuyển sang máy chủ mới với cơ sở dữ liệu đã có đơn thì không tính là cài lần đầu: script cài `vendor` rồi vẫn kiểm tra, bảo trì và sao lưu đầy đủ.

Mất kết nối SSH giữa chừng thì script dừng và site ở lại chế độ bảo trì. Chạy trong `tmux` để script chạy tiếp dù mất mạng, kết nối lại thì gõ `tmux attach -t deploy`:

```bash
sudo apt install -y tmux
tmux new -s deploy
./deploy.sh
```

### Hai cách chạy

| Lệnh | Khi nào dùng |
| --- | --- |
| `./deploy.sh` | Bản cập nhật thường. Xong thì tự mở bán lại |
| `./deploy.sh --kiem-tra` | Muốn thử trước khi mở bán. Site vẫn bảo trì, script in ra link bí mật để bạn vào đặt thử |

Bản có migration `@can-kiem-tra` chỉ chạy được bằng cách thứ hai. Thiếu `--kiem-tra` thì script từ chối và không đụng tới site đang bán. Kiểm tra xong, mở bán lại:

```bash
php artisan up
```

Từ lúc cách thứ hai chạy tới bước migrate cho tới khi bạn gõ `php artisan up`, script từ chối mọi lần chạy thiếu `--kiem-tra`, kể cả khi lần trước bị lỗi. Nhờ vậy site không tự mở bán khi dữ liệu mới chuyển chưa có ai xem.

### Khi script báo lỗi

Script in tên bước bị lỗi, đường dẫn bản sao lưu và cho biết site có đang bảo trì không. Nếu site đang bảo trì, nó giữ nguyên như vậy để không ai đặt hàng trên bản cập nhật dở. Sửa lỗi rồi chạy lại, script chạy tiếp và giữ link bí mật cũ. Dùng đúng lệnh mà script in ở dòng cuối. Lần trước chạy với `--kiem-tra` thì lần này cũng phải có:

| Lần trước chạy | Chạy lại bằng |
| --- | --- |
| `./deploy.sh` | `./deploy.sh` |
| `./deploy.sh --kiem-tra` | `./deploy.sh --kiem-tra` |

Nếu báo thiếu tệp trong `vendor`, chạy `composer install --no-dev --optimize-autoloader` trước. Muốn bỏ bản mới thì xem mục **Quay lui**.

### Bản sao lưu

Mặc định nằm ở `~/sao-luu/{tên thư mục dự án}`, tên tệp có ngày giờ, chỉ người chạy script đọc được. Đổi chỗ lưu:

```bash
BACKUP_DIR=/mnt/sao-luu/quan ./deploy.sh
```

`BACKUP_DIR` phải là đường dẫn đầy đủ và nằm ngoài thư mục dự án.

**Bản sao lưu có tên, số điện thoại và địa chỉ của khách.** Không để trong thư mục dự án hay thư mục web, không gửi qua chat hay email. Script không tự xóa bản cũ, thỉnh thoảng xóa bớt để khỏi đầy ổ đĩa.

Sao lưu riêng, không cần triển khai: `php artisan shop:backup ~/sao-luu/quan-tra-sua`. Lệnh cần `mysqldump`, có sẵn khi cài `mysql-server`. Nếu nó nằm ngoài `PATH`, điền `DB_DUMP_BINARY` trong `.env` rồi chạy `php artisan config:cache`.

### Kết nối MySQL cho các lệnh làm tay

Các mục dưới đây có lệnh `mysql` và `mysqldump`. Gõ `mysql -u trasua -p` trống không thì nó nối tới máy chủ mặc định, có thể khác máy chủ của quán khi đổi cổng, dùng `DB_SOCKET` hoặc máy có nhiều MySQL. Vì vậy mọi lệnh dùng chung tệp `~/.tra-sua.cnf`, do chính Laravel ghi ra. Làm mục này một lần trước, và làm lại khi đổi `DB_*` trong `.env`.

**1. Ghi tệp kết nối.** Tệp có mật khẩu nên chỉ bạn đọc được:

```bash
cd /var/www/quan-tra-sua
rm -f ~/.tra-sua.cnf
( umask 077; php artisan tinker --execute='$c = DB::connection(); $s = $c->getConfig("unix_socket"); $h = $c->getConfig("host"); $o = filled($s) ? ["protocol" => "SOCKET", "socket" => $s] : ($h === "localhost" ? ["host" => $h] : ["protocol" => "TCP", "host" => $h, "port" => $c->getConfig("port")]); echo "[client]\n"; foreach ($o + ["user" => $c->getConfig("username"), "password" => $c->getConfig("password")] as $k => $v) { echo $k, "=\"", addcslashes($v, "\\\""), "\"\n"; }' > ~/.tra-sua.cnf )
```

**2. So hai bên.** Mỗi máy chủ MySQL có một mã riêng, nên so mã thì đúng dù nối bằng cổng hay socket:

```bash
LARAVEL=$(php artisan tinker --execute='echo DB::scalar("select concat_ws(0x20, @@server_uuid, database())");')
LENH=$(mysql --defaults-file="$HOME/.tra-sua.cnf" tra_sua_shop -N -e 'select concat_ws(0x20, @@server_uuid, database())')
[ -n "$LARAVEL" ] && [ "$LARAVEL" = "$LENH" ] && echo "Cùng một cơ sở dữ liệu: $LENH" || echo "KHÁC NHAU, dừng lại"
```

Phải thấy `Cùng một cơ sở dữ liệu` và tên cơ sở dữ liệu của quán.

**3. Cho phép tạo cơ sở dữ liệu tạm** tên `tra_sua_...`, để chạy thử và nạp thử mà không cần quyền quản trị:

```bash
sudo mysql --socket="$(mysql --defaults-file="$HOME/.tra-sua.cnf" -N -e 'select @@socket')" <<'SQL'
GRANT ALL PRIVILEGES ON `tra\_sua\_%`.* TO 'trasua'@'localhost';
SQL
```

Xong việc thì xóa tệp kết nối: `rm -f ~/.tra-sua.cnf`.

### Lần đầu nâng cấp lên bản có bảo trì và sao lưu

Lần này máy chủ vẫn đang chạy `deploy.sh` cũ, chưa tự bảo trì và sao lưu. Script cũ vẫn chạy mọi migration còn thiếu, và quán lâu chưa cập nhật có thể còn migration sửa đơn cũ. Vì vậy làm tay các bước sau, khối nào có lỗi thì dừng lại. Làm mục **Kết nối MySQL cho các lệnh làm tay** trước.

**1. Bật bảo trì, dừng hẳn các yêu cầu đang chạy, ghi lại bản code hiện tại.** Bản cũ chưa có cách chờ đơn đang ghi, nên khởi động lại PHP: đơn nào chưa ghi xong thì bị hủy trọn vẹn, không có đơn ghi dở lọt sau bản sao lưu. Sửa `php8.3-fpm` nếu máy dùng phiên bản khác:

```bash
cd /var/www/quan-tra-sua
BI_MAT=$(openssl rand -hex 16)
php artisan down --render="errors::503" --retry=60 --secret="$BI_MAT"
sudo systemctl restart php8.3-fpm
echo "Link bí mật: https://example.com/$BI_MAT"
echo "Bản code lúc bắt đầu: $(git rev-parse --short HEAD)"
```

Chép lại hai dòng vừa in ra.

**2. Sao lưu ra ngoài thư mục dự án:**

```bash
mkdir -p -m 700 ~/sao-luu/quan-tra-sua
TEP=~/sao-luu/quan-tra-sua/tra_sua_shop-$(date +%Y%m%d-%H%M%S).sql.gz
( umask 077; set -o pipefail; mysqldump --defaults-file="$HOME/.tra-sua.cnf" --single-transaction --routines --triggers --hex-blob --no-tablespaces tra_sua_shop | gzip > "$TEP" ) \
  && gzip -t "$TEP" && gunzip -c "$TEP" | tail -n 1 | grep -- '-- Dump completed' \
  && echo "Bản sao lưu: $TEP" || echo "SAO LƯU LỖI, dừng lại"
```

Phải thấy dòng `-- Dump completed` và dòng **Bản sao lưu**, chép lại dòng sau. Thấy `SAO LƯU LỖI` thì không làm khối 3, sửa lỗi rồi làm lại khối này.

**3. Đưa lên đúng bản có nhãn `dot-a`, không dùng `./deploy.sh` cũ.** Script cũ kéo thẳng bản mới nhất, trong đó có thể có bản chuyển dữ liệu cần thử trước. `dot-a` là bản có script mới nhưng chưa chuyển gì. Site vẫn ở chế độ bảo trì sau khi chạy xong:

```bash
cd /var/www/quan-tra-sua \
  && git fetch --tags \
  && git -c core.fileMode=false merge --ff-only dot-a \
  && composer install --no-dev --optimize-autoloader --no-interaction \
  && npm ci && npm run build \
  && php artisan migrate --force \
  && php artisan config:cache && php artisan route:cache && php artisan view:cache \
  && sudo chown -R www-data:www-data storage bootstrap/cache \
  && sudo chmod -R ug+rwx storage bootstrap/cache \
  && echo "Đã lên bản $(git describe --tags)" || echo "LỖI, chưa mở bán"
```

Phải thấy `Đã lên bản dot-a`. Báo lỗi thì sửa rồi chạy lại đúng khối này. Máy chủ đã có script mới thì không cần mục này. Vẫn giữ **Bản code lúc bắt đầu** và **Bản sao lưu** của lần đầu.

**4. Kiểm tra trước khi mở bán.** Vào site bằng link bí mật, đặt thử một đơn, xem tem và bill, rồi hủy đơn thử. Đúng rồi thì mở bán:

```bash
php artisan up
```

Có lỗi thì làm theo mục **Quay lui**, dùng **Bản code lúc bắt đầu** và **Bản sao lưu** đã chép ở trên.

Từ lần sau dùng `./deploy.sh`. Lần kế tiếp có bản chuyển dữ liệu nên script sẽ đòi `--kiem-tra`: làm theo mục **Nâng cấp lên bản có nhóm lựa chọn**, gồm cả bước chạy thử trên bản sao.

### Nâng cấp lên bản có nhóm lựa chọn

Bản này chuyển size, đường, đá, độ cay, topping và mọi đơn cũ sang **nhóm lựa chọn**. Thực đơn, giá, lựa chọn chọn sẵn và chữ trên tem giữ nguyên. Bảng và cột cũ vẫn còn trong cơ sở dữ liệu nhưng không ai đọc nữa.

Khách đang có món trong giỏ sẽ phải chọn lại món đó, giỏ hàng có báo. Trang món khách mở từ trước cũng phải tải lại. Vì vậy nên nâng cấp lúc vắng khách.

**1. Trước ngày nâng cấp**, phải có đủ ba điều:

- Máy chủ đang chạy bản `dot-a` hoặc mới hơn. `deploy.sh` sao lưu **trước** khi kéo code mới, nên lần này nó dùng lệnh sao lưu đang có trên máy chủ; bản trước `dot-a` có thể sao lưu nhầm máy chủ khi dùng `DB_SOCKET`. Kiểm tra bằng khối dưới đây. Thấy `CHƯA ĐỦ` thì **không chạy `./deploy.sh --kiem-tra`**: máy chủ còn script cũ (`grep -c can-kiem-tra deploy.sh` ra 0) thì làm mục ở trên, đã có script mới thì `php artisan down`, chạy khối 3 của mục đó, rồi `php artisan up` (giữa hai bản này không có thay đổi cơ sở dữ liệu).

  ```bash
  cd /var/www/quan-tra-sua && git fetch --tags && git merge-base --is-ancestor dot-a HEAD && echo "Đủ" || echo "CHƯA ĐỦ"
  ```

- Đã tập khôi phục một lần trên bản demo, theo mục **Quay lui**.
- Đã làm mục **Kết nối MySQL cho các lệnh làm tay** và thấy `Cùng một cơ sở dữ liệu`.

**2. Chạy thử trên một bản sao cơ sở dữ liệu.** Quán vẫn bán bình thường trong lúc thử. Tạo cơ sở dữ liệu tạm và sao lưu, dòng cuối in ra là đường dẫn tệp sao lưu:

```bash
cd /var/www/quan-tra-sua \
  && mysql --defaults-file="$HOME/.tra-sua.cnf" -e "CREATE DATABASE tra_sua_thu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
  && php artisan shop:backup ~/sao-luu/quan-tra-sua
```

Tải bản mới vào một thư mục riêng và trỏ nó vào cơ sở dữ liệu tạm:

```bash
cd /var/www/quan-tra-sua \
  && git clone "$(git remote get-url origin)" ~/thu-nang-cap \
  && chmod 700 ~/thu-nang-cap \
  && cp .env ~/thu-nang-cap/.env \
  && sed -i 's/^DB_DATABASE=.*/DB_DATABASE=tra_sua_thu/' ~/thu-nang-cap/.env \
  && cd ~/thu-nang-cap \
  && composer install --no-dev --no-interaction
```

Nạp bản sao lưu và chuyển thử, thay `TEP_SAO_LUU` bằng đường dẫn ở trên. Khối này tự dừng nếu thư mục thử chưa trỏ vào `tra_sua_thu`, để không đụng tới dữ liệu thật:

```bash
cd ~/thu-nang-cap \
  && [ "$(php artisan tinker --execute='echo DB::scalar("select database()");')" = tra_sua_thu ] \
  && gunzip -t TEP_SAO_LUU \
  && gunzip -c TEP_SAO_LUU | tail -n 1 | grep -- '-- Dump completed' \
  && gunzip -c TEP_SAO_LUU | mysql --defaults-file="$HOME/.tra-sua.cnf" tra_sua_thu \
  && php artisan migrate --force \
  || echo "LỖI, dừng lại"
```

Chạy xong, migration in bảng đối chiếu. Chép lại để so với lần chạy thật:

| Dòng | Đọc thế nào |
| --- | --- |
| Số món, Số đơn, Số dòng đơn, Tổng tiền các đơn | Đã so trước và sau khi chuyển, không đổi. Số phải hợp lý so với quán |
| Số nhóm, Số lựa chọn | Mỗi món đồ uống có một nhóm Size riêng, cộng các nhóm dùng chung |
| Dòng đơn có lựa chọn không còn tồn tại | Đơn cũ có size, topping hoặc món đã xóa. Đơn vẫn xem và in đủ chữ, chỉ là không đặt lại được món đó |
| Dòng đơn có topping thiếu giá | Đơn đời đầu không ghi giá topping, mà tiền phụ thu đã khớp nên tính topping đó 0đ |

**Migration báo lỗi và liệt kê các dòng đơn** thì chưa có gì được chuyển, tất cả đã hoàn tác. Migration không đoán khi số tiền hay topping của đơn cũ không rõ ràng. Mỗi lần chỉ liệt kê tối đa 50 dòng, và mỗi dòng chỉ nêu lỗi đầu tiên, nên sửa xong có thể còn lỗi khác. Sửa các dòng đó trong bảng `order_items` của cơ sở dữ liệu thật, rồi sao lưu lại **từ thư mục của quán**:

```bash
cd /var/www/quan-tra-sua && php artisan shop:backup ~/sao-luu/quan-tra-sua
```

Thử lại từ đầu. Khối này chỉ xóa cơ sở dữ liệu tạm. Thay `TEP_SAO_LUU_MOI` bằng đường dẫn vừa in ra:

```bash
cd ~/thu-nang-cap \
  && [ "$(php artisan tinker --execute='echo DB::scalar("select database()");')" = tra_sua_thu ] \
  && mysql --defaults-file="$HOME/.tra-sua.cnf" -e "DROP DATABASE tra_sua_thu; CREATE DATABASE tra_sua_thu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
  && gunzip -t TEP_SAO_LUU_MOI \
  && gunzip -c TEP_SAO_LUU_MOI | tail -n 1 | grep -- '-- Dump completed' \
  && gunzip -c TEP_SAO_LUU_MOI | mysql --defaults-file="$HOME/.tra-sua.cnf" tra_sua_thu \
  && php artisan migrate --force \
  || echo "LỖI, dừng lại"
```

Thử xong thì xóa bản tạm, vì nó có thông tin khách và mật khẩu:

```bash
cd ~
rm -rf ~/thu-nang-cap
mysql --defaults-file="$HOME/.tra-sua.cnf" -e "DROP DATABASE tra_sua_thu"
```

**3. Nâng cấp thật**, bắt buộc có `--kiem-tra`:

```bash
cd /var/www/quan-tra-sua
./deploy.sh --kiem-tra
```

Lỗi ở bước "cập nhật cơ sở dữ liệu" thì site vẫn bảo trì và dữ liệu chưa được chuyển. Sửa các dòng được liệt kê rồi chạy lại đúng lệnh này.

**4. Kiểm tra trước khi mở bán.** Đọc bảng đối chiếu và so với lần chạy thử, chỉ được chênh phần đơn mới. Có dòng `CẢNH BÁO` thì chưa mở bán. Rồi vào site bằng link bí mật:

1. Mở vài món, xem giá và lựa chọn chọn sẵn có như cũ không.
2. Đặt thử một đơn có size, đường, đá và topping. Xem tem và bill có đủ chữ không.
3. Đăng nhập một tài khoản khách có đơn cũ, bấm đặt lại một đơn, xem giỏ hàng có đúng món không.
4. Mở một đơn cũ ở bàn đơn, xem tem và bill.
5. Hủy đơn thử.

Đúng hết thì mở bán:

```bash
php artisan up
```

**Sau khi nâng cấp:**

- Trang **Topping** nay là **Lựa chọn món**. Địa chỉ cũ tự chuyển sang trang mới. Size sửa trong trang của từng món.
- Lần đầu lưu một nhóm cũ, chủ quán có thể được yêu cầu đổi tên hoặc đổi chữ in của hai lựa chọn in ra tem giống nhau, ví dụ "Kem" và "kem". Bản cũ cho phép trùng, bản mới thì không, vì nhân viên nhìn tem không phân biệt được.
- Nhóm gắn vào hơn khoảng 900 món thì form nhóm vượt giới hạn 1.000 ô của PHP. Khi đó form báo "Form quá dài nên máy chủ chưa nhận đủ" và không lưu gì. Tăng giới hạn rồi lưu lại:

```bash
echo "max_input_vars = 5000" | sudo tee /etc/php/8.3/fpm/conf.d/99-quan.ini
sudo systemctl restart php8.3-fpm
```

### Tạo tài khoản chủ quán

Chỉ làm một lần sau khi cài:

```bash
php artisan admin:create
```

Không chạy `DemoSeeder` trên production: nó tạo tài khoản có mật khẩu `password` và đơn hàng giả. Nếu máy chủ từng chạy bản cũ có seed, xóa hoặc đổi mật khẩu `admin@trasua.test`, `staff@trasua.test`, `khach@trasua.test` trước khi mở bán.

### Site demo để giới thiệu cho khách

Chỉ làm trên site demo, không làm trên quán đang bán thật.

1. Đặt `APP_ENV=demo` trong `.env`, rồi chạy `php artisan config:cache`. Khách xem được mọi giao diện ở `/giao-dien`, còn đổi giao diện chung vẫn chỉ chủ quán làm được.
2. Vào **Cài đặt quán** điền tên, số điện thoại, địa chỉ.
3. Chạy lệnh tạo đơn mẫu:

```bash
php artisan demo:orders
```

Lệnh tạo 600 đơn trong 60 ngày, 5 mã giảm giá và tài khoản nhân viên `staff@trasua.test` với mật khẩu ngẫu nhiên, chỉ hiện một lần. Đưa khách dùng thử tài khoản này, không đưa tài khoản chủ quán.

Lệnh dùng thực đơn đang có trên site, với bất kỳ nhóm lựa chọn nào. Món đang hết sạch một nhóm bắt buộc thì không có trong đơn mẫu, giống như khách không mua được.

Chạy lại lệnh trước khi giới thiệu cho khách mới để số liệu theo ngày hiện tại. Đơn mẫu cũ được thay, đơn khách tự đặt, thực đơn, thông tin quán và mật khẩu nhân viên giữ nguyên. Thêm `--new-password` để đổi mật khẩu nhân viên.

## 5. Nginx

```bash
sudo cp nginx.conf.example /etc/nginx/sites-available/quan-tra-sua
sudo nano /etc/nginx/sites-available/quan-tra-sua
```

Sửa `server_name` và `root` cho đúng máy. `root` phải là thư mục `public`.

```bash
sudo ln -s /etc/nginx/sites-available/quan-tra-sua /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

## 6. SSL Let's Encrypt

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d example.com -d www.example.com
```

Certbot sửa Nginx để listen 443 và gia hạn chứng chỉ bằng timer sẵn của hệ thống. Kiểm tra:

```bash
sudo certbot renew --dry-run
```

Sau khi có HTTPS, xác nhận `APP_URL` trong `.env` là `https://example.com`, rồi chạy lại `./deploy.sh` để nạp `config:cache`.

## Quay lui

Trước hết xem quán đã mở bán lại và có đơn mới chưa.

### Chưa mở bán lại

Khôi phục bản sao lưu và quay về bản code trước. Không mất đơn: bản sao lưu chỉ được tạo khi mọi đơn đang ghi đã xong, và từ đó khách không đặt hàng được. Đơn bạn tự đặt thử bằng link bí mật sẽ mất, đó là điều bình thường.

`deploy.sh` in sẵn hai thứ cần dùng: **Bản code lúc bắt đầu** và **Bản sao lưu**. Lần đầu nâng cấp thì đó là hai dòng bạn đã chép lại. Nếu đã chạy lại script nhiều lần vì lỗi, dùng hai giá trị của **lần chạy đầu tiên**, vì các bản sao lưu sau đó có thể chứa dữ liệu đã đổi dở.

Làm mục **Kết nối MySQL cho các lệnh làm tay** nếu chưa có `~/.tra-sua.cnf`. Giữ site ở chế độ bảo trì, thay `BAN_CU` và `TEP_SAO_LUU` bằng hai giá trị trên. Chạy lần lượt từng khối, khối nào có lỗi thì dừng lại.

**1. Nạp thử bản sao lưu vào một cơ sở dữ liệu tạm.** Bước này chưa đụng tới dữ liệu của quán:

```bash
cd /var/www/quan-tra-sua \
  && gunzip -t TEP_SAO_LUU \
  && gunzip -c TEP_SAO_LUU | tail -n 1 | grep -- '-- Dump completed' \
  && mysql --defaults-file="$HOME/.tra-sua.cnf" -e "DROP DATABASE IF EXISTS tra_sua_khoi_phuc; CREATE DATABASE tra_sua_khoi_phuc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
  && gunzip -c TEP_SAO_LUU | mysql --defaults-file="$HOME/.tra-sua.cnf" tra_sua_khoi_phuc \
  && mysql --defaults-file="$HOME/.tra-sua.cnf" -e "SELECT COUNT(*) AS so_don, MAX(created_at) AS don_cuoi FROM tra_sua_khoi_phuc.orders; SELECT COUNT(*) AS so_mon FROM tra_sua_khoi_phuc.products;" \
  && echo "Nạp thử được" || echo "NẠP THỬ LỖI, dừng lại"
```

Phải thấy `Nạp thử được`, số đơn, số món và giờ của đơn cuối đúng với quán. Thấy `NẠP THỬ LỖI` hoặc số liệu lạ thì dừng ở đây, không chạy các khối sau. `gunzip -t` không đủ để kiểm tra: tệp nén nguyên vẹn vẫn có thể chứa dữ liệu trống hoặc thiếu.

**2. Đưa code về bản cũ:**

```bash
cd /var/www/quan-tra-sua \
  && git reset --hard BAN_CU \
  && composer install --no-dev --optimize-autoloader --no-interaction \
  && npm ci && npm run build \
  && php artisan config:clear
```

**3. Xóa dữ liệu hiện tại và nạp bản sao lưu.** Khối này xóa mọi bảng, kể cả bảng do bản mới tạo thêm, và không hoàn tác được. Sửa `CSDL` thành tên cơ sở dữ liệu của quán. Khối tự dừng trước khi xóa nếu site chưa bảo trì, bản sao lưu hỏng, thiếu hoặc của cơ sở dữ liệu khác, hay lệnh `mysql` và Laravel không cùng nối tới một máy chủ và đúng `CSDL`:

```bash
(
  set -euo pipefail
  TEP=TEP_SAO_LUU
  CSDL=tra_sua_shop
  CNF="$HOME/.tra-sua.cnf"
  cd /var/www/quan-tra-sua
  dung() { echo "DỪNG, chưa xóa gì: $1"; exit 1; }
  [ -e storage/framework/down ] || dung "site chưa ở chế độ bảo trì"
  gunzip -t "$TEP" || dung "tệp sao lưu bị hỏng"
  gunzip -c "$TEP" | tail -n 1 | grep -c -- '-- Dump completed' > /dev/null || dung "bản sao lưu không trọn vẹn"
  gunzip -c "$TEP" | sed -n '1,5p' | grep -c "Database: $CSDL\$" > /dev/null || dung "bản sao lưu không phải của $CSDL"
  LARAVEL=$(php artisan tinker --execute='echo DB::scalar("select concat_ws(0x20, @@server_uuid, database())");') || dung "Laravel không nối được cơ sở dữ liệu"
  LENH=$(mysql --defaults-file="$CNF" "$CSDL" -N -e 'select concat_ws(0x20, @@server_uuid, database())') || dung "lệnh mysql không nối được $CSDL"
  [ -n "$LARAVEL" ] && [ "$LARAVEL" = "$LENH" ] || dung "Laravel đang nối tới [$LARAVEL], còn lệnh mysql tới [$LENH]"
  php artisan db:wipe --force || { echo "XÓA LỖI, có thể đã mất một phần. Chạy lại đúng khối này."; exit 1; }
  gunzip -c "$TEP" | mysql --defaults-file="$CNF" "$CSDL" || { echo "CHƯA NẠP XONG, cơ sở dữ liệu đang trống hoặc thiếu. Chạy lại đúng khối này."; exit 1; }
  echo "Đã khôi phục $LENH"
)
```

Phải thấy `Đã khôi phục`. Thấy `DỪNG` thì dữ liệu còn nguyên, sửa đúng điều được nêu rồi chạy lại.

**4. Nạp lại cache và quyền thư mục:**

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

Vào site bằng link bí mật, xem thực đơn và vài đơn gần nhất. Đúng rồi thì `php artisan up`, rồi xóa cơ sở dữ liệu tạm và tệp kết nối, vì chúng có thông tin khách và mật khẩu:

```bash
mysql --defaults-file="$HOME/.tra-sua.cnf" -e "DROP DATABASE IF EXISTS tra_sua_khoi_phuc"
rm -f ~/.tra-sua.cnf
```

Chưa chạy lại `./deploy.sh` cho tới khi có bản sửa lỗi trên repo, vì script sẽ kéo đúng bản vừa bỏ về.

### Đã mở bán và có đơn mới

**Không khôi phục bản sao lưu**, vì sẽ mất các đơn đặt sau lúc sao lưu. Sửa lỗi trên bản mới rồi triển khai tiếp.

Lỗi nặng thì vào **Cài đặt quán → Trạng thái**, chọn **Tạm ngưng** để không nhận đơn trong lúc sửa. Bàn đơn vẫn dùng được cho các đơn đã đặt.

Không dùng `php artisan migrate:rollback`. Với bản có nhóm lựa chọn, lệnh này từ chối khi đã có đơn đặt sau nâng cấp, kể cả đơn đã hủy và đơn chỉ có món không có lựa chọn như nước đóng chai, vì quay lui sẽ mất chi tiết món khách chọn. Bị từ chối thì chưa có gì thay đổi, quán vẫn bán tiếp được.

### Tập trước

Khôi phục thử một lần trên bản demo trước khi triển khai bản có migration `@can-kiem-tra`.

## Mở tìm kiếm Google cho quán

- Giữ `SHOP_INDEXABLE=false` khi còn dùng dữ liệu mẫu. Sitemap tại `/sitemap.xml` dùng để kiểm tra danh sách món và danh mục. Khi chưa mở, ứng dụng trả về `X-Robots-Tag: noindex, nofollow` và không quảng bá sitemap trong `/robots.txt`.
- Khi có menu, hình ảnh và giá thật, kiểm tra tên, địa chỉ và số điện thoại trong Cài đặt quán. Chỉ sau khi chủ quán quyết định công khai, cấu hình `SHOP_INDEXABLE=true` trong môi trường production. Có thể đặt `GOOGLE_SITE_VERIFICATION` bằng giá trị content của thẻ xác minh Search Console. Nạp lại cấu hình bằng `php artisan config:cache`.
- Nếu Nginx cũng đặt `X-Robots-Tag` toàn miền, bỏ riêng dòng chặn này trong cấu hình của quán khi mở bán, kiểm tra `nginx -t` rồi reload. Kiểm tra phản hồi HTTPS từ bên ngoài trên trang chủ, thực đơn, danh mục và một trang món. Giỏ hàng, đăng nhập và trang tìm kiếm vẫn phải có `noindex`.
- Khi đã xác minh quyền quản lý, gửi `/sitemap.xml` của tên miền quán trong Google Search Console. Kiểm tra lại URL bằng công cụ Kiểm tra URL.
