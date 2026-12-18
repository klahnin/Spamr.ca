<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Constants\Status;
use App\Models\ComplianceOverride;
use App\Models\ComplianceProfile;
use App\Models\Device;
use App\Models\DeviceSmsJob;
use App\Models\Sms;
use App\Services\DeviceSmsJobService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class DeviceSmsJobController extends Controller
{
    public function claim(Request $request)
    {
        /** @var Device $device */
        $device = $request->attributes->get('authenticated_device');
        if ($blocked = $this->availabilityResponse($device)) {
            return $blocked;
        }

        $rateKey = 'sms-job-claim:' . $device->id;
        $ownerRateKey = 'sms-job-claim-owner:' . $device->user_id;
        if (RateLimiter::tooManyAttempts($rateKey, config('sms_jobs.device_claims_per_minute')) || RateLimiter::tooManyAttempts($ownerRateKey, config('sms_jobs.owner_claims_per_minute'))) {
            return $this->rateLimited($rateKey);
        }
        RateLimiter::hit($rateKey, 60);
        RateLimiter::hit($ownerRateKey, 60);

        $leaseToken = Str::random(64);
        $job = DB::transaction(function () use ($device, $leaseToken) {
            DeviceSmsJob::query()
                ->where('device_id', $device->id)
                ->where('status', DeviceSmsJob::STATUS_CLAIMED)
                ->where('lease_expires_at', '<=', now())
                ->where('attempt_count', '>=', config('sms_jobs.max_attempts'))
                ->update([
                    'status' => DeviceSmsJob::STATUS_FAILED,
                    'outcome' => 'lease_exhausted',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            DeviceSmsJob::query()
                ->where('device_id', $device->id)->where('status', DeviceSmsJob::STATUS_CLAIMED)
                ->where('lease_expires_at', '<=', now())->where('attempt_count', '<', config('sms_jobs.max_attempts'))
                ->where('expires_at', '>', now())
                ->update(['status' => DeviceSmsJob::STATUS_QUEUED, 'lease_token_hash' => null, 'lease_expires_at' => null, 'claimed_at' => null, 'updated_at' => now()]);

            DeviceSmsJob::query()
                ->where('device_id', $device->id)
                ->whereIn('status', [DeviceSmsJob::STATUS_QUEUED, DeviceSmsJob::STATUS_CLAIMED])
                ->where('expires_at', '<=', now())
                ->update(['status' => DeviceSmsJob::STATUS_EXPIRED, 'updated_at' => now()]);

            $candidates = DeviceSmsJob::query()
                ->where('device_id', $device->id)
                ->where('status', DeviceSmsJob::STATUS_QUEUED)
                ->where('expires_at', '>', now())
                ->where('attempt_count', '<', config('sms_jobs.max_attempts'))
                ->where(function ($query) {
                    $query->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now());
                })
                ->orderBy('created_at')
                ->lockForUpdate()
                ->get();

            $job = $candidates->first(function (DeviceSmsJob $candidate) {
                if (app(DeviceSmsJobService::class)->isSuppressed($candidate)) {
                    $candidate->forceFill(['status' => DeviceSmsJob::STATUS_CANCELLED, 'outcome' => 'suppressed', 'completed_at' => now()])->save();
                    app(DeviceSmsJobService::class)->audit($candidate, 'sms_job.cancelled_suppressed', []);
                    return false;
                }
                return true;
            });

            if (!$job) {
                return null;
            }

            $job->forceFill([
                'status' => DeviceSmsJob::STATUS_CLAIMED,
                'attempt_count' => $job->attempt_count + 1,
                'lease_token_hash' => hash('sha256', $leaseToken),
                'lease_expires_at' => now()->addSeconds(config('sms_jobs.claim_lease_seconds')),
                'claimed_at' => now(),
            ])->save();

            app(DeviceSmsJobService::class)->audit($job, 'sms_job.claimed', [
                'attempt' => $job->attempt_count,
            ]);

            return $job;
        });

        if (!$job) {
            return response()->json(['data' => null], 204);
        }

        // The payload is only ever decrypted after exact installation-scoped
        // authorization, a lease and compliance gate have succeeded.
        return response()->json([
            'data' => [
                'job_id' => $job->id,
                'idempotency_key' => $job->idempotency_key,
                'lease_token' => $leaseToken,
                'lease_expires_at' => $job->lease_expires_at->toISOString(),
                'payload' => Arr::only($job->encrypted_payload, ['destination', 'message', 'tracking_url']),
            ],
        ]);
    }

    public function acknowledge(Request $request, string $installationId, string $jobId)
    {
        /** @var Device $device */
        $device = $request->attributes->get('authenticated_device');
        if ($blocked = $this->availabilityResponse($device)) {
            return $blocked;
        }

        $rateKey = 'sms-job-ack:' . $device->id;
        $ownerRateKey = 'sms-job-ack-owner:' . $device->user_id;
        if (RateLimiter::tooManyAttempts($rateKey, config('sms_jobs.device_acknowledgements_per_minute')) || RateLimiter::tooManyAttempts($ownerRateKey, config('sms_jobs.owner_acknowledgements_per_minute'))) {
            return $this->rateLimited($rateKey);
        }
        RateLimiter::hit($rateKey, 60);
        RateLimiter::hit($ownerRateKey, 60);

        $validator = Validator::make($request->all(), [
            'lease_token' => ['required', 'string', 'size:64'],
            'outcome' => ['required', 'in:sent,failed,cancelled'],
            'failure_code' => ['nullable', 'string', 'max:80'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false, 'code' => 422,
                'message' => 'The job acknowledgement is invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $result = DB::transaction(function () use ($device, $jobId, $validator) {
            $job = DeviceSmsJob::query()
                ->whereKey($jobId)
                ->where('device_id', $device->id)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                return ['response' => response()->json([
                    'success' => false, 'code' => 404, 'message' => 'SMS job not found.',
                ], 404)];
            }

            if ($job->isTerminal()) {
                return ['response' => response()->json([
                    'success' => true, 'data' => ['job_id' => $job->id, 'status' => $job->status],
                ])];
            }

            $leaseMatches = $job->lease_token_hash
                && hash_equals($job->lease_token_hash, hash('sha256', $validator->validated()['lease_token']));
            if ($job->status !== DeviceSmsJob::STATUS_CLAIMED || !$leaseMatches || !$job->lease_expires_at?->isFuture()) {
                return ['response' => response()->json([
                    'success' => false, 'code' => 409,
                    'message' => 'The SMS job lease is no longer valid.',
                ], 409)];
            }

            $outcome = $validator->validated()['outcome'];
            $job->forceFill([
                'status' => match ($outcome) { 'sent' => DeviceSmsJob::STATUS_SENT, 'cancelled' => DeviceSmsJob::STATUS_CANCELLED, default => DeviceSmsJob::STATUS_FAILED },
                'outcome' => $outcome,
                'failure_code' => $outcome === 'failed' ? ($validator->validated()['failure_code'] ?? 'unspecified') : null,
                'completed_at' => now(),
                'lease_token_hash' => null,
                'lease_expires_at' => null,
            ])->save();

            if ($job->sms_id) {
                Sms::whereKey($job->sms_id)->update([
                    'status' => match ($outcome) {
                        'sent' => Status::SMS_DELIVERED,
                        'cancelled' => Status::SMS_CANCELLED,
                        default => Status::SMS_FAILED,
                    },
                    'et' => Status::NO,
                    'updated_at' => now(),
                ]);
            }

            app(DeviceSmsJobService::class)->audit($job, 'sms_job.' . $outcome, [
                'attempt' => $job->attempt_count,
                'failure_code' => $job->failure_code,
            ]);

            return ['response' => response()->json([
                'success' => true,
                'data' => ['job_id' => $job->id, 'status' => $job->status],
            ])];
        });

        return $result['response'];
    }

    private function availabilityResponse(Device $device): ?\Illuminate\Http\JsonResponse
    {
        if (!config('sms_jobs.enabled')) {
            return response()->json([
                'success' => false, 'code' => 503,
                'message' => 'SMS jobs are not enabled for this environment.',
            ], 503);
        }
        if ((int) $device->status !== Status::ENABLE) {
            return response()->json(['success' => false, 'code' => 403, 'message' => 'This device is not active.'], 403);
        }

        $approved = ComplianceProfile::where('user_id', $device->user_id)->exists()
            || ComplianceOverride::where('user_id', $device->user_id)->exists();
        if (!$approved) {
            return response()->json([
                'success' => false, 'code' => 403,
                'message' => 'This account is not approved for SMS jobs.',
            ], 403);
        }

        return null;
    }

    private function rateLimited(string $key): \Illuminate\Http\JsonResponse
    {
        $seconds = max(1, RateLimiter::availableIn($key));
        return response()->json([
            'success' => false, 'code' => 429,
            'message' => 'Too many requests. Please retry after the indicated delay.',
        ], 429, ['Retry-After' => (string) $seconds]);
    }
}
