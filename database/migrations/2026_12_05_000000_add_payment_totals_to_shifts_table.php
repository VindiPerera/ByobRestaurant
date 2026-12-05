<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Split the closing till into counted cash and the card / bank sales
     * taken from the system (both without the card service charge).
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->decimal('cash_total', 12, 2)->nullable()->after('actual_total');
            $table->decimal('card_total', 12, 2)->nullable()->after('cash_total');
            $table->decimal('bank_total', 12, 2)->nullable()->after('card_total');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['cash_total', 'card_total', 'bank_total']);
        });
    }
};
