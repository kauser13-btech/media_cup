<?php

namespace Tests\Unit;

use App\Services\Auth\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_matches_rfc6238_reference_vector(): void
    {
        // RFC 6238 test secret "12345678901234567890" (base32: GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ), T=59 → 94287082 (8 digits) → 287082 (6 digits)
        $totp = new Totp;
        $this->assertSame('287082', $totp->code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
    }

    public function test_verifies_current_code_and_rejects_wrong_code(): void
    {
        $totp = new Totp;
        $secret = $totp->generateSecret();
        $this->assertTrue($totp->verify($secret, $totp->code($secret)));
        $this->assertFalse($totp->verify($secret, '000000') && $totp->code($secret) !== '000000');
        $this->assertFalse($totp->verify($secret, 'abcdef'));
    }
}
