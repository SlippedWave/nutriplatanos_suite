<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            // How money already paid is given back: 'cash' or 'credit'.
            // Null when the refund only lowers what the customer still owes.
            $table->string('settlement_method', 20)->nullable()->after('refund_method');
            $table->decimal('settled_amount', 10, 2)->default(0)->after('settlement_method');
            $table->index(['settlement_method', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex(['settlement_method', 'created_at']);
            $table->dropColumn(['settlement_method', 'settled_amount']);
        });
    }
};
