<?php

namespace App\Services;

/**
 * Canonical Canadian NANP phone-number handling for customer-supplied data.
 *
 * Contacts are stored as dial code `1` plus a 10-digit national number. The
 * allow-list is based on the Canadian Numbering Administrator's current NPA
 * data (refreshed 2026-12-17).
 */
final class CanadianPhoneNumber
{
    private const AREA_CODES = [
        '204', '226', '236', '249', '250', '257', '263', '273', '289', '306',
        '343', '354', '365', '367', '368', '382', '403', '416', '418', '428',
        '431', '437', '438', '450', '468', '474', '506', '514', '519', '548',
        '568', '579', '581', '584', '587', '604', '613', '639', '647', '672',
        '683', '705', '709', '742', '753', '778', '780', '782', '807', '819',
        '825', '851', '867', '873', '879', '902', '905', '942',
    ];

    /**
     * Returns the Canadian 10-digit national number, or null when the input
     * is not a valid Canadian NANP number. A leading +1 or 1 is discarded.
     */
    public function normalize(?string $dialCode, ?string $mobile): ?string
    {
        $dialDigits = preg_replace('/\D+/', '', (string) $dialCode) ?? '';
        if ($dialDigits !== '' && $dialDigits !== '1') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $mobile) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        if (!preg_match('/^[2-9]\d{2}[2-9]\d{6}$/', $digits)) {
            return null;
        }

        return in_array(substr($digits, 0, 3), self::AREA_CODES, true)
            ? $digits
            : null;
    }

    public function toDialable(?string $dialCode, ?string $mobile): ?string
    {
        $number = $this->normalize($dialCode, $mobile);

        return $number === null ? null : '1' . $number;
    }
}
