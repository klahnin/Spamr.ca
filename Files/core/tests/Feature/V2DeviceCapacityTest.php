<?php

namespace Tests\Feature;

use App\Constants\Status;
use App\Http\Controllers\Api\V2\DevicePairingController;
use App\Models\Device;
use App\Models\DevicePairingToken;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class V2DeviceCapacityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('device_limit');
            $table->tinyInteger('status')->default(Status::ENABLE);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('password')->nullable();
            $table->integer('plan_id')->default(0);
            $table->integer('available_device_limit')->default(0);
            $table->timestamp('plan_expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->uuid('installation_id')->unique();
            $table->tinyInteger('status')->default(Status::ENABLE);
            $table->timestamps();
        });
        Schema::create('device_pairing_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash')->nullable();
            $table->string('manual_code_hash')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->uuid('device_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_klahnin_account_has_valid_free_plan_capacity_and_ignores_inactive_or_foreign_records(): void
    {
        $user = $this->userWithPlan('klahnin751@gmail.com', Status::UNLIMITED);
        $this->device($user, Status::DISABLE);
        $other = $this->userWithPlan('other@example.test', 1);
        $this->device($other, Status::ENABLE);

        $this->assertSame(Status::UNLIMITED, $user->syncAvailableDeviceLimit());
        $this->assertTrue($user->hasAvailableV2DeviceCapacity());
        $this->assertSame(0, $user->activeV2DeviceCount());
    }

    public function test_revoked_and_removed_devices_do_not_consume_a_limited_plan_slot(): void
    {
        $user = $this->userWithPlan('limited@example.test', 2);
        $active = $this->device($user, Status::ENABLE);
        $this->device($user, Status::DISABLE);
        $this->device($user, Status::ENABLE, false);

        $this->assertSame(1, $user->syncAvailableDeviceLimit());
        $active->delete();
        $this->assertSame(2, $user->fresh()->syncAvailableDeviceLimit());
    }

    public function test_genuine_limited_plan_rejection_remains_a_422_without_cross_user_leakage(): void
    {
        $user = $this->userWithPlan('limited@example.test', 1);
        $this->device($user, Status::ENABLE);
        $other = $this->userWithPlan('other@example.test', 20);
        $this->device($other, Status::ENABLE);

        $response = $this->pair($user, 'SPMR-CAPACITY-TEST');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('You have reached your device limit.', $response->getData(true)['message']);
        $this->assertSame(0, $user->fresh()->available_device_limit);
    }

    private function userWithPlan(string $email, int $deviceLimit): User
    {
        $plan = new Plan();
        $plan->forceFill(['name' => 'Test plan', 'device_limit' => $deviceLimit])->save();

        $user = new User();
        $user->forceFill([
            'email' => $email,
            'plan_id' => $plan->id,
            'available_device_limit' => 0,
            'plan_expires_at' => now()->addDay(),
        ])->save();

        return $user;
    }

    private function device(User $user, int $status, bool $withValidToken = true): Device
    {
        $device = new Device();
        $device->forceFill([
            'user_id' => $user->id,
            'installation_id' => (string) Str::uuid(),
            'status' => $status,
        ])->save();

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'device:' . $device->installation_id,
            'token' => hash('sha256', (string) Str::uuid()),
            'abilities' => json_encode(['device:profile:write']),
            'device_id' => $device->installation_id,
            'expires_at' => $withValidToken ? now()->addDay() : now()->subMinute(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $device;
    }

    private function pair(User $user, string $code)
    {
        DevicePairingToken::create([
            'user_id' => $user->id,
            'manual_code_hash' => hash('sha256', preg_replace('/[^A-Za-z0-9]/', '', $code)),
            'expires_at' => now()->addMinutes(10),
        ]);

        $request = Request::create('/api/v2/devices/pair', 'POST', [
            'pairing_code' => $code,
            'installation_id' => (string) Str::uuid(),
        ]);
        $request->setUserResolver(fn () => $user);

        return app(DevicePairingController::class)->store($request);
    }
}
