<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Google OAuth fields on clients
        Schema::table('clients', function (Blueprint $table) {
            if (!Schema::hasColumn('clients', 'google_id')) {
                $table->string('google_id', 120)->nullable()->unique()->after('email');
            }
            if (!Schema::hasColumn('clients', 'avatar')) {
                $table->string('avatar', 500)->nullable()->after('google_id');
            }
            $table->string('whatsapp')->nullable()->change();
        });

        // 2. Allow multiple KiriminAja shipping status notifications per order in store_notifications
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            // Drop foreign key first if MySQL uses the unique index for the FK
            Schema::table('store_notifications', function (Blueprint $table) {
                $table->index('order_id', 'store_notifications_order_id_idx');
            });
            try {
                Schema::table('store_notifications', function (Blueprint $table) {
                    $table->dropUnique('store_notifications_order_id_type_unique');
                });
            } catch (\Throwable $e) {
                // Index may already be dropped
            }
            Schema::table('store_notifications', function (Blueprint $table) {
                $table->string('type', 30)->change();
                $table->string('event', 60)->change();
            });
        } else {
            try {
                Schema::table('store_notifications', function (Blueprint $table) {
                    $table->dropUnique('store_notifications_order_id_type_unique');
                });
            } catch (\Throwable $e) {
            }
            Schema::table('store_notifications', function (Blueprint $table) {
                $table->string('type', 30)->change();
                $table->string('event', 60)->change();
            });
        }

        // 3. Customer notifications table (for Web Storefront push + realtime toast/bell feed)
        if (!Schema::hasTable('customer_notifications')) {
            Schema::create('customer_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
                $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
                $table->string('external_ref', 140)->nullable();
                $table->string('type', 30)->default('shipping');
                $table->string('event', 60);
                $table->string('title');
                $table->text('body');
                $table->json('data')->nullable();
                $table->string('push_status', 30)->default('pending');
                $table->text('push_response')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->unique(['client_id', 'external_ref'], 'customer_notifications_client_external_ref_unique');
                $table->index(['client_id', 'id']);
                $table->index(['client_id', 'read_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notifications');

        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'avatar')) {
                $table->dropColumn('avatar');
            }
            if (Schema::hasColumn('clients', 'google_id')) {
                $table->dropUnique(['google_id']);
                $table->dropColumn('google_id');
            }
        });
    }
};
