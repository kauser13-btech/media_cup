<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    protected bool $seedBaseData = false;

    public static function validNumbers(): array
    {
        return [
            ['01712345678', '+8801712345678'],
            ['+8801712345678', '+8801712345678'],
            ['8801712345678', '+8801712345678'],
            ['008801912345678', '+8801912345678'],
            ['017-1234-5678', '+8801712345678'],
            [' 01312 345 678 ', '+8801312345678'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_normalises_bangladeshi_numbers(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public function test_rejects_invalid_numbers(): void
    {
        foreach (['', 'abc', '01212345678', '0171234567', '+447911123456', '1712345678901'] as $bad) {
            $this->assertNull(PhoneNumber::normalize($bad), "Expected {$bad} to be rejected");
        }
    }

    public function test_international_numbers_allowed_when_enabled(): void
    {
        config(['voting.phone.allow_international' => true]);
        $this->assertSame('+447911123456', PhoneNumber::normalize('+447911123456'));
    }

    public function test_masks_numbers(): void
    {
        $this->assertSame('+88017*****678', PhoneNumber::mask('+8801712345678'));
    }
}
