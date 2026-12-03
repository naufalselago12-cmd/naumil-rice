<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'loyalty_claim_token')) {
                $table->string('loyalty_claim_token', 64)->nullable()->unique()->after('points_used');
            }
            if (!Schema::hasColumn('orders', 'loyalty_claimed_at')) {
                $table->dateTime('loyalty_claimed_at')->nullable()->after('loyalty_claim_token');
            }
            if (!Schema::hasColumn('orders', 'loyalty_claimed_by_client_id')) {
                $table->foreignId('loyalty_claimed_by_client_id')
                    ->nullable()
                    ->after('loyalty_claimed_at')
                    ->constrained('clients')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'loyalty_claimed_by_client_id')) {
                $table->dropConstrainedForeignId('loyalty_claimed_by_client_id');
            }
            if (Schema::hasColumn('orders', 'loyalty_claimed_at')) {
                $table->dropColumn('loyalty_claimed_at');
            }
            if (Schema::hasColumn('orders', 'loyalty_claim_token')) {
                $table->dropUnique(['loyalty_claim_token']);
                $table->dropColumn('loyalty_claim_token');
            }
        });
    }
};
