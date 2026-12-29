<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'customer_order_number')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('customer_order_number', 100)->nullable()->after('serial_number');
            });
        }

        if (! Schema::hasColumn('product_variants', 'lowest_price_30d')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->decimal('lowest_price_30d', 10, 2)->nullable()->after('sale_price');
            });
        }

        if (! Schema::hasTable('product_variant_price_logs')) {
            Schema::create('product_variant_price_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
                $table->decimal('price', 10, 2);
                $table->timestamp('recorded_at')->useCurrent();

                $table->index(['product_variant_id', 'recorded_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_price_logs');

        if (Schema::hasColumn('product_variants', 'lowest_price_30d')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropColumn('lowest_price_30d');
            });
        }

        if (Schema::hasColumn('orders', 'customer_order_number')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('customer_order_number');
            });
        }
    }
};
