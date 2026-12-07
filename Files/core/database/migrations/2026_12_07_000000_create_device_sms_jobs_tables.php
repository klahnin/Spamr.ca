<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('device_sms_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('campaign_id')->nullable()->index();
            // Encrypted JSON: destination, message and server-generated opaque tracking URL.
            $table->longText('encrypted_payload');
            $table->string('consent_reference', 160);
            $table->string('idempotency_key', 100);
            $table->string('status', 24)->default('queued')->index();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->string('lease_token_hash', 64)->nullable();
            $table->timestamp('lease_expires_at')->nullable()->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'idempotency_key']);
            $table->index(['device_id', 'status', 'scheduled_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('device_sms_job_audits', function (Blueprint $table) {
            $table->id();
            $table->uuid('device_sms_job_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
            $table->string('event', 64);
            // No recipient, message body, token, tracking URL or SIM detail is retained in audit metadata.
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['device_sms_job_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_sms_job_audits');
        Schema::dropIfExists('device_sms_jobs');
    }
};
