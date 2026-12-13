<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Lead fields use Laravel's encrypted cast.  Ciphertext is intentionally
     * not JSON, so a JSON-constrained column rejects otherwise valid leads.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE funnel_lead_submissions MODIFY fields LONGTEXT NOT NULL');
    }

    /**
     * This migration is deliberately irreversible: converting encrypted
     * ciphertext back to JSON would corrupt existing lead data.
     */
    public function down(): void
    {
        // Intentionally left unchanged to preserve encrypted lead fields.
    }
};
