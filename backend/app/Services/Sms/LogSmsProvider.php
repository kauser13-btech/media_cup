<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Development/testing driver: never sends a real SMS, writes the message to the log.
 */
class LogSmsProvider implements SmsProvider
{
    public function name(): string
    {
        return 'log';
    }

    public function send(string $to, string $message): SmsResult
    {
        Log::info('[SMS:log driver] message not sent (development driver)', ['to' => $to, 'message' => $message]);

        return new SmsResult(true, 'log-'.Str::uuid());
    }
}
