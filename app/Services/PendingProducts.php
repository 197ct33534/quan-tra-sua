<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Digest;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Món vừa tạo từ mẫu và chưa từng được bật bán, để chủ quán bật cùng lúc. Danh sách là của cả quán chứ không của phiên:
 * phiên của chủ quán không biết nhân viên vừa bật rồi tắt món nào.
 *
 * Nơi nào bật một món cũng phải gọi forget() trong cùng giao dịch, sau khi đã khóa dòng món. Luôn khóa món trước,
 * danh sách sau, để hai bên chờ nhau chứ không khóa chéo.
 */
class PendingProducts
{
    /** Dòng trong bảng settings: `{names: list<string>, ids: list<int>}`, hoặc null khi không còn món nào. */
    private const KEY = 'menu_template_pending';

    public function __construct(private ShopSettings $settings) {}

    /** Gọi trong giao dịch tạo món. */
    public function add(string $template, array $ids): void
    {
        $pending = $this->read(lock: true);
        // Món của lượt trước đã bị xóa thì bỏ luôn, để tên mẫu cũ không còn đi theo.
        $left = Product::whereKey($pending['ids'])->orderBy('id')->pluck('id')->all();
        $this->write([...($left ? $pending['names'] : []), $template], [...$left, ...$ids]);
    }

    /** Món vừa được bật. Không nằm trong danh sách thì chỉ tốn một câu đọc và không khóa gì. */
    public function forget(int $id): void
    {
        if (in_array($id, $this->read()['ids'], true)) {
            $pending = $this->read(lock: true);
            $this->write($pending['names'], array_diff($pending['ids'], [$id]));
        }
    }

    public function clear(): void
    {
        $this->write([], []);
    }

    /**
     * Những gì khung ở trang Món hiện ra. Món đã bị xóa tự rơi ra; null khi không còn món nào.
     *
     * @return ?array{template: string, products: Collection<int, array{product: Product, state: string, reason: string}>, ready: int, version: string}
     */
    public function panel(): ?array
    {
        // Trang nào cũng nạp cài đặt quán, nên không có danh sách thì không tốn thêm câu nào.
        return $this->describe($this->decode($this->settings->all()[self::KEY] ?? null));
    }

    /**
     * Bật các món bán được trong khung chủ quán đang xem.
     *
     * @return Collection<int, Product> Rỗng khi khung đã đổi, hoặc không có món nào bật được.
     */
    public function open(string $version): Collection
    {
        // Phải biết khóa món nào trước khi mở giao dịch: câu đọc thường đầu tiên ở trong đó chốt ảnh chụp dữ liệu của MySQL.
        $ids = $this->read()['ids'];

        return DB::transaction(function () use ($ids, $version) {
            Product::whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
            // Danh sách có thêm món chưa khóa ở trên thì mã phiên bản cũng đã khác.
            $pending = $this->read(lock: true);
            $panel = $this->describe($pending);
            if (! $panel || $panel['version'] !== $version) {
                return new Collection;
            }
            $open = $panel['products']->where('state', '!=', 'blocked')->pluck('product');
            Product::whereKey($open->pluck('id'))->update(['is_available' => true]);
            $this->write($pending['names'], array_diff($pending['ids'], $open->pluck('id')->all()));

            return $open;
        }, 3);
    }

    /**
     * Mỗi lý do chưa bán được một câu, kèm tên các món.
     *
     * @param  Collection<int, array{product: Product, state: string, reason: string}>  $rows
     * @return list<string>
     */
    public static function reasons(Collection $rows): array
    {
        return $rows->where('state', 'blocked')->groupBy('reason')
            ->map(fn (Collection $same, string $reason) => Text::names($same->pluck('product.name')).' '.Str::lcfirst($reason).'.')
            ->values()->all();
    }

    private function describe(array $pending): ?array
    {
        if (! $pending['ids']) {
            return null;
        }
        $rows = Product::whereKey($pending['ids'])->where('is_available', false)->with(['category', 'optionGroups.options'])->orderBy('id')->get()
            ->toBase()->map(fn (Product $product) => ['product' => $product] + MenuDraft::state($product, $product->category));

        return $rows->isEmpty() ? null : [
            'template' => collect($pending['names'])->join(', ', ' và '),
            'products' => $rows,
            'ready' => $rows->where('state', '!=', 'blocked')->count(),
            'version' => Digest::of($rows->map(fn (array $row) => [
                $row['product']->only(['id', 'name', 'category_id']), $row['product']->priceLabel(), $row['state'], $row['reason'],
            ])->all()),
        ];
    }

    /** @return array{names: list<string>, ids: list<int>} */
    private function read(bool $lock = false): array
    {
        return $this->decode(DB::table('settings')->where('key', self::KEY)->when($lock, fn ($query) => $query->lockForUpdate())->value('value'));
    }

    private function decode(?string $value): array
    {
        return json_decode((string) $value, true) ?: ['names' => [], 'ids' => []];
    }

    private function write(array $names, array $ids): void
    {
        $this->settings->save([self::KEY => $ids
            ? json_encode(['names' => array_values(array_unique($names)), 'ids' => array_values($ids)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : null]);
    }
}
