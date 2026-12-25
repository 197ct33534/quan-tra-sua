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

`SESSION_DRIVER` và `CACHE_STORE` giữ `database`. Bảng được tạo lúc migrate.

## 4. Deploy

```bash
chmod +x deploy.sh
./deploy.sh
```

Script kéo code (`git pull --ff-only`), `composer install --no-dev --optimize-autoloader`, `npm ci` và `npm run build`, `php artisan migrate --force`, tạo `public/storage` nếu chưa có, xóa rồi nạp lại config/route/view cache, rồi `chown`/`chmod` `storage` và `bootstrap/cache` cho `www-data`.

Lần sau chỉ cần `./deploy.sh` trong thư mục dự án.

Lần đầu, tạo tài khoản chủ quán:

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

## Mở tìm kiếm Google cho quán

- Giữ `SHOP_INDEXABLE=false` khi còn dùng dữ liệu mẫu. Sitemap tại `/sitemap.xml` dùng để kiểm tra danh sách món và danh mục. Khi chưa mở, ứng dụng trả về `X-Robots-Tag: noindex, nofollow` và không quảng bá sitemap trong `/robots.txt`.
- Khi có menu, hình ảnh và giá thật, kiểm tra tên, địa chỉ và số điện thoại trong Cài đặt quán. Chỉ sau khi chủ quán quyết định công khai, cấu hình `SHOP_INDEXABLE=true` trong môi trường production. Có thể đặt `GOOGLE_SITE_VERIFICATION` bằng giá trị content của thẻ xác minh Search Console. Nạp lại cấu hình bằng `php artisan config:cache`.
- Nếu Nginx cũng đặt `X-Robots-Tag` toàn miền, bỏ riêng dòng chặn này trong cấu hình của quán khi mở bán, kiểm tra `nginx -t` rồi reload. Kiểm tra phản hồi HTTPS từ bên ngoài trên trang chủ, thực đơn, danh mục và một trang món. Giỏ hàng, đăng nhập và trang tìm kiếm vẫn phải có `noindex`.
- Khi đã xác minh quyền quản lý, gửi `/sitemap.xml` của tên miền quán trong Google Search Console. Kiểm tra lại URL bằng công cụ Kiểm tra URL.
