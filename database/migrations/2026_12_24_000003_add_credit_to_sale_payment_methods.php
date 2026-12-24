<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_payments', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'check', 'card', 'other', 'credit'])
                ->default('cash')->change();
        });
    }

    public function down(): void
    {
        DB::table('sale_payments')->where('payment_method', 'credit')->update(['payment_method' => 'other']);

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'check', 'card', 'other'])
                ->default('cash')->change();
        });
    }
};
