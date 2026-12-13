<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('funnels', function (Blueprint $table) {
            $table->string('tracking_mode', 20)->default('branded')->index()->after('goal_type');
        });
        DB::statement('ALTER TABLE funnels MODIFY funnel_domain_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        Schema::table('funnels', function (Blueprint $table) {
            $table->dropIndex(['tracking_mode']);
            $table->dropColumn('tracking_mode');
        });
    }
};
