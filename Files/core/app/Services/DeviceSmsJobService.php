<?php

namespace App\Services;

use App\Models\ComplianceOverride;
use App\Models\ComplianceProfile;
use App\Models\Device;
use App\Models\DeviceSmsJob;
use App\Models\DeviceSmsJobAudit;
use App\Models\SmsSuppression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use LogicException;

class DeviceSmsJobService
{
    /**
     * Internal-only enqueue boundary. There is intentionally no endpoint that
     * accepts arbitrary phone numbers/messages from a device or browser client.
     */
    public function enqueue(
        Device $device,
        array $payload,
        string $consentReference,
        string $idempotencyKey,
        \DateTimeInterface $expiresAt,
        ?\DateTimeInterface $scheduledAt = null,
        ?int $campaignId = null,
        ?int $smsId = null,
    ): DeviceSmsJob {
        if (!config('sms_jobs.enabled')) {
            throw new LogicException('SMS jobs are not enabled.');
        }
        if (!$this->hasComplianceApproval($device->user_id)) {
            throw new LogicException('The account is not approved for SMS jobs.');
        }
        if ((int) $device->status !== \App\Constants\Status::ENABLE) {
            throw new LogicException('The device is not active.');
        }

        $destination = $this->normalizeDestination((string) ($payload['destination'] ?? ''));
        $message = trim((string) ($payload['message'] ?? ''));
        $country = strtoupper(trim((string) ($payload['recipient_country'] ?? '')));
        $trackingUrl = $payload['tracking_url'] ?? null;
        if ($destination === '' || $message === '' || !preg_match('/^[A-Z]{2}$/', $country) || trim($consentReference) === '') {
            throw new LogicException('A destination, message, recipient country and consent reference are required.');
        }
        if (in_array($country, config('sms_jobs.blocked_recipient_countries'), true)) {
            throw new LogicException('Recipient country is blocked.');
        }
        if (SmsSuppression::where('recipient_hash', hash('sha256', $destination))->exists()) {
            throw new LogicException('Recipient is suppressed.');
        }
        $expiry = now()->addMinutes(config('sms_jobs.max_expiry_minutes'));
        if ($expiresAt < now()) {
            throw new LogicException('Job expiry must be in the future.');
        }
        $expiresAt = $expiresAt < $expiry ? $expiresAt : $expiry;
        $this->enforceQueueLimits($device, $destination);
        if ($trackingUrl !== null && (!is_string($trackingUrl) || !filter_var($trackingUrl, FILTER_VALIDATE_URL))) {
            throw new LogicException('Tracking URL must be a server-generated absolute URL.');
        }

        return DB::transaction(function () use ($device, $payload, $consentReference, $idempotencyKey, $expiresAt, $scheduledAt, $campaignId, $smsId) {
            $job = DeviceSmsJob::firstOrCreate(
                ['device_id' => $device->id, 'idempotency_key' => $idempotencyKey],
                [
                    'id' => (string) Str::uuid(), 'user_id' => $device->user_id, 'campaign_id' => $campaignId, 'sms_id' => $smsId,
                    'encrypted_payload' => $payload, 'consent_reference' => $consentReference,
                    'status' => DeviceSmsJob::STATUS_QUEUED, 'scheduled_at' => $scheduledAt, 'expires_at' => $expiresAt,
                ],
            );
            if ($job->wasRecentlyCreated) {
                $this->audit($job, 'sms_job.queued', []);
            }
            return $job;
        });
    }

    public function audit(DeviceSmsJob $job, string $event, array $metadata): void
    {
        DeviceSmsJobAudit::create([
            'device_sms_job_id' => $job->id, 'user_id' => $job->user_id, 'device_id' => $job->device_id,
            'personal_access_token_id' => request()?->attributes->get('authenticated_personal_access_token')?->id,
            'event' => $event, 'metadata' => $metadata,
        ]);
    }

    public function suppress(string $destination, string $reason, ?int $userId = null): void
    {
        $destination = $this->normalizeDestination($destination);
        if ($destination === '') {
            throw new LogicException('A valid E.164 destination is required.');
        }

        $hash = hash('sha256', $destination);
        DB::transaction(function () use ($hash, $reason, $userId) {
            SmsSuppression::firstOrCreate(['recipient_hash' => $hash], [
                'user_id' => $userId,
                'reason' => $reason,
                'suppressed_at' => now(),
            ]);

            DeviceSmsJob::query()->where('status', DeviceSmsJob::STATUS_QUEUED)->lockForUpdate()->get()
                ->filter(fn (DeviceSmsJob $job) => hash('sha256', $this->normalizeDestination((string) ($job->encrypted_payload['destination'] ?? ''))) === $hash)
                ->each(function (DeviceSmsJob $job) {
                    $job->forceFill(['status' => DeviceSmsJob::STATUS_CANCELLED, 'outcome' => 'suppressed', 'completed_at' => now()])->save();
                    $this->audit($job, 'sms_job.cancelled_suppressed', []);
                });
        });
    }

    public function isSuppressed(DeviceSmsJob $job): bool
    {
        return SmsSuppression::where('recipient_hash', hash('sha256', $this->normalizeDestination((string) ($job->encrypted_payload['destination'] ?? ''))))->exists();
    }

    private function hasComplianceApproval(int $userId): bool
    {
        return ComplianceProfile::where('user_id', $userId)->exists()
            || ComplianceOverride::where('user_id', $userId)->exists();
    }

    private function normalizeDestination(string $value): string
    {
        $value = preg_replace('/[^0-9+]/', '', $value) ?? '';
        return preg_match('/^\+[1-9][0-9]{7,14}$/', $value) ? $value : '';
    }

    private function enforceQueueLimits(Device $device, string $destination): void
    {
        $keys = [
            'sms-job-day-device:' . $device->id => config('sms_jobs.device_jobs_per_day'),
            'sms-job-day-owner:' . $device->user_id => config('sms_jobs.owner_jobs_per_day'),
            'sms-job-day-recipient:' . hash('sha256', $destination) => config('sms_jobs.recipient_jobs_per_day'),
        ];
        foreach ($keys as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw new LogicException('SMS job queue rate limit exceeded.');
            }
        }
        foreach ($keys as $key => $limit) {
            RateLimiter::hit($key, 86400);
        }
    }
}
