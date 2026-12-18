<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DeviceSmsJob extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id', 'device_id', 'campaign_id', 'sms_id', 'encrypted_payload',
        'consent_reference', 'idempotency_key', 'status', 'scheduled_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_payload' => 'encrypted:array',
            'scheduled_at' => 'datetime',
            'expires_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'claimed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function device() { return $this->belongsTo(Device::class); }
    public function sms() { return $this->belongsTo(Sms::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function audits() { return $this->hasMany(DeviceSmsJobAudit::class); }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_FAILED, self::STATUS_EXPIRED, self::STATUS_CANCELLED], true);
    }
}
