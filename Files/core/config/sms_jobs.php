<?php

return [
    /*
     * This remains false until the staged contract has passed review, CI and a
     * production deployment approval. Enabling it grants newly paired devices
     * only the two narrowly scoped job abilities below.
     */
    'enabled' => (bool) env('SMS_JOBS_ENABLED', false),
    'claim_lease_seconds' => max(30, (int) env('SMS_JOB_CLAIM_LEASE_SECONDS', 120)),
    'max_attempts' => max(1, (int) env('SMS_JOB_MAX_ATTEMPTS', 3)),
    'device_claims_per_minute' => max(1, (int) env('SMS_JOB_DEVICE_CLAIMS_PER_MINUTE', 12)),
    'device_acknowledgements_per_minute' => max(1, (int) env('SMS_JOB_DEVICE_ACKS_PER_MINUTE', 60)),
];
