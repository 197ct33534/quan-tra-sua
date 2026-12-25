#!/usr/bin/env bash
# Kiểm tra deploy.sh trên repo tạm, với php, composer, npm và sudo giả. Không đụng tới dự án hay site thật.
# Chạy: bash tests/deploy/deploy.test.sh
set -uo pipefail

DU_AN=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
TAM=$(mktemp -d)
trap 'rm -rf "$TAM"' EXIT

PHP_THAT=$(command -v php)
GIT_THAT=$(command -v git)
export PHP_THAT GIT_THAT
# Không để cấu hình git của máy chạy test ảnh hưởng.
export GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL="$TAM/gitconfig" GIT_CEILING_DIRECTORIES="$TAM"
export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.com
unset BACKUP_DIR GIT_DIR GIT_WORK_TREE
: > "$GIT_CONFIG_GLOBAL"

DAU=2025_01_01_000001_dau_tien
CAN_XEM=2026_01_01_000001_chuyen_du_lieu
DAY_DU="down shop:backup pull composer npm-ci npm-build migrate config:clear route:clear view:clear config:cache route:cache view:cache chown chmod up"
KHONG_DOWN=${DAY_DU#down }
CAI_MOI="pull composer npm-ci npm-build migrate config:clear route:clear view:clear config:cache route:cache view:cache chown chmod"

# ---------------------------------------------------------------- chương trình giả

mkdir "$TAM/bin"
cat > "$TAM/bin/php" <<'GIA'
#!/usr/bin/env bash
[ "$1" != -r ] || exec "$PHP_THAT" "$@"
echo "php $*" >> "$NHAT_KY"
if [ ! -d vendor ]; then
    echo "Failed opening required vendor/autoload.php"
    exit 255
fi
if [ "${LOI:-}" = "$2" ]; then
    echo "loi gia o $2"
    exit 1
fi
case "$2" in
    down)
        for t in "$@"; do case "$t" in --secret=*) bi_mat=${t#*=} ;; esac; done
        printf '{\n    "except": [\n        "\\/up"\n    ],\n    "retry": 60,\n    "secret": "%s",\n    "status": 503\n}' "$bi_mat" > storage/framework/down
        ;;
    config:show) echo "  $3 .......... ${KIEU_BAO_TRI:-file}  " ;;
    up) rm -f storage/framework/down ;;
    migrate:status)
        cat "$TRANG_THAI"
        ! grep -q 'ERROR\|Exception' "$TRANG_THAI" || exit 1
        ;;
    shop:backup)
        [ -z "${KHI_SAO_LUU:-}" ] || bash -c "$KHI_SAO_LUU" >/dev/null 2>&1
        [ -z "${KHONG_CO_TEP:-}" ] || exit 0
        mkdir -p "$3"
        echo du-lieu > "$3/ban-sao.sql.gz"
        echo "$3/ban-sao.sql.gz"
        ;;
esac
GIA
cat > "$TAM/bin/composer" <<'GIA'
#!/usr/bin/env bash
echo "composer $*" >> "$NHAT_KY"
[ "${LOI:-}" != composer ] || exit 1
mkdir -p vendor
GIA
# NGAT=HUP giả lập mất kết nối SSH lúc npm đang chạy.
cat > "$TAM/bin/npm" <<'GIA'
#!/usr/bin/env bash
echo "npm $*" >> "$NHAT_KY"
[ -z "${NGAT:-}" ] || kill -s "$NGAT" "$PPID"
[ "${LOI:-}" != npm ]
GIA
# Git Bash không có flock; máy nào có thì dùng flock thật.
CO_FLOCK=1
if ! command -v flock > /dev/null; then
    CO_FLOCK=0
    cat > "$TAM/bin/flock" <<'GIA'
#!/usr/bin/env bash
echo "flock $*" >> "$NHAT_KY"
case "$*" in
    *dang-ghi.lock*) [ ! -e "$O/dang-ghi" ] ;;
    *) [ ! -e "$O/dang-khoa" ] ;;
esac
GIA
fi
# chmod chạy thật, vì đổi quyền tệp đã theo dõi có thể làm lần triển khai sau tưởng code bị sửa.
printf '#!/usr/bin/env bash\necho "sudo $*" >> "$NHAT_KY"\n[ "$1" != chmod ] || "$@"\n' > "$TAM/bin/sudo"
printf '#!/usr/bin/env bash\necho "git $*" >> "$NHAT_KY"\nexec "$GIT_THAT" "$@"\n' > "$TAM/bin/git"
chmod +x "$TAM/bin/"*

# ---------------------------------------------------------------- repo mẫu

MAU="$TAM/mau"
mkdir "$MAU"
(
    set -e
    cd "$MAU"
    git init -q --bare -b main goc.git
    git init -q -b main tac-gia
    cd tac-gia
    mkdir -p database/migrations storage/framework bootstrap/cache public
    cp "$DU_AN/deploy.sh" deploy.sh
    echo '<?php' > "database/migrations/$DAU.php"
    printf '*\n!.gitignore\n' | tee storage/framework/.gitignore > bootstrap/cache/.gitignore
    printf '/vendor\n/.env\n/public/storage\n' > .gitignore
    echo cu > phien-ban.txt
    git add -A
    git update-index --chmod=+x deploy.sh
    git commit -qm cu
    git remote add origin ../goc.git
    git push -qu origin main
    git clone -q ../goc.git ../quan
    cd ../quan
    git remote set-url origin ../goc.git
    mkdir vendor
    printf 'APP_NAME=Quan\nAPP_URL="https://quan.test"\n' > .env
    cd ../tac-gia
    echo moi > phien-ban.txt
    git commit -qam moi
    git push -q
) || { echo "Không dựng được repo mẫu" >&2; exit 1; }

# ---------------------------------------------------------------- hàm dùng trong từng trường hợp

hong() {
    echo "    $1"
    echo "    --- nhật ký"; sed 's/^/    /' "$NHAT_KY"
    echo "    --- màn hình"; sed 's/^/    /' "$O/man-hinh"
    exit 1
}

trang_thai() {
    { echo; echo "  Migration name ............ Batch / Status  "; printf '  %s \n' "$@"; echo; } > "$TRANG_THAI"
}

# Tác giả đẩy thêm một commit lên repo gốc.
day_len() {
    (cd "$O/tac-gia" && git add -A && git commit -qm them && git push -q) || hong "không đẩy được commit"
}

them_migration_can_kiem_tra() {
    printf '<?php\n// @can-kiem-tra\n' > "$O/tac-gia/database/migrations/$CAN_XEM.php"
    day_len
}

trien_khai() {
    : > "$NHAT_KY"
    (cd "$O" && PATH="$TAM/bin:$PATH" HOME="$O/nha" ./quan/deploy.sh "$@") > "$O/man-hinh" 2>&1
    MA=$?
}

cac_buoc() {
    sed -nE \
        -e 's/^php artisan (down|shop:backup|migrate|up|config:clear|route:clear|view:clear|config:cache|route:cache|view:cache)( .*)?$/\1/p' \
        -e 's/^git (-c [^ ]+ )?(pull)( .*)?$/\2/p' \
        -e 's/^(composer) install .*$/\1/p' \
        -e 's/^npm ci$/npm-ci/p' -e 's/^npm run build$/npm-build/p' \
        -e 's/^sudo (chown|chmod) .*$/\1/p' "$NHAT_KY" | xargs
}

la_ma() { [ "$MA" = "$1" ] || hong "mã thoát $MA, cần $1"; }
la_loi() { [ "$MA" != 0 ] || hong "mã thoát 0, cần khác 0"; }
la_buoc() { [ "$(cac_buoc)" = "$1" ] || hong "các bước: $(cac_buoc)"$'\n'"    cần: $1"; }
co_chu() { grep -qF -- "$1" "$O/man-hinh" || hong "màn hình thiếu: $1"; }
khong_co_chu() { ! grep -qF -- "$1" "$O/man-hinh" || hong "màn hình không được có: $1"; }
la_phien_ban() { [ "$(cat "$O/quan/phien-ban.txt")" = "$1" ] || hong "phiên bản code: $(cat "$O/quan/phien-ban.txt"), cần $1"; }
dang_bao_tri() { [ -e "$O/quan/storage/framework/down" ] || hong "site phải đang bảo trì"; }
dang_ban() { [ ! -e "$O/quan/storage/framework/down" ] || hong "site không được ở chế độ bảo trì"; }
bi_mat() { sed -n 's/.*"secret": "\(.*\)".*/\1/p' "$O/quan/storage/framework/down"; }
cho_kiem_tra() { [ -e "$O/quan/storage/framework/cho-kiem-tra" ] || hong "phải ghi nhớ là đang chờ kiểm tra"; }
khong_cho_kiem_tra() { [ ! -e "$O/quan/storage/framework/cho-kiem-tra" ] || hong "không được còn dấu chờ kiểm tra"; }
tu_choi_khi_dang_ban() { la_loi; la_buoc ""; la_phien_ban cu; dang_ban; co_chu "chưa bị đụng tới"; }

# ---------------------------------------------------------------- các trường hợp

th_binh_thuong() {
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"; la_phien_ban moi; dang_ban
    grep -Eq '^php artisan down --render=errors::503 --retry=60 --secret=[0-9a-f]{32}$' "$NHAT_KY" || hong "sai lệnh down"
    grep -qxF "php artisan shop:backup $O/nha/sao-luu/quan --no-ansi" "$NHAT_KY" || hong "sai thư mục sao lưu mặc định"
    grep -qxF "php artisan migrate --force" "$NHAT_KY" || hong "sai lệnh migrate"
    if [ "$CO_FLOCK" = 0 ]; then
        grep -A1 '^php artisan down' "$NHAT_KY" | grep -Eqx 'flock -x -w [0-9]+ storage/framework/dang-ghi.lock true' || hong "không chờ đơn đang ghi trước khi sao lưu"
    fi
    grep -qxF "php artisan storage:link" "$NHAT_KY" || hong "thiếu storage:link"
    co_chu "$O/nha/sao-luu/quan/ban-sao.sql.gz"
}

th_don_dang_ghi_khong_xong() {
    # Có flock thật thì giữ khóa thật, như một yêu cầu đang ghi đơn.
    touch "$O/dang-ghi"
    if [ "$CO_FLOCK" = 1 ]; then
        ( flock -s 7; exec sleep 30 ) 7> "$O/quan/storage/framework/dang-ghi.lock" & local giu=$!
        sleep .5
    fi
    CHO_GHI=1 trien_khai
    if [ "$CO_FLOCK" = 1 ]; then kill "$giu"; fi
    la_loi; la_buoc "down"; la_phien_ban cu; dang_bao_tri
    co_chu "Vẫn còn yêu cầu đang ghi dữ liệu"
}

th_chay_lan_hai() {
    trien_khai; la_ma 0
    # chmod của lần trước không được bị coi là sửa code.
    trien_khai; la_ma 0; la_buoc "$DAY_DU"
}

th_thu_muc_sao_luu_rieng() {
    export BACKUP_DIR="$O/o cung khac"
    trien_khai
    la_ma 0
    [ -f "$O/o cung khac/ban-sao.sql.gz" ] || hong "không sao lưu vào BACKUP_DIR"
}

th_co_kiem_tra() {
    them_migration_can_kiem_tra
    trien_khai --kiem-tra
    la_ma 0; la_buoc "${DAY_DU% up}"; la_phien_ban moi; dang_bao_tri
    co_chu "https://quan.test/$(bi_mat)"
    co_chu "php artisan up"
    co_chu "$O/nha/sao-luu/quan/ban-sao.sql.gz"
}

th_can_kiem_tra_ma_thieu_co() {
    them_migration_can_kiem_tra
    trien_khai
    tu_choi_khi_dang_ban
    co_chu "$CAN_XEM"; co_chu "./deploy.sh --kiem-tra"
}

th_can_kiem_tra_dang_cho_trong_ban_hien_tai() {
    # Code đã kéo về ở lần trước nhưng migration chưa chạy.
    them_migration_can_kiem_tra
    (cd "$O/quan" && git pull -q)
    trang_thai "$DAU ...... [1] Ran" "$CAN_XEM ...... Pending"
    trien_khai
    la_loi; la_buoc ""; dang_ban; co_chu "$CAN_XEM"
}

th_can_kiem_tra_da_chay() {
    them_migration_can_kiem_tra
    trang_thai "$DAU ...... [1] Ran" "$CAN_XEM ...... [2] Ran"
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"
}

th_tham_so_la() {
    trien_khai --kiem-tar
    tu_choi_khi_dang_ban
    co_chu "--kiem-tar"
}

th_tep_sua_do() {
    echo "sua do" >> "$O/quan/.gitignore"
    trien_khai
    tu_choi_khi_dang_ban
    co_chu ".gitignore"
}

th_tep_la_khong_can_tro() {
    echo x > "$O/quan/ghi-chu.txt"
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"
}

th_commit_rieng_tren_may_chu() {
    # git pull --ff-only chắc chắn lỗi, nên phải từ chối trước khi bảo trì.
    (cd "$O/quan" && git commit -q --allow-empty -m rieng)
    trien_khai
    tu_choi_khi_dang_ban
}

th_may_chu_di_truoc_repo() {
    # Commit chỉ có trên máy chủ thì phần kiểm tra dấu ở bản trên repo không thấy được.
    (cd "$O/quan" && git pull -q && printf '<?php\n// @can-kiem-tra\n' > "database/migrations/$CAN_XEM.php" && git add -A && git commit -qm rieng)
    trien_khai
    la_loi; la_buoc ""; dang_ban; co_chu "chưa bị đụng tới"; co_chu "commit riêng"
}

th_sao_luu_vao_duong_dan_tuong_doi() {
    BACKUP_DIR=sao-luu trien_khai
    tu_choi_khi_dang_ban; co_chu "BACKUP_DIR"
}

th_sao_luu_vao_trong_du_an() {
    BACKUP_DIR="$O/quan/storage/../public/sao-luu" trien_khai
    tu_choi_khi_dang_ban; co_chu "BACKUP_DIR"
    BACKUP_DIR="$O/quan" trien_khai
    tu_choi_khi_dang_ban
    # Tên chỉ giống phần đầu thì không nằm trong dự án.
    BACKUP_DIR="$O/quan-sao-luu" trien_khai
    la_ma 0
}

th_tep_la_bi_ban_moi_ghi_de() {
    echo cua-quan > "$O/quan/them.txt"
    echo moi > "$O/tac-gia/them.txt"
    day_len
    trien_khai
    tu_choi_khi_dang_ban; co_chu "them.txt"
    [ "$(cat "$O/quan/them.txt")" = cua-quan ] || hong "tệp của quán bị ghi đè"
}

th_tep_bi_gitignore_bi_ban_moi_ghi_de() {
    # git pull ghi đè tệp trong .gitignore mà không báo.
    (cd "$O/tac-gia" && echo APP_NAME=Khac > .env && git add -f .env && git commit -qm env && git push -q)
    trien_khai
    tu_choi_khi_dang_ban; co_chu ".env"
}

th_tep_la_chan_cho_thu_muc_moi() {
    echo x > "$O/quan/tai-lieu"
    mkdir "$O/tac-gia/tai-lieu"; echo x > "$O/tac-gia/tai-lieu/a.txt"
    day_len
    trien_khai
    tu_choi_khi_dang_ban; co_chu "tai-lieu"
}

th_hai_lan_chay_cung_luc() {
    touch "$O/dang-khoa"
    if [ "$CO_FLOCK" = 1 ]; then
        exec 8> "$O/quan/.git/deploy.lock"
        flock 8
    fi
    trien_khai
    la_loi; la_buoc ""; la_phien_ban cu; co_chu "đang chạy"
    if [ "$CO_FLOCK" = 1 ]; then exec 8>&-; fi
    rm "$O/dang-khoa"
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"
    if [ "$CO_FLOCK" = 0 ]; then grep -qx 'flock -n 9' "$NHAT_KY" || hong "không khóa"; fi
}

bi_ngat() {
    NGAT=$1 trien_khai --kiem-tra
    la_ma "$2"; la_buoc "down shop:backup pull composer npm-ci"; dang_bao_tri
    co_chu "LỖI ở bước: dựng giao diện"
    [ "$(grep -c 'LỖI ở bước' "$O/man-hinh")" = 1 ] || hong "báo lỗi nhiều lần"
    co_chu "$O/nha/sao-luu/quan/ban-sao.sql.gz"
    co_chu "chạy lại: ./deploy.sh --kiem-tra"
}
th_mat_ket_noi_giua_chung() { bi_ngat HUP 129; }
th_bi_kill_giua_chung() { bi_ngat TERM 143; }

th_lenh_chay_lai_giu_backup_dir() {
    BACKUP_DIR="$O/o cung" LOI=migrate trien_khai
    la_loi
    co_chu "chạy lại: BACKUP_DIR=$(printf %q "$O/o cung") ./deploy.sh"
}

th_kieu_bao_tri_khong_dung_tep() {
    # Không thấy tệp down thì không biết site đang bảo trì hay đã mở bán.
    KIEU_BAO_TRI=cache trien_khai
    tu_choi_khi_dang_ban; co_chu "APP_MAINTENANCE_DRIVER"
}

th_sao_luu_loi() {
    LOI=shop:backup trien_khai
    la_loi; la_buoc "down shop:backup"; la_phien_ban cu; dang_bao_tri
    co_chu "loi gia o shop:backup"
    co_chu "LỖI ở bước: sao lưu"
    co_chu "php artisan up"
}

th_sao_luu_khong_ra_tep() {
    KHONG_CO_TEP=1 trien_khai
    la_loi; la_buoc "down shop:backup"; la_phien_ban cu; co_chu "LỖI ở bước: sao lưu"
}

th_migrate_loi() {
    LOI=migrate trien_khai
    la_loi; la_buoc "down shop:backup pull composer npm-ci npm-build migrate"; dang_bao_tri
    co_chu "LỖI ở bước: cập nhật cơ sở dữ liệu"
    [ "$(grep -c 'LỖI ở bước' "$O/man-hinh")" = 1 ] || hong "báo lỗi nhiều lần"
    co_chu "$O/nha/sao-luu/quan/ban-sao.sql.gz"
    co_chu "đang bảo trì"
    khong_co_chu "php artisan up"
}

th_chay_lai_sau_loi() {
    local cu
    LOI=migrate trien_khai; la_loi; khong_cho_kiem_tra
    co_chu "chạy lại: ./deploy.sh"; khong_co_chu "--kiem-tra"
    cu=$(bi_mat)
    # npm lỗi trước khi link bí mật được dùng lại, để chắc nó không bị đổi giữa chừng.
    LOI=npm trien_khai; la_loi
    [ "$(bi_mat)" = "$cu" ] || hong "link bí mật bị đổi"
    trien_khai
    la_ma 0; la_buoc "$KHONG_DOWN"; dang_ban
}

th_kiem_tra_loi_thi_van_phai_kiem_tra() {
    local cu
    them_migration_can_kiem_tra
    LOI=migrate trien_khai --kiem-tra
    la_loi; dang_bao_tri; cho_kiem_tra
    co_chu "chạy lại: ./deploy.sh --kiem-tra"
    cu=$(bi_mat)

    # Migration có thể đã chạy xong trước khi lỗi, nên dấu trong migrate:status không đủ để chặn.
    trang_thai "$DAU ...... [1] Ran" "$CAN_XEM ...... [2] Ran"
    trien_khai
    la_loi; la_buoc ""; dang_bao_tri; cho_kiem_tra
    co_chu "./deploy.sh --kiem-tra"; co_chu "php artisan up"

    trien_khai --kiem-tra
    la_ma 0; la_buoc "${KHONG_DOWN% up}"; dang_bao_tri; cho_kiem_tra
    [ "$(bi_mat)" = "$cu" ] || hong "link bí mật bị đổi"
    co_chu "https://quan.test/$cu"

    # Kiểm tra xong mà chưa mở bán thì vẫn từ chối; người triển khai tự mở bán rồi thì chạy bình thường.
    trien_khai; la_loi; la_buoc ""; dang_bao_tri
    rm "$O/quan/storage/framework/down"
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"; dang_ban; khong_cho_kiem_tra
}

th_dau_cho_kiem_tra_khong_vao_git() {
    "$GIT_THAT" -C "$DU_AN" check-ignore -q storage/framework/cho-kiem-tra || hong "chưa có trong .gitignore"
    # deploy.sh cũ đã chmod các tệp này; sửa chúng làm git pull lần đầu lên đợt A bị lỗi.
    grep -q cho-kiem-tra "$DU_AN/.gitignore" || hong "phải khai báo ở .gitignore gốc"
}

th_dang_bao_tri_bi_tu_choi() {
    LOI=migrate trien_khai; la_loi
    them_migration_can_kiem_tra
    trien_khai
    la_loi; la_buoc ""; dang_bao_tri
    co_chu "đang bảo trì"; khong_co_chu "chưa bị đụng tới"
}

th_bao_tri_tay_khong_co_link() {
    printf '{\n    "secret": null,\n    "status": 503\n}' > "$O/quan/storage/framework/down"
    trien_khai --kiem-tra
    la_ma 0; dang_bao_tri
    [[ $(bi_mat) =~ ^[0-9a-f]{32}$ ]] || hong "chưa có link bí mật"
    co_chu "https://quan.test/$(bi_mat)"
}

th_cai_lan_dau_chua_co_vendor() {
    them_migration_can_kiem_tra
    rmdir "$O/quan/vendor"
    printf '\n   ERROR  Migration table not found.  \n\n' > "$TRANG_THAI"
    trien_khai
    la_ma 0; la_buoc "composer $CAI_MOI"; la_phien_ban moi; dang_ban
}

th_chua_co_vendor_nhung_da_co_du_lieu() {
    # Chuyển máy chủ: clone mới, trỏ vào cơ sở dữ liệu đã có đơn.
    rmdir "$O/quan/vendor"
    trien_khai
    la_ma 0; la_buoc "composer $DAY_DU"
}

th_chua_co_vendor_va_can_kiem_tra() {
    them_migration_can_kiem_tra
    rmdir "$O/quan/vendor"
    trien_khai
    la_loi; la_buoc "composer"; la_phien_ban cu; dang_ban; co_chu "$CAN_XEM"
}

th_cai_lan_dau_chua_co_bang() {
    them_migration_can_kiem_tra
    printf '\n   ERROR  Migration table not found.  \n\n' > "$TRANG_THAI"
    trien_khai
    la_ma 0; la_buoc "$CAI_MOI"; la_phien_ban moi; dang_ban
}

th_khong_ket_noi_duoc_co_so_du_lieu() {
    printf '\n   Illuminate\\Database\\QueryException\n\n  SQLSTATE[HY000] [2002] Connection refused\n' > "$TRANG_THAI"
    trien_khai
    tu_choi_khi_dang_ban
    co_chu "Connection refused"
}

th_mat_vendor_khi_dang_bao_tri() {
    LOI=migrate trien_khai; la_loi
    rmdir "$O/quan/vendor"
    trien_khai
    la_ma 0; la_buoc "composer $KHONG_DOWN"; dang_ban
}

th_ban_moi_hon_giua_chung() {
    # Commit đẩy lên sau lúc kiểm tra dấu thì để lần sau, vì chưa được kiểm tra.
    export KHI_SAO_LUU="cd '$O/tac-gia' && echo moi-hon > phien-ban.txt && git commit -qam 'moi hon' && git push -q"
    trien_khai
    la_ma 0; la_phien_ban moi
    [ "$(git -C "$O/goc.git" show main:phien-ban.txt)" = moi-hon ] || hong "test chưa đẩy được bản mới hơn"
}

th_ban_moi_thay_deploy() {
    { echo '#!/usr/bin/env bash'; for _ in {1..400}; do echo 'echo BAN-MOI-CHAY-NHAM; exit 9'; done; } > "$O/tac-gia/deploy.sh"
    day_len
    trien_khai
    la_ma 0; la_buoc "$DAY_DU"; khong_co_chu BAN-MOI-CHAY-NHAM
    grep -q BAN-MOI-CHAY-NHAM "$O/quan/deploy.sh" || hong "deploy.sh mới chưa được kéo về"
}

# ---------------------------------------------------------------- chạy song song

chay() {
    O="$TAM/$1"
    NHAT_KY="$O/nhat-ky"
    TRANG_THAI="$O/trang-thai"
    export O NHAT_KY TRANG_THAI
    cp -r "$MAU" "$O"
    mkdir "$O/nha"
    : > "$NHAT_KY"; : > "$O/man-hinh"
    trang_thai "$DAU ...... [1] Ran"
    "$1"
}

mapfile -t TRUONG_HOP < <(declare -F | sed -n 's/^declare -f \(th_.*\)/\1/p')
declare -A PID
for ten in "${TRUONG_HOP[@]}"; do
    while (( $(jobs -rp | wc -l) >= 8 )); do wait -n || true; done
    (chay "$ten") > "$TAM/$ten.kq" 2>&1 &
    PID[$ten]=$!
done
so_hong=0
for ten in "${TRUONG_HOP[@]}"; do
    if wait "${PID[$ten]}"; then
        echo "ok    ${ten#th_}"
    else
        echo "HỎNG  ${ten#th_}"
        cat "$TAM/$ten.kq"
        so_hong=$((so_hong + 1))
    fi
done
echo "${#TRUONG_HOP[@]} trường hợp, $so_hong hỏng"
(( so_hong == 0 ))
