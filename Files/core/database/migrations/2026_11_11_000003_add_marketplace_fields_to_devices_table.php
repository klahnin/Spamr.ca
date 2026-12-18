<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'health_score' => fn (Blueprint $table) => $table->decimal('health_score', 5, 2)->default(100.00),
            'cooldown_until' => fn (Blueprint $table) => $table->timestamp('cooldown_until')->nullable(),
            'otp_success_count' => fn (Blueprint $table) => $table->integer('otp_success_count')->default(0),
            'otp_failure_count' => fn (Blueprint $table) => $table->integer('otp_failure_count')->default(0),
            'delivery_success_count' => fn (Blueprint $table) => $table->integer('delivery_success_count')->default(0),
            'delivery_failure_count' => fn (Blueprint $table) => $table->integer('delivery_failure_count')->default(0),
            'is_for_rent' => fn (Blueprint $table) => $table->boolean('is_for_rent')->default(false),
            'rental_price_cents' => fn (Blueprint $table) => $table->integer('rental_price_cents')->default(100),
            'rented_by_user_id' => fn (Blueprint $table) => $table->string('rented_by_user_id', 36)->nullable(),
        ];

        foreach ($columns as $column => $addColumn) {
            if (!Schema::hasColumn('devices', $column)) {
                Schema::table('devices', $addColumn);
            }
        }
        if (!Schema::hasIndex('devices', 'devices_is_for_rent_index')) {
            Schema::table('devices', fn (Blueprint $table) => $table->index('is_for_rent'));
        }
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['health_score', 'cooldown_until', 'otp_success_count', 'otp_failure_count', 'delivery_success_count', 'delivery_failure_count', 'is_for_rent', 'rental_price_cents', 'rented_by_user_id']);
        });
    }
};
