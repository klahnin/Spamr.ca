<?php

namespace Tests\Feature;

use App\Models\ComplianceProfile;
use App\Models\Device;
use App\Models\DeviceSmsJob;
use App\Models\Sms;
use App\Models\User;
use App\Services\DeviceSmsDispatchService;
use App\Services\DeviceSmsJobService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceSmsJobContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['sms_jobs.enabled' => true, 'sms_jobs.claim_lease_seconds' => 60]);
        Schema::create('general_settings', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('maintenance_mode')->default(0);
            $table->timestamps();
        });
        DB::table('general_settings')->insert(['maintenance_mode' => 0]);

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id'); $table->string('username')->unique(); $table->string('email')->unique();
            $table->string('password'); $table->timestamps();
        });
        Schema::create('devices', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('user_id'); $table->uuid('installation_id')->unique();
            $table->tinyInteger('status')->default(1); $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64)->unique();
            $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable(); $table->string('device_id')->nullable(); $table->timestamps();
        });
        Schema::create('compliance_profiles', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('user_id')->unique(); $table->timestamps();
        });
        Schema::create('compliance_overrides', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('user_id')->unique(); $table->timestamps();
        });
        Schema::create('sms_suppressions', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('user_id')->nullable(); $table->string('recipient_hash', 64)->unique();
            $table->string('reason', 40); $table->timestamp('suppressed_at'); $table->timestamps();
        });
        Schema::create('device_sms_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->unsignedInteger('user_id'); $table->unsignedBigInteger('device_id');
            $table->unsignedBigInteger('campaign_id')->nullable(); $table->unsignedBigInteger('sms_id')->nullable()->unique(); $table->longText('encrypted_payload');
            $table->string('consent_reference', 160); $table->string('idempotency_key', 100);
            $table->string('status', 24)->default('queued'); $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->string('lease_token_hash', 64)->nullable(); $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('scheduled_at')->nullable(); $table->timestamp('expires_at'); $table->timestamp('claimed_at')->nullable();
            $table->timestamp('completed_at')->nullable(); $table->string('outcome', 32)->nullable();
            $table->string('failure_code', 80)->nullable(); $table->timestamps(); $table->unique(['device_id', 'idempotency_key']);
        });
        Schema::create('device_sms_job_audits', function (Blueprint $table) {
            $table->id(); $table->uuid('device_sms_job_id'); $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('device_id'); $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->string('event', 64); $table->json('metadata')->nullable(); $table->timestamps();
        });
        Schema::create('sms', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('user_id'); $table->unsignedBigInteger('device_id');
            $table->unsignedBigInteger('campaign_id')->nullable(); $table->string('mobile_number'); $table->text('message');
            $table->dateTime('schedule'); $table->tinyInteger('status')->default(0); $table->tinyInteger('et')->default(0); $table->timestamps();
        });
    }

    public function test_only_the_exact_installation_can_claim_and_ack_its_job(): void
    {
        [$user, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $other = $this->makeDevice($user, 'bc7aeec7-83ca-47d5-9a31-d29ba4ef8fa0');
        $job = $this->enqueue($device, 'sms-1');

        $this->withToken($token)->postJson('/api/v2/devices/'.$other->installation_id.'/sms-jobs/claim')->assertForbidden();

        $claim = $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')
            ->assertOk()->json('data');
        $this->assertSame($job->id, $claim['job_id']);
        $this->assertArrayNotHasKey('consent_reference', $claim['payload']);

        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/'.$job->id.'/ack', [
            'lease_token' => $claim['lease_token'], 'outcome' => 'sent',
        ])->assertOk()->assertJsonPath('data.status', 'sent');

        $this->assertDatabaseHas('device_sms_job_audits', ['device_sms_job_id' => $job->id, 'event' => 'sms_job.sent']);
    }

    public function test_claim_is_idempotent_by_lease_and_expired_lease_cannot_acknowledge(): void
    {
        [, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $job = $this->enqueue($device, 'sms-2');
        $claim = $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->json('data');

        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertNoContent();

        $job->forceFill(['lease_expires_at' => now()->subSecond()])->save();
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/'.$job->id.'/ack', [
            'lease_token' => $claim['lease_token'], 'outcome' => 'sent',
        ])->assertStatus(409);
    }

    public function test_jobs_are_disabled_by_default_and_require_compliance(): void
    {
        [$user, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        config(['sms_jobs.enabled' => false]);
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')
            ->assertStatus(503)->assertJsonPath('message', 'SMS jobs are not enabled for this environment.');

        config(['sms_jobs.enabled' => true]);
        ComplianceProfile::where('user_id', $user->id)->delete();
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')
            ->assertForbidden()->assertJsonPath('message', 'This account is not approved for SMS jobs.');
    }

    public function test_disabled_device_and_missing_ability_are_rejected(): void
    {
        [$user, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $device->forceFill(['status' => 0])->save();
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertForbidden();

        $device->forceFill(['status' => 1])->save();
        $missingAbility = $user->createToken('profile-only', ['device:profile:write']);
        $missingAbility->accessToken->forceFill(['device_id' => $device->installation_id])->save();
        $this->withToken($missingAbility->plainTextToken)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertForbidden();
    }

    public function test_suppression_cancels_queued_job_and_blocks_claim(): void
    {
        [, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $job = $this->enqueue($device, 'sms-suppressed');
        app(DeviceSmsJobService::class)->suppress('+15555550123', 'stop');

        $this->assertDatabaseHas('device_sms_jobs', ['id' => $job->id, 'status' => DeviceSmsJob::STATUS_CANCELLED]);
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertNoContent();
        $this->assertDatabaseHas('device_sms_job_audits', ['device_sms_job_id' => $job->id, 'event' => 'sms_job.cancelled_suppressed']);
    }

    public function test_exhausted_expired_lease_is_failed_instead_of_requeued(): void
    {
        config(['sms_jobs.max_attempts' => 1]);
        [, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $job = $this->enqueue($device, 'sms-exhausted');
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertOk();
        $job->refresh()->forceFill(['lease_expires_at' => now()->subSecond()])->save();

        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')->assertNoContent();
        $this->assertDatabaseHas('device_sms_jobs', ['id' => $job->id, 'status' => DeviceSmsJob::STATUS_FAILED, 'outcome' => 'lease_exhausted']);
    }

    public function test_v2_acknowledgement_updates_its_linked_sms_history_row(): void
    {
        [$user, $device, $token] = $this->deviceWithToken('a0f41e44-952a-4bfe-92ac-4cf0bd07270c');
        $sms = Sms::create([
            'user_id' => $user->id, 'device_id' => $device->id, 'mobile_number' => '14165550123',
            'message' => 'Approved message', 'schedule' => now(), 'status' => 0, 'et' => 0,
        ]);

        $job = app(DeviceSmsDispatchService::class)->enqueue($sms);
        $this->assertSame($sms->id, $job->sms_id);
        $this->assertDatabaseHas('sms', ['id' => $sms->id, 'status' => 4]);

        $claim = $this->withToken($token)
            ->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/claim')
            ->assertOk()->json('data');
        $this->withToken($token)->postJson('/api/v2/devices/'.$device->installation_id.'/sms-jobs/'.$job->id.'/ack', [
            'lease_token' => $claim['lease_token'], 'outcome' => 'sent',
        ])->assertOk();

        $this->assertDatabaseHas('sms', ['id' => $sms->id, 'status' => 1]);
    }

    private function deviceWithToken(string $installationId): array
    {
        $user = new User();
        $user->forceFill(['username' => 'u'.random_int(1000, 9999), 'email' => uniqid().'@example.test', 'password' => 'x'])->save();
        ComplianceProfile::create(['user_id' => $user->id]);
        $device = $this->makeDevice($user, $installationId);
        $access = $user->createToken('device', ['device:sms:jobs:read', 'device:sms:jobs:ack'], now()->addDay());
        $access->accessToken->forceFill(['device_id' => $installationId])->save();
        return [$user, $device, $access->plainTextToken];
    }

    private function makeDevice(User $user, string $installationId): Device
    {
        $device = new Device();
        $device->forceFill(['user_id' => $user->id, 'installation_id' => $installationId, 'status' => 1])->save();
        return $device;
    }

    private function enqueue(Device $device, string $key): DeviceSmsJob
    {
        return app(DeviceSmsJobService::class)->enqueue($device, [
            'destination' => '+15555550123', 'recipient_country' => 'US',
            'message' => 'Approved message', 'tracking_url' => 'https://example.test/t/opaque',
        ], 'consent-ref-'.$key, $key, now()->addMinutes(5));
    }
}
