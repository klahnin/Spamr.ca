<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceSmsJobAudit extends Model
{
    protected $fillable = [
        'device_sms_job_id', 'user_id', 'device_id',
        'personal_access_token_id', 'event', 'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function job() { return $this->belongsTo(DeviceSmsJob::class, 'device_sms_job_id'); }
}
