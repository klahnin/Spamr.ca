<?php

return [
    /*
     * Default-off feature gate. Production remains unable to issue/claim SMS
     * jobs until rollout approval deliberately enables it.
     */
    'enabled' => (bool) env('SMS_JOBS_ENABLED', false),
    'claim_lease_seconds' => max(30, (int) env('SMS_JOB_CLAIM_LEASE_SECONDS', 120)),
    'max_attempts' => max(1, (int) env('SMS_JOB_MAX_ATTEMPTS', 3)),
    'device_claims_per_minute' => max(1, (int) env('SMS_JOB_DEVICE_CLAIMS_PER_MINUTE', 12)),
    'device_acknowledgements_per_minute' => max(1, (int) env('SMS_JOB_DEVICE_ACKS_PER_MINUTE', 60)),
    'owner_claims_per_minute' => max(1, (int) env('SMS_JOB_OWNER_CLAIMS_PER_MINUTE', 30)),
    'owner_acknowledgements_per_minute' => max(1, (int) env('SMS_JOB_OWNER_ACKS_PER_MINUTE', 120)),
    'device_jobs_per_day' => max(1, (int) env('SMS_JOB_DEVICE_DAILY_CAP', 500)),
    'owner_jobs_per_day' => max(1, (int) env('SMS_JOB_OWNER_DAILY_CAP', 5000)),
    'recipient_jobs_per_day' => max(1, (int) env('SMS_JOB_RECIPIENT_DAILY_CAP', 3)),
    'max_expiry_minutes' => max(1, (int) env('SMS_JOB_MAX_EXPIRY_MINUTES', 10)),
    // Comma-separated ISO-3166 alpha-2 country codes. Evaluate at enqueue time,
    // server-side, using trusted campaign/recipient data.
    'blocked_recipient_countries' => array_values(array_filter(array_map(
        static fn ($country) => strtoupper(trim($country)),
        explode(',', (string) env('SMS_JOB_BLOCKED_RECIPIENT_COUNTRIES', ''))
    ))),
];
