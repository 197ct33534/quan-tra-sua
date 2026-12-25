<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OptionSelection;
use App\Services\PricingService;
use App\Services\ShopSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

class DemoSeeder extends Seeder
{
    private const CUSTOMERS = ['An', 'Minh', 'Trang', 'Quân', 'Hương', 'Ngọc', 'Phúc', 'Lan', 'Khánh', 'Đạt', 'Linh', 'Hà', 'Tâm', 'Tú', 'Khoa', 'Vy', 'My', 'Thảo', 'Mai', 'Phong', 'Long', 'Bảo', 'Như', 'Nam'];

    /** Ghi chú mẫu theo kiểu ảnh của món. Món kiểu khác (chai nước, bánh kem...) thì không ghi chú. */
    private const NOTES = [
        'cup' => ['Không lấy ống hút', 'Để riêng topping', 'Ít ngọt hơn chút'],
        'plate' => ['Không hành', 'Để riêng sốt', 'Cắt nhỏ giúp mình'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Không được tạo dữ liệu demo trên production.');
        }
        DB::transaction(function () {
            app(ShopSettings::class)->save([
                'name' => config('app.name'), 'slogan' => 'Trà sữa và bánh tráng', 'phone' => '0900000000', 'facebook' => null, 'instagram' => null, 'zalo' => null,
                'address' => '18 Đường Nắng Mai, TP.HCM', 'mode' => 'always', 'opens_at' => '08:00', 'closes_at' => '22:00',
                'bank_id' => '', 'account_no' => '', 'account_name' => '', 'shipping_fee' => 15000, 'free_shipping_from' => 150000,
            ]);
            $this->catalog();
            $password = bcrypt('password');
            foreach (['admin' => 'Quản trị viên', 'staff' => 'Nhân viên'] as $role => $name) {
                $operators[$role] = User::create(compact('role', 'name', 'password') + ['email' => $role.'@trasua.test', 'phone' => $role === 'admin' ? '0900000001' : '0900000003']);
            }
            $this->orders($operators['staff'], $password);
        });
    }

    /** Làm mới đơn mẫu trên bản demo đang chạy. Giữ đơn khách tự đặt, thực đơn, thông tin quán và tài khoản khác. */
    public function refreshOrders(User $staff): void
    {
        DB::transaction(function () use ($staff) {
            $samples = User::where('role', 'customer')->whereIn('email', array_map($this->customerEmail(...), array_keys(self::CUSTOMERS)))->pluck('id');
            Order::whereIn('user_id', $samples)->delete();
            User::whereKey($samples)->delete();
            // Không ai cần đăng nhập bằng khách mẫu, nên không để mật khẩu đoán được.
            $this->orders($staff, bcrypt(Str::random(40)));
        });
    }

    private function customerEmail(int $i): string
    {
        return ($i ? 'khach'.($i + 1) : 'khach').'@trasua.test';
    }

    private function copyImage(string $slug): ?string
    {
        $source = database_path("seeders/images/$slug.webp");
        if (! is_file($source)) {
            return null;
        }
        $path = "demo/$slug.webp";
        if (! Storage::disk('public')->put($path, file_get_contents($source))) {
            throw new RuntimeException("Không thể lưu ảnh $slug.");
        }

        return $path;
    }

    private function catalog(): void
    {
        $this->copyImage('hero');
        // --- Lựa chọn dùng chung. Trang món xếp topping theo tên. ---
        $presets = config('option_presets');
        $toppings = [
            ['name' => 'Trân châu đen', 'price' => 5000, 'sort_order' => 7],
            ['name' => 'Trân châu trắng', 'price' => 5000, 'sort_order' => 6],
            ['name' => 'Thạch phô mai', 'price' => 7000, 'sort_order' => 5],
            ['name' => 'Pudding trứng', 'price' => 8000, 'sort_order' => 2],
            ['name' => 'Kem cheese', 'price' => 10000, 'sort_order' => 1],
            ['name' => 'Thạch dừa', 'price' => 5000, 'sort_order' => 4],
            ['name' => 'Thạch cà phê', 'price' => 6000, 'sort_order' => 3],
            ['name' => 'Hạt sen', 'price' => 8000, 'sort_order' => 0],
        ];
        $shared = [
            'cup' => [
                $this->group($presets['duong']),
                $this->group($presets['da']),
                $this->group(['name' => 'Topping', 'is_multiple' => true, 'is_required' => false, 'max_select' => null, 'sort_order' => 40, 'options' => $toppings]),
            ],
            'plate' => [$this->group($presets['do-cay'])],
        ];

        // --- Danh mục + sản phẩm ---
        $data = [
            [
                'name' => 'Trà sữa', 'tone' => 'taro',
                'description' => 'Trà sữa thơm béo, nhiều topping hấp dẫn',
                'image_style' => 'cup',
                'products' => [
                    ['Trà sữa truyền thống', 25000, 'Vị trà sữa nguyên bản đậm đà.'],
                    ['Trà sữa trân châu đường đen', 32000, 'Trà sữa cùng trân châu đường đen dẻo thơm.'],
                    ['Trà sữa matcha', 35000, 'Matcha Nhật Bản hòa quyện sữa tươi.'],
                    ['Trà sữa khoai môn', 33000, 'Khoai môn bùi béo, màu tím đẹp mắt.'],
                    ['Hồng trà sữa', 28000, 'Hồng trà đậm vị kết hợp sữa.'],
                    ['Trà sữa ô long nướng', 34000, 'Trà ô long rang thơm cùng sữa.'],
                    ['Trà sữa lài', 20000, 'Trà lài thơm nhẹ, vị sữa thanh.'],
                    ['Trà sữa Thái xanh', 20000, 'Trà Thái xanh thơm mùi lá, béo vừa.'],
                    ['Trà sữa Thái đỏ', 20000, 'Trà Thái đỏ đậm màu, đậm vị.'],
                    ['Trà sữa tiramisu', 36000, 'Trà sữa phủ kem tiramisu rắc cacao.'],
                    ['Trà sữa bánh flan', 35000, 'Hai bánh flan mềm trong ly trà sữa.'],
                ],
            ],
            [
                'name' => 'Sữa tươi và kem trứng', 'description' => 'Sữa tươi đường đen, cacao và kem trứng khè.', 'image_style' => 'cup', 'tone' => 'yolk',
                'products' => [
                    ['Sữa tươi trân châu đường đen', 27000, 'Sữa tươi, trân châu nấu đường đen.'],
                    ['Matcha đường đen', 32000, 'Matcha sữa với đường đen và trân châu.'],
                    ['Khoai môn đường đen', 32000, 'Khoai môn béo bùi quyện đường đen.'],
                    ['Chocolate đường đen', 32000, 'Chocolate sữa với trân châu đường đen.'],
                    ['Cacao sữa kem trứng khè', 35000, 'Cacao sữa phủ kem trứng khè lửa.'],
                    ['Matcha kem trứng khè', 35000, 'Matcha sữa phủ kem trứng khè lửa.'],
                    ['Milo dầm trân châu', 25000, 'Milo dầm đá bào với trân châu đen.'],
                    ['Sữa tươi sốt dâu', 30000, 'Sữa tươi với sốt dâu chua ngọt.'],
                ],
            ],
            [
                'name' => 'Trà trái cây', 'tone' => 'matcha', 'description' => 'Trà pha cùng trái cây.', 'image_style' => 'cup',
                'products' => [
                    ['Trà đào cam sả', 32000, 'Trà đào, cam và sả.'],
                    ['Trà vải hoa hồng', 35000, 'Vải ngọt và hương hoa hồng.'],
                    ['Trà chanh dây', 29000, 'Trà chua nhẹ vị chanh dây.'],
                    ['Trà dâu tằm', 32000, 'Trà với dâu tằm ngâm.'],
                    ['Trà nhãn', 30000, 'Trà thanh với nhãn nguyên trái.'],
                    ['Lục trà mãng cầu', 30000, 'Lục trà với mãng cầu chua dịu.'],
                    ['Trà xoài kem cheese', 32000, 'Trà xoài phủ lớp kem cheese mặn nhẹ.'],
                    ['Trà dưa lưới', 30000, 'Trà với dưa lưới thơm mát.'],
                ],
            ],
            [
                'name' => 'Cà phê và đá xay', 'description' => 'Cà phê pha phin và các món đá xay.', 'image_style' => 'cup', 'tone' => 'taro',
                'products' => [
                    ['Cà phê sữa đá', 25000, 'Cà phê phin đậm với sữa đặc.'],
                    ['Bạc xỉu đá', 25000, 'Nhiều sữa, thơm nhẹ cà phê.'],
                    ['Cà phê caramel muối', 30000, 'Cà phê sữa với sốt caramel muối.'],
                    ['Matcha đá xay', 45000, 'Matcha xay đá mịn, phủ kem tươi.'],
                    ['Cookie đá xay', 45000, 'Bánh quy xay cùng sữa, phủ kem tươi.'],
                    ['Chocolate đá xay', 45000, 'Chocolate xay đá, phủ kem và sốt.'],
                    ['Cà phê đá xay', 45000, 'Cà phê xay đá mịn, phủ kem tươi.'],
                ],
            ],
            [
                'name' => 'Bánh tráng trộn', 'tone' => 'ember',
                'description' => 'Bánh tráng trộn chua cay đậm đà vị Sài Gòn',
                'image_style' => 'plate',
                'products' => [
                    ['Bánh tráng trộn đặc biệt', 25000, 'Đầy đủ topping: khô bò, trứng cút, xoài, rau răm.'],
                    ['Bánh tráng trộn sa tế', 20000, 'Cay nồng vị sa tế thơm lừng.'],
                    ['Bánh tráng trộn bơ', 22000, 'Béo ngậy vị bơ hành phi.'],
                    ['Bánh tráng trộn muối tôm', 18000, 'Đậm đà vị muối tôm Tây Ninh.'],
                    ['Bánh tráng trộn tóp mỡ', 35000, 'Thêm tóp mỡ chiên giòn.'],
                    ['Bánh tráng trộn tá lả', 30000, 'Mỗi thứ một ít: trứng cút, khô bò, xoài, đậu phộng.'],
                    ['Bánh tráng tỏi sa tế mỡ hành', 25000, 'Tỏi phi, sa tế và mỡ hành.'],
                    ['Bánh tráng bò tỏi chua cay', 15000, 'Khô bò, tỏi, ớt và tắc.'],
                ],
            ],
            [
                'name' => 'Bánh tráng nướng', 'tone' => 'yolk',
                'description' => 'Bánh tráng nướng giòn rụm kiểu Đà Lạt',
                'image_style' => 'plate',
                'products' => [
                    ['Bánh tráng nướng thập cẩm', 30000, 'Trứng, xúc xích, phô mai, hành, pa-tê.'],
                    ['Bánh tráng nướng trứng', 20000, 'Giòn rụm với trứng và hành lá.'],
                    ['Bánh tráng nướng phô mai', 28000, 'Phô mai kéo sợi béo ngậy.'],
                    ['Bánh tráng nướng bò khô', 32000, 'Thêm khô bò đậm đà.'],
                ],
            ],
            [
                'name' => 'Ăn vặt', 'description' => 'Món ăn kèm cho cả nhóm.', 'image_style' => 'plate', 'tone' => 'matcha',
                'products' => [
                    ['Bánh tráng cuốn tôm', 12000, 'Bánh tráng dẻo cuốn tôm và rau thơm.'],
                    ['Hot dog phô mai kéo sợi', 18000, 'Vỏ giòn, phô mai kéo sợi.'],
                    ['Trứng nướng phô mai', 30000, 'Trứng nướng phủ phô mai và hành lá.'],
                    ['Cơm cháy mắm hành', 15000, 'Cơm cháy giòn, mắm hành đậm vị.'],
                ],
            ],
        ];

        foreach ($data as $i => $cat) {
            $category = Category::updateOrCreate(
                ['slug' => Str::slug($cat['name'])],
                [
                    'name' => $cat['name'],
                    'description' => $cat['description'],
                    'tone' => $cat['tone'],
                    'sort_order' => $i,
                    'is_active' => true,
                ]
            );

            foreach ($cat['products'] as $j => $p) {
                $product = Product::updateOrCreate(
                    ['slug' => Str::slug($p[0])],
                    [
                        'category_id' => $category->id,
                        'name' => $p[0],
                        'price' => $p[1],
                        'is_featured' => $j === 0,
                        'image' => $this->copyImage(Str::slug($p[0])),
                        'description' => $p[2],
                        'is_available' => true,
                        'image_style' => $cat['image_style'],
                        'sort_order' => $j,
                    ]
                );
                $groups = $shared[$cat['image_style']];
                if ($cat['image_style'] === 'cup') {
                    $groups[] = $this->group($presets['size'], $product);
                }
                $product->optionGroups()->sync(collect($groups)->mapWithKeys(fn (OptionGroup $group) => [$group->id => ['sort_order' => $group->sort_order]]));
            }
        }
    }

    /** Nhóm dùng chung, hoặc nhóm riêng của món. */
    private function group(array $preset, ?Product $owner = null): OptionGroup
    {
        $group = OptionGroup::updateOrCreate(['product_id' => $owner?->id, 'name' => $preset['name']], Arr::except($preset, 'options'));
        foreach ($preset['options'] as $i => $option) {
            $group->options()->updateOrCreate(['name' => $option['name']], $option + ['sort_order' => $i]);
        }

        return $group;
    }

    /**
     * Khách mẫu chọn ngẫu nhiên một lựa chọn còn bán. Nhóm không bắt buộc thì nửa số khách bỏ qua.
     * Xếp theo id để đổi thứ tự hiển thị thì đơn mẫu vẫn như cũ.
     *
     * @return list<int>
     */
    private function choose(OptionGroup $group, Randomizer $random): array
    {
        $options = $group->availableOptions()->sortBy('id')->values()->modelKeys();
        if (! $options || (! $group->is_required && ! $random->getInt(0, 1))) {
            return [];
        }

        return [$options[$random->getInt(0, count($options) - 1)]];
    }

    private function orders(User $staff, string $password): void
    {
        $random = new Randomizer(new Mt19937(23122026));
        $now = now()->startOfSecond();
        foreach (self::CUSTOMERS as $i => $name) {
            $customers[] = User::create([
                'name' => $name, 'email' => $this->customerEmail($i), 'role' => 'customer',
                'password' => $password, 'phone' => sprintf('0900000%03d', $i ? $i + 3 : 2), 'address' => ($i + 1).' Đường Hoa Nắng',
            ]);
        }
        foreach ([
            ['NANG10', 'percent', 10, 0, 'Giảm 10%'],
            ['VUIVE', 'fixed', 15000, 80000, 'Bớt 15.000đ'],
            ['HENBAN', 'percent', 15, 120000, 'Ưu đãi nhóm'],
            ['HETHAN', 'fixed', 5000, 0, 'Đã kết thúc'],
            ['HETLUOT', 'fixed', 5000, 0, 'Ưu đãi mở bán'],
        ] as [$code,$type,$value,$minimum,$description]) {
            $coupons[] = Coupon::updateOrCreate(['code' => $code], compact('type', 'value', 'description') + [
                'starts_at' => $now->copy()->subDays(61), 'expires_at' => $code === 'HETHAN' ? $now->copy()->subDay() : $now->copy()->addMonth(),
                'min_order_value' => $minimum, 'usage_limit' => $code === 'HETLUOT' ? 1 : null, 'is_active' => true,
            ]);
        }
        // Món đang hết sạch một nhóm bắt buộc thì khách không mua được, nên đơn mẫu cũng bỏ qua.
        $products = Product::with('optionGroups.options')->orderBy('id')->get()->reject(fn ($product) => $product->blockedGroup())->values();
        if ($products->isEmpty()) {
            throw new RuntimeException('Chưa có món nào để tạo đơn mẫu.');
        }
        $pricing = app(PricingService::class);
        $selection = app(OptionSelection::class);
        $hours = [8, 9, 10, 11, 11, 12, 12, 12, 13, 13, 14, 15, 16, 17, 17, 18, 18, 19, 19, 20, 20, 21];
        $days = [];
        for ($d = 59; $d >= 1; $d--) {
            $date = $now->copy()->subDays($d);
            for ($j = 0; $j < ($date->isWeekend() ? 14 : 8); $j++) {
                $days[] = $date;
            }
        }
        $flow = ['pending', 'confirmed', 'preparing', 'delivering', 'completed'];
        // Phút chờ trước mỗi bước: xác nhận, bắt đầu pha, giao / sẵn sàng, hoàn thành.
        $waits = [[1, 4], [3, 9], [5, 20], [5, 20]];
        $todayHours = array_values(array_filter($hours, fn ($hour) => $now->hour > $hour));
        $todayCount = intdiv(18 * count($todayHours), count($hours));
        for ($n = 0; $n < 600; $n++) {
            $active = $n >= 592;
            $cancelled = $n < 580 && $n % 20 === 10;
            $status = $active ? $flow[intdiv($n - 592, 2)] : ($cancelled ? 'cancelled' : 'completed');
            $delivery = $active ? $n % 2 === 0 : $random->getInt(0, 9) < 6;
            $fulfillment = $delivery ? 'delivery' : 'takeaway';
            $payment_method = $n === 592 || $n % 3 === 0 ? 'vietqr' : 'cod';
            $customer = $customers[$n % 6 === 0 ? 0 : $random->getInt(0, 23)];
            $steps = $cancelled ? ['pending', 'cancelled'] : array_slice($flow, 0, array_search($status, $flow, true) + 1);
            $elapsed = [0];
            for ($step = 1; $step < count($steps); $step++) {
                $elapsed[$step] = $elapsed[$step - 1] + $random->getInt(...$waits[$step - 1]);
            }
            if ($active) {
                $at = $now->copy()->subMinutes(end($elapsed) + $random->getInt(1, 6))->max($now->copy()->startOfDay());
            } elseif ($n >= 592 - $todayCount) {
                $at = $now->copy()->setTime($todayHours[$random->getInt(0, count($todayHours) - 1)], $random->getInt(0, 59));
                $at = $at->min($now->copy()->subMinutes(end($elapsed)));
            } else {
                $at = $days[$n < 580 ? intdiv($n * count($days), 580) : $random->getInt(0, count($days) - 1)]->copy()
                    ->setTime($hours[$random->getInt(0, count($hours) - 1)], $random->getInt(0, 59));
            }
            $items = [];
            $subtotal = 0;
            $lines = $random->getInt(1, 3);
            for ($line = 0; $line < $lines; $line++) {
                $product = $products[$line === 0 && $n % 4 === 0 ? min(1, count($products) - 1) : $random->getInt(0, count($products) - 1)];
                // Nhóm có phụ thu, số lượng, rồi nhóm miễn phí: đổi thứ tự này thì doanh thu mẫu đổi theo.
                [$paid, $free] = $product->optionGroups->partition(fn ($group) => $group->options->max('price') > 0);
                $ids = $paid->flatMap(fn ($group) => $this->choose($group, $random))->all();
                $quantity = $random->getInt(1, 2);
                array_push($ids, ...$free->flatMap(fn ($group) => $this->choose($group, $random)));
                $options = $selection->resolve($product, $ids);
                $fee = array_sum(array_column($options, 'price'));
                $price = $product->price + $fee;
                $subtotal += $price * $quantity;
                $items[] = [
                    'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $quantity,
                    'note' => $line === 0 && $n % 5 === 2 ? (self::NOTES[$product->image_style][$n % 3] ?? null) : null,
                    'unit_price' => $price, 'options_fee' => $fee, 'options' => json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'line_total' => $price * $quantity, 'created_at' => $at, 'updated_at' => $at,
                ];
            }
            $coupon = $n === 0 ? $coupons[4] : ($n % 4 === 1 ? $coupons[$n % 3] : null);
            $discount = $coupon?->discountFor($subtotal) ?? 0;
            $shipping_fee = $pricing->shippingFee($fulfillment, $subtotal);
            $last = $at->copy()->addMinutes(end($elapsed))->min($now);
            $reason = $cancelled ? ['Khách đổi ý', 'Khách đặt trùng', 'Sai địa chỉ'][intdiv($n, 20) % 3] : null;
            $order = new Order(compact('subtotal', 'discount', 'shipping_fee', 'fulfillment', 'payment_method', 'status') + [
                'order_code' => 'ORD-'.$at->format('Ymd').'-'.sprintf('%04d', $n + 1),
                'user_id' => $customer->id, 'customer_name' => $customer->name, 'phone' => $customer->phone,
                'address' => $delivery ? $customer->address : null, 'coupon_code' => $discount ? $coupon->code : null,
                'total' => $subtotal - $discount + $shipping_fee, 'cancel_reason' => $reason,
                'completed_at' => $status === 'completed' ? $last : null,
                'paid_at' => $status === 'completed' || ($active && $payment_method === 'vietqr' && $status !== 'pending') ? $last : null,
            ]);
            $order->created_at = $at;
            $order->updated_at = $last;
            $order->save();
            foreach ($items as $index => $item) {
                $items[$index]['order_id'] = $order->id;
            }
            DB::table('order_items')->insert($items);
            $logs = [];
            foreach ($steps as $i => $step) {
                $logs[] = ['order_id' => $order->id, 'from_status' => $steps[$i - 1] ?? null, 'to_status' => $step,
                    'user_id' => $i ? $staff->id : $customer->id, 'note' => $step === 'cancelled' ? $reason : null,
                    'created_at' => $at->copy()->addMinutes($elapsed[$i])->min($now)];
            }
            DB::table('order_status_logs')->insert($logs);
        }
    }
}
