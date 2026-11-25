<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Mengizinkan notifikasi toko tanpa relasi order_id (mis. pembayaran QR Static Midtrans)
     * serta menambahkan external_ref unik per cabang untuk idempotensi webhook.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            Schema::table('store_notifications', function (Blueprint $table) {
                $table->dropForeign(['order_id']);
            });

            Schema::table('store_notifications', function (Blueprint $table) {
                $table->unsignedBigInteger('order_id')->nullable()->change();
                $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();

                if (!Schema::hasColumn('store_notifications', 'external_ref')) {
                    $table->string('external_ref', 120)->nullable()->after('order_id');
                    $table->unique(['store_id', 'external_ref'], 'store_notifications_store_external_ref_unique');
                }
            });
        } else {
            Schema::table('store_notifications', function (Blueprint $table) {
                $table->unsignedBigInteger('order_id')->nullable()->change();

                if (!Schema::hasColumn('store_notifications', 'external_ref')) {
                    $table->string('external_ref', 120)->nullable()->after('order_id');
                    $table->unique(['store_id', 'external_ref'], 'store_notifications_store_external_ref_unique');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_notifications', function (Blueprint $table) {
            if (Schema::hasColumn('store_notifications', 'external_ref')) {
                $table->dropUnique('store_notifications_store_external_ref_unique');
                $table->dropColumn('external_ref');
            }
        });
    }
};
