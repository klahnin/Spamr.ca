<?php

namespace App\Services;

use App\Constants\Status;
use App\Models\DeviceSmsJob;
use App\Models\Sms;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Bridges an auditable outbound SMS record to exactly one V2 device job. */
class DeviceSmsDispatchService
{
    public function enqueue(Sms $sms): DeviceSmsJob
    {
        return DB::transaction(function () use ($sms) {
            $sms = Sms::with('device')->lockForUpdate()->findOrFail($sms->id);
            $existing = DeviceSmsJob::where('sms_id', $sms->id)->lockForUpdate()->first();
            if ($existing) {
                if (in_array($existing->status, [DeviceSmsJob::STATUS_FAILED, DeviceSmsJob::STATUS_EXPIRED, DeviceSmsJob::STATUS_CANCELLED], true)) {
                    $existing->forceFill([
                        'status' => DeviceSmsJob::STATUS_QUEUED,
                        'outcome' => null,
                        'failure_code' => null,
                        'lease_token_hash' => null,
                        'lease_expires_at' => null,
                        'claimed_at' => null,
                        'completed_at' => null,
                        'expires_at' => now()->addMinutes(config('sms_jobs.max_expiry_minutes')),
                    ])->save();
                    app(DeviceSmsJobService::class)->audit($existing, 'sms_job.requeued', ['source' => 'owner']);
                }
                $sms->forceFill(['status' => Status::SMS_PROCESSING, 'et' => Status::NO])->save();
                return $existing;
            }

            $device = $sms->device;
            if (!$device || !$device->installation_id || (int) $device->status !== Status::ENABLE) {
                throw new LogicException('The assigned V2 Android device is not available.');
            }
            if ((int) $device->user_id !== (int) $sms->user_id) {
                throw new LogicException('The assigned device does not belong to this account.');
            }

            $nationalNumber = app(CanadianPhoneNumber::class)->normalize('1', $sms->mobile_number);
            if ($nationalNumber === null) {
                throw new LogicException('The SMS recipient is not a valid Canadian number.');
            }

            $job = app(DeviceSmsJobService::class)->enqueue(
                $device,
                ['destination' => '+1'.$nationalNumber, 'recipient_country' => 'CA', 'message' => $sms->message],
                'sms:'.$sms->id,
                'sms:'.$sms->id,
                now()->addMinutes(config('sms_jobs.max_expiry_minutes')),
                null,
                $sms->campaign_id,
                $sms->id,
            );

            $sms->forceFill(['status' => Status::SMS_PROCESSING, 'et' => Status::NO])->save();
            return $job;
        });
    }

    /** Queue due SMS rows for paired V2 installations; legacy devices remain on their existing path. */
    public function dispatchDue(int $limit = 15): int
    {
        $queuedSmsIds = DeviceSmsJob::whereNotNull('sms_id')->pluck('sms_id');
        $sms = Sms::query()
            ->whereIn('status', [Status::SMS_INITIAL, Status::SMS_SCHEDULED])
            ->where('schedule', '<=', now())
            ->whereNotIn('id', $queuedSmsIds)
            ->whereHas('device', fn ($query) => $query->whereNotNull('installation_id')->where('status', Status::ENABLE))
            ->orderBy('schedule')->limit($limit)->get();

        $count = 0;
        foreach ($sms as $record) {
            try {
                $this->enqueue($record);
                $count++;
            } catch (LogicException $exception) {
                $record->forceFill(['status' => Status::SMS_FAILED, 'et' => Status::NO])->save();
            }
        }
        return $count;
    }

    public function cancel(Sms $sms): void
    {
        DB::transaction(function () use ($sms) {
            $sms = Sms::lockForUpdate()->findOrFail($sms->id);
            $job = DeviceSmsJob::where('sms_id', $sms->id)->lockForUpdate()->first();
            if ($job && !$job->isTerminal() && $job->status === DeviceSmsJob::STATUS_QUEUED) {
                $job->forceFill(['status' => DeviceSmsJob::STATUS_CANCELLED, 'outcome' => 'cancelled', 'completed_at' => now()])->save();
                app(DeviceSmsJobService::class)->audit($job, 'sms_job.cancelled', ['source' => 'owner']);
            }
            $sms->forceFill(['status' => Status::SMS_CANCELLED, 'et' => Status::NO])->save();
        });
    }
}
