<?php

namespace App\Services\Sms;

use InvalidArgumentException;

class SmsManager
{
    public function driver(?string $name = null): SmsProvider
    {
        $name ??= config('voting.sms.driver', 'log');

        return match ($name) {
            'log' => new LogSmsProvider,
            'http' => new HttpSmsProvider(config('voting.sms.http'), config('voting.sms.sender_id')),
            default => throw new InvalidArgumentException("Unsupported SMS driver [{$name}]."),
        };
    }
}
