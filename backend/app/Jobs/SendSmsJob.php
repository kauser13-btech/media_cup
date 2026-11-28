<?php

namespace App\Jobs;

use App\Models\SmsDeliveryLog;
use App\Services\Sms\SmsManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Delivers an SMS through the configured provider and records the delivery status.
 * The payload is encrypted at rest in the queue because it contains the OTP.
 */
class SendSmsJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 15];

    public int $timeout = 30;

    public function __construct(public int $logId, public string $phone, public string $message)
    {
        $this->onQueue(config('voting.sms.queue', 'sms'));
    }

    public function handle(SmsManager $sms): void
    {
        $log = SmsDeliveryLog::query()->find($this->logId);
        $provider = $sms->driver();
        $result = $provider->send($this->phone, $this->message);

        $log?->forceFill([
            'provider' => $provider->name(),
            'attempts' => ($log->attempts ?? 0) + 1,
            'status' => $result->success ? 'sent' : 'failed',
            'provider_message_id' => $result->messageId,
            'error_message' => $result->error,
            'sent_at' => $result->success ? now() : null,
        ])->save();

        if (! $result->success && $this->attempts() < $this->tries) {
            throw new RuntimeException('SMS delivery failed: '.$result->error);
        }
    }
}
