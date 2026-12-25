#!/usr/bin/env bash
# Đưa bản mới lên máy chủ. Cách dùng và cách quay lui: DEPLOYMENT.md, mục 4 và mục Quay lui.
set -Eeuo pipefail

TEP_BAO_TRI=storage/framework/down

buoc_hien_tai="khởi động"
lan_dau=0
chua_doi_gi=0
ban_moi=
ban_cu=
tep_sao_luu=
trang_thai=

buoc() {
    buoc_hien_tai=$1
    echo
    echo "==> $1"
}

tinh_trang_site() {
    if [ -e "$TEP_BAO_TRI" ]; then
        echo "Site đang bảo trì, khách chưa đặt hàng được."
        if [ "$chua_doi_gi" = 1 ]; then
            echo "Code và dữ liệu chưa đổi. Muốn bán tiếp bằng bản cũ: php artisan up"
        else
            echo "Sửa lỗi rồi chạy lại ./deploy.sh, hoặc làm theo mục Quay lui trong DEPLOYMENT.md."
        fi
    elif [ "$lan_dau" = 1 ]; then
        echo "Đang cài lần đầu nên không bật bảo trì. Sửa lỗi rồi chạy lại ./deploy.sh."
    else
        echo "Site đang chạy chưa bị đụng tới."
    fi
}

bao_loi() {
    # Lỗi trong $( ) được báo một lần ở shell chính.
    (( BASH_SUBSHELL == 0 )) || exit "$1"
    trap - ERR INT TERM
    {
        echo
        echo "LỖI ở bước: $buoc_hien_tai"
        if [ -n "$ban_cu" ]; then echo "Bản code lúc bắt đầu: $ban_cu"; fi
        if [ -n "$tep_sao_luu" ]; then echo "Bản sao lưu: $tep_sao_luu"; fi
        tinh_trang_site
    } >&2
    exit "$1"
}

tu_choi() {
    { printf '%s\n' "$@"; tinh_trang_site; } >&2
    exit 1
}

doc_bi_mat() {
    [ -e "$TEP_BAO_TRI" ] || return 0
    php -r 'echo json_decode(file_get_contents($argv[1]), true)["secret"] ?? "";' "$TEP_BAO_TRI"
}

# Cài lần đầu thì chưa có gì để bảo trì hay sao lưu. Site đang bảo trì chắc chắn không phải cài lần đầu.
xem_co_phai_lan_dau() {
    if [ ! -e "$TEP_BAO_TRI" ] && [ ! -d vendor ]; then
        lan_dau=1
    elif ! trang_thai=$(php artisan migrate:status --no-ansi 2>&1); then
        if [ ! -e "$TEP_BAO_TRI" ] && [[ $trang_thai == *"Migration table not found"* ]]; then
            lan_dau=1
        else
            printf '%s\n' "$trang_thai" >&2
            return 1
        fi
    fi
}

# Migration có dòng @can-kiem-tra phải được người triển khai xem kết quả trước khi mở bán.
xem_dau_can_kiem_tra() {
    local danh_sach tep ten ma=0 cho=()
    danh_sach=$(git grep -l '@can-kiem-tra' "$ban_moi" -- database/migrations) || ma=$?
    # git grep trả 1 khi không tìm thấy, lớn hơn 1 khi lỗi.
    if (( ma > 1 )); then return "$ma"; fi
    while IFS= read -r tep; do
        if [ -z "$tep" ]; then continue; fi
        ten=$(basename "$tep" .php)
        grep -Eq "^[[:space:]]*${ten}[[:space:]].*Ran[[:space:]]*$" <<< "$trang_thai" || cho+=("  $ten")
    done <<< "$danh_sach"
    if (( ${#cho[@]} > 0 )); then
        tu_choi "Bản này có migration phải kiểm tra tay trước khi mở bán:" "${cho[@]}" "Chạy: ./deploy.sh --kiem-tra"
    fi
}

main() {
    local kiem_tra=0 tham_so sua_do bi_mat='' ket_qua dia_chi thu_muc_sao_luu
    cd "$(dirname "$0")"
    trap 'bao_loi $?' ERR
    trap 'bao_loi 130' INT TERM

    for tham_so in "$@"; do
        case "$tham_so" in
            --kiem-tra) kiem_tra=1 ;;
            *) tu_choi "Không hiểu tham số: $tham_so" "Cách dùng: ./deploy.sh [--kiem-tra]" ;;
        esac
    done
    thu_muc_sao_luu=${BACKUP_DIR:-$HOME/sao-luu/$(basename "$PWD")}

    buoc "kiểm tra thư mục code"
    # Bước chmod ở cuối đổi quyền vài tệp trong storage, đó không phải là sửa code.
    sua_do=$(git -c core.fileMode=false status --porcelain --untracked-files=no)
    if [ -n "$sua_do" ]; then
        tu_choi "Có tệp bị sửa trên máy chủ mà chưa commit:" "$sua_do"
    fi

    buoc "kiểm tra bản mới"
    ban_cu=$(git rev-parse --short HEAD)
    ban_moi=$(git rev-parse --symbolic-full-name '@{u}')
    git fetch
    if ! git merge-base --is-ancestor HEAD "$ban_moi" && ! git merge-base --is-ancestor "$ban_moi" HEAD; then
        tu_choi "Máy chủ có commit riêng nên không kéo thẳng bản mới về được."
    fi
    xem_co_phai_lan_dau

    if [ "$lan_dau" = 0 ]; then
        if [ "$kiem_tra" = 0 ]; then
            xem_dau_can_kiem_tra
        fi

        buoc "bật bảo trì"
        bi_mat=$(doc_bi_mat)
        if [ -n "$bi_mat" ]; then
            echo "Site đang bảo trì sẵn, dùng lại link bí mật cũ."
        else
            [ -e "$TEP_BAO_TRI" ] || chua_doi_gi=1
            bi_mat=$(openssl rand -hex 16)
            php artisan down --render="errors::503" --retry=60 --secret="$bi_mat"
        fi

        buoc "sao lưu cơ sở dữ liệu"
        ket_qua=$(php artisan shop:backup "$thu_muc_sao_luu" --no-ansi 2>&1) || { printf '%s\n' "$ket_qua" >&2; false; }
        printf '%s\n' "$ket_qua"
        tep_sao_luu=$(tail -n 1 <<< "$ket_qua")
        if [ ! -f "$tep_sao_luu" ]; then
            tep_sao_luu=
            echo "Lệnh sao lưu không tạo ra tệp nào." >&2
            false
        fi
    fi

    buoc "kéo code"
    chua_doi_gi=0
    # Kéo đúng bản vừa kiểm tra ở trên, không lấy commit mới đẩy lên sau đó.
    git -c core.fileMode=false pull --ff-only . "$ban_moi"

    buoc "cài thư viện PHP"
    composer install --no-dev --optimize-autoloader --no-interaction

    buoc "dựng giao diện"
    # public/build bị gitignore; storefront và admin lấy CSS/JS từ Vite.
    npm ci
    npm run build

    buoc "cập nhật cơ sở dữ liệu"
    php artisan migrate --force

    buoc "nạp lại cache"
    if [ ! -e public/storage ]; then
        php artisan storage:link
    fi

    php artisan config:clear
    php artisan route:clear
    php artisan view:clear

    php artisan config:cache
    php artisan route:cache
    php artisan view:cache

    buoc "phân quyền thư mục"
    sudo chown -R www-data:www-data storage bootstrap/cache
    sudo chmod -R ug+rwx storage bootstrap/cache

    echo
    if [ "$lan_dau" = 1 ]; then
        echo "Đã cài xong bản $(git rev-parse --short HEAD)."
        return
    fi
    if [ "$kiem_tra" = 1 ]; then
        dia_chi=$(sed -n 's/^APP_URL=//p' .env | tail -n 1 | tr -d "\"'\r")
        echo "Đã lên bản $(git rev-parse --short HEAD). Site vẫn đang bảo trì để bạn kiểm tra."
        echo "Vào site bằng link bí mật: ${dia_chi%/}/$bi_mat"
        echo "Mở bán lại khi mọi thứ đúng: php artisan up"
    else
        buoc "mở bán lại"
        php artisan up
        echo "Đã lên bản $(git rev-parse --short HEAD) và mở bán lại."
    fi
    echo "Bản code lúc bắt đầu: $ban_cu"
    echo "Bản sao lưu: $tep_sao_luu"
}

# Bash đọc script theo từng đoạn. Gói trong main và exit cùng dòng để kéo deploy.sh mới về không ảnh hưởng lần đang chạy.
main "$@"; exit
