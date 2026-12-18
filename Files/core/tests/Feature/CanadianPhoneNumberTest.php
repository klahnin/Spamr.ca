<?php

namespace Tests\Feature;

use App\Services\CanadianPhoneNumber;
use Tests\TestCase;

class CanadianPhoneNumberTest extends TestCase
{
    public function test_it_canonicalizes_supported_canadian_formats(): void
    {
        $numbers = app(CanadianPhoneNumber::class);

        $this->assertSame('4165550123', $numbers->normalize('+1', '+1 (416) 555-0123'));
        $this->assertSame('5145550123', $numbers->normalize('1', '1-514-555-0123'));
        $this->assertSame('6045550123', $numbers->normalize(null, '604 555 0123'));
        $this->assertSame('14165550123', $numbers->toDialable('+1', '(416) 555-0123'));
    }

    public function test_it_rejects_non_canadian_or_invalid_north_american_numbers(): void
    {
        $numbers = app(CanadianPhoneNumber::class);

        // US and Caribbean NANP numbers must not be accepted merely because
        // they use country calling code 1.
        $this->assertNull($numbers->normalize('+1', '212-555-0123'));
        $this->assertNull($numbers->normalize('+1', '876-555-0123'));
        $this->assertNull($numbers->normalize('+44', '20 7946 0958'));
        $this->assertNull($numbers->normalize('+1', '416-155-0123'));
    }
}
