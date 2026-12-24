<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('created_at');
            $table->index('paid_at');
            $table->index(['status', 'completed_at', 'total']);
        });

        // InnoDB đã lập chỉ mục cho các khóa ngoại này, SQLite thì chưa.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            foreach (['order_items', 'order_status_logs'] as $table) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index('order_id'));
            }
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            foreach (['order_items', 'order_status_logs'] as $table) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex(['order_id']));
            }
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'completed_at', 'total']);
            $table->dropIndex(['paid_at']);
            $table->dropIndex(['created_at']);
        });
    }
};
