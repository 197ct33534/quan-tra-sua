<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->string('tone', 20)->default('taro');
        });
        foreach (DB::table('categories')->orderBy('sort_order')->orderBy('id')->pluck('id') as $i => $id) {
            DB::table('categories')->where('id', $id)->update(['tone' => ['taro', 'ember', 'yolk', 'matcha'][$i % 4]]);
        }
        Schema::table('coupons', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->string('description')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('completed_at')->nullable()->index();
            $table->string('cancel_reason')->nullable();
            $table->index(['coupon_code', 'status']);
            $table->index(['status', 'created_at']);
        });
        $completed = DB::raw('COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)');
        DB::table('orders')->where('status', 'completed')->update(['completed_at' => $completed, 'paid_at' => $completed]);
        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_logs');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['completed_at']);
            $table->dropIndex(['coupon_code', 'status']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['completed_at', 'paid_at', 'cancel_reason']);
        });
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'usage_limit', 'description']));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('tone'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('is_featured'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
        });
        Schema::dropIfExists('settings');
    }
};
