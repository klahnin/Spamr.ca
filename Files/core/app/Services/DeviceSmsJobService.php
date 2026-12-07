<?php

namespace App\Services;

use App\Models\ComplianceOverride;
use App\Models\ComplianceProfile;
use App\Models\Device;
use App\Models\DeviceSmsJob;
use App\Models\DeviceSmsJobAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class DeviceSmsJobService
{
    /**
     * Internal-only enqueue boundary. There is intentionally no browser/API
     * endpoint that accepts arbitrary phone numbers or messages.
     */
    public function enqueue(
        Device $device,
        array $payload,
        string $consentReference,
        string $idempotencyKey,
        \DateTimeInterface $expiresAt,
        ?\DateTimeInterface $scheduledAt = null,
        ?int $campaignId = null,
    ): DeviceSmsJob {
        if (!config('sms_jobs.enabled')) {
            throw new LogicException('SMS jobs are not enabled.');
        }

        if (!$this->hasComplianceApproval($device->user_id)) {
            throw new LogicException('The account is not approved for SMS jobs.');
        }

        $destination = trim((string) ($payload['destination'] ?? ''));
        $message = trim((string) ($payload['message'] ?? ''));
        $trackingUrl = $payload['tracking_url'] ?? null;
        if ($destination === '' || $message === '' || trim($consentReference) === '') {
            throw new LogicException('A destination, message and consent reference are required.');
        }
        if ($trackingUrl !== null && (!is_string($trackingUrl) || !filter_var($trackingUrl, FILTER_VALIDATE_URL))) {
            throw new LogicException('Tracking URL must be a server-generated absolute URL.');
        }

        return DB::transaction(function () use ($device, $payload, $consentReference, $idempotencyKey, $expiresAt, $scheduledAt, $campaignId) {
            $job = DeviceSmsJob::firstOrCreate(
                ['device_id' => $device->id, 'idempotency_key' => $idempotencyKey],
                [
                    'id' => (string) Str::uuid(),
                    'user_id' => $device->user_id,
                    'campaign_id' => $campaignId,
                    'encrypted_payload' => $payload,
                    'consent_reference' => $consentReference,
                    'status' => DeviceSmsJob::STATUS_QUEUED,
                    'scheduled_at' => $scheduledAt,
                    'expires_at' => $expiresAt,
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
            'device_sms_job_id' => $job->id,
            'user_id' => $job->user_id,
            'device_id' => $job->device_id,
            'personal_access_token_id' => request()?->attributes->get('authenticated_personal_access_token')?->id,
            'event' => $event,
            'metadata' => $metadata,
        ]);
    }

    private function hasComplianceApproval(int $userId): bool
    {
        return ComplianceProfile::where('user_id', $userId)->exists()
            || ComplianceOverride::where('user_id', $userId)->exists();
    }
}
