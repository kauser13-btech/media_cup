<?php

namespace App\Services\Sms;

interface SmsProvider
{
    public function name(): string;

    /** @param string $to E.164 phone number */
    public function send(string $to, string $message): SmsResult;
}
