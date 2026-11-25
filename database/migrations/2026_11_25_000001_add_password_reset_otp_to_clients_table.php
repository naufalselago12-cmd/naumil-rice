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
        Schema::table('clients', function (Blueprint $table) {
            if (!Schema::hasColumn('clients', 'password_reset_otp')) {
                $table->string('password_reset_otp')->nullable()->after('activation_token');
            }
            if (!Schema::hasColumn('clients', 'password_reset_otp_expires_at')) {
                $table->dateTime('password_reset_otp_expires_at')->nullable()->after('password_reset_otp');
            }
            if (!Schema::hasColumn('clients', 'password_reset_otp_attempts')) {
                $table->unsignedTinyInteger('password_reset_otp_attempts')->default(0)->after('password_reset_otp_expires_at');
            }
            if (!Schema::hasColumn('clients', 'password_reset_token')) {
                $table->string('password_reset_token', 64)->nullable()->index()->after('password_reset_otp_attempts');
            }
            if (!Schema::hasColumn('clients', 'password_reset_token_expires_at')) {
                $table->dateTime('password_reset_token_expires_at')->nullable()->after('password_reset_token');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $columns = [
                'password_reset_otp',
                'password_reset_otp_expires_at',
                'password_reset_otp_attempts',
                'password_reset_token',
                'password_reset_token_expires_at',
            ];
            foreach ($columns as $col) {
                if (Schema::hasColumn('clients', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
