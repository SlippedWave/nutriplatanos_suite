<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional figures behind the dashboard. Null always means "not set".
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost', 10, 2)->nullable()->after('description');
        });

        // Cost at the time of the sale, so later cost changes don't rewrite past margins.
        Schema::table('product_lists', function (Blueprint $table) {
            $table->decimal('unit_cost', 10, 2)->nullable()->after('price_per_unit');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_term_days')->nullable()->after('rfc');
        });

        Schema::table('cameras', function (Blueprint $table) {
            $table->unsignedInteger('min_stock')->nullable()->after('box_stock');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->decimal('monthly_sales_goal', 12, 2)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('cost'));
        Schema::table('product_lists', fn (Blueprint $table) => $table->dropColumn('unit_cost'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('payment_term_days'));
        Schema::table('cameras', fn (Blueprint $table) => $table->dropColumn('min_stock'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('monthly_sales_goal'));
    }
};
