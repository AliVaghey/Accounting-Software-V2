<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('tag_transaction')->whereIn('transaction_id',
            DB::table('transactions')->select('id')->where('is_income', true)
        )->delete();

        DB::table('tag_transaction')->select('transaction_id')->selectRaw('MIN(tag_id) as oldest_tag_id')
            ->groupBy('transaction_id')->havingRaw('COUNT(*) > 1')
            ->chunkById(200, function (Collection $attachments): void {
                foreach ($attachments as $attachment) {
                    DB::table('tag_transaction')->where('transaction_id', $attachment->transaction_id)
                        ->where('tag_id', '!=', $attachment->oldest_tag_id)->delete();
                }
            }, 'transaction_id');

        Schema::table('tag_transaction', function (Blueprint $table) {
            $table->unique('transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tag_transaction', function (Blueprint $table) {
            $table->dropUnique(['transaction_id']);
        });
    }
};
