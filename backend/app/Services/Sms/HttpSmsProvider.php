<?php

namespace App\Services\Sms;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Generic HTTP SMS gateway driver configured entirely through environment
 * variables (see config/voting.php → sms.http). No credentials are hard-coded.
 */
class HttpSmsProvider implements SmsProvider
{
    public function __construct(private readonly array $config, private readonly ?string $senderId = null) {}

    public function name(): string
    {
        return 'http';
    }

    public function send(string $to, string $message): SmsResult
    {
        $c = $this->config;
        if (empty($c['url'])) {
            return new SmsResult(false, error: 'SMS_HTTP_URL is not configured.');
        }

        $params = [
            $c['to_param'] => $c['strip_plus'] ? ltrim($to, '+') : $to,
            $c['message_param'] => $message,
        ];
        if ($this->senderId && $c['sender_param']) {
            $params[$c['sender_param']] = $this->senderId;
        }

        $request = Http::timeout($c['timeout'] ?: 10)->acceptJson();
        if (! empty($c['auth_header'])) {
            $request = $request->withHeaders([$c['auth_header'] => 'Bearer '.$c['api_key']]);
        } elseif (! empty($c['api_key_param'])) {
            $params[$c['api_key_param']] = $c['api_key'];
        }

        try {
            $response = strtoupper($c['method']) === 'GET'
                ? $request->get($c['url'], $params)
                : ($c['format'] === 'json' ? $request->post($c['url'], $params) : $request->asForm()->post($c['url'], $params));
        } catch (Throwable $e) {
            return new SmsResult(false, error: $e->getMessage());
        }

        if (! $response->successful()) {
            return new SmsResult(false, error: 'HTTP '.$response->status().': '.substr($response->body(), 0, 500));
        }

        $json = $response->json() ?? [];
        if (! empty($c['success_status']) && ! Arr::get($json, $c['success_status'])) {
            return new SmsResult(false, error: substr($response->body(), 0, 500));
        }

        $id = ! empty($c['message_id_path']) ? Arr::get($json, $c['message_id_path']) : null;

        return new SmsResult(true, $id !== null ? (string) $id : null);
    }
}
