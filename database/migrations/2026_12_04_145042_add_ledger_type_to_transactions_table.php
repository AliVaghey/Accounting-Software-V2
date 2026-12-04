<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('ledger_type', 4)->nullable();
            $table->index(['user_id', 'contact_id', 'ledger_type', 'created_at', 'id'], 'transactions_contact_ledger_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_contact_ledger_index');
            $table->dropColumn('ledger_type');
        });
    }
};
