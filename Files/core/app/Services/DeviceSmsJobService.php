<?php

namespace App\Services;

use App\Models\ComplianceOverride;
use App\Models\ComplianceProfile;
use App\Models\Device;
use App\Models\DeviceSmsJob;
use App\Models\DeviceSmsJobAudit;
use App\Models\SmsSuppression;
use Illuminate\Support\Facades\DB;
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
    ): DeviceSmsJob {
        if (!config('sms_jobs.enabled')) {
            throw new LogicException('SMS jobs are not enabled.');
        }
        if (!$this->hasComplianceApproval($device->user_id)) {
            throw new LogicException('The account is not approved for SMS jobs.');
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
        if ($trackingUrl !== null && (!is_string($trackingUrl) || !filter_var($trackingUrl, FILTER_VALIDATE_URL))) {
            throw new LogicException('Tracking URL must be a server-generated absolute URL.');
        }

        return DB::transaction(function () use ($device, $payload, $consentReference, $idempotencyKey, $expiresAt, $scheduledAt, $campaignId) {
            $job = DeviceSmsJob::firstOrCreate(
                ['device_id' => $device->id, 'idempotency_key' => $idempotencyKey],
                [
                    'id' => (string) Str::uuid(), 'user_id' => $device->user_id, 'campaign_id' => $campaignId,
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
}
