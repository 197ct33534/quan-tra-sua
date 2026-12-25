<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete(); // null là nhóm dùng chung
            $table->string('name', 60);
            $table->boolean('is_multiple')->default(false);
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('max_select')->nullable(); // null là không giới hạn
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('label', 40)->nullable();
            $table->unsignedInteger('price')->default(0);
            $table->boolean('is_available')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Nhóm riêng của món cũng có dòng ở đây, để mọi nơi đọc lựa chọn theo một đường.
        Schema::create('option_group_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->primary(['product_id', 'option_group_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('image_style', 20)->default('default')->after('has_options');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->json('options')->nullable()->after('toppings');
        });
    }

    public function down(): void
    {
        // Đơn cũ được chuyển sang vẫn còn các cột cũ. Đơn đặt sau nâng cấp chỉ có `options`.
        $newOrders = DB::table('order_items')
            ->whereJsonLength('options', '>', 0)
            ->whereNull(['size', 'sugar', 'ice', 'spice'])
            ->where(fn ($query) => $query->whereNull('toppings')->orWhereJsonLength('toppings', 0))
            ->distinct()->count('order_id');

        if ($newOrders > 0) {
            throw new RuntimeException("Không quay lui được: đã có {$newOrders} đơn đặt sau khi nâng cấp, quay lui thì các đơn đó sẽ mất chi tiết món khách chọn. Xem mục Quay lui trong DEPLOYMENT.md.");
        }

        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('options'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('image_style'));
        Schema::dropIfExists('option_group_product');
        Schema::dropIfExists('options');
        Schema::dropIfExists('option_groups');
    }
};
