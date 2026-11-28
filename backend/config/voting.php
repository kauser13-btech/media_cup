<?php

/*
 * ABG MEDIA CUP — voting engine configuration.
 * Per-competition business rules (vote mode, OTP on/off, ...) live in the
 * competition_settings table and are managed from the admin panel. The values
 * below are infrastructure-level limits and secrets that belong in the environment.
 */
return [

    // Comma separated proxy IPs/CIDRs (Nginx, Cloudflare ranges) or "*".
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Timezone offset used to group report data by local day/hour (Bangladesh = +06:00).
    'reporting_tz_offset' => env('REPORTING_TZ_OFFSET', '+06:00'),
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Dhaka'),

    'phone' => [
        // Default region used when a number is entered in local format (e.g. 01712345678).
        'default_country' => env('VOTING_PHONE_DEFAULT_COUNTRY', 'BD'),
        // When false, only Bangladeshi mobile numbers (+8801[3-9]XXXXXXXX) are accepted.
        'allow_international' => (bool) env('VOTING_PHONE_ALLOW_INTERNATIONAL', false),
    ],

    'otp' => [
        'length' => (int) env('OTP_LENGTH', 6),
        'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'max_sends_per_verification' => (int) env('OTP_MAX_SENDS', 3),
        // Time a verified voter has to press "submit" after verifying the OTP.
        'vote_token_ttl_seconds' => (int) env('VOTE_TOKEN_TTL_SECONDS', 900),
    ],

    'rate_limits' => [
        'otp_per_phone_per_hour' => (int) env('RATE_OTP_PER_PHONE_HOUR', 5),
        'otp_per_ip_per_hour' => (int) env('RATE_OTP_PER_IP_HOUR', 20),
        'verify_per_ip_per_minute' => (int) env('RATE_VERIFY_PER_IP_MINUTE', 20),
        'submit_per_ip_per_minute' => (int) env('RATE_SUBMIT_PER_IP_MINUTE', 10),
        'public_api_per_minute' => (int) env('RATE_PUBLIC_API_MINUTE', 120),
        'admin_login_per_minute' => (int) env('RATE_ADMIN_LOGIN_MINUTE', 5),
    ],

    // Suspicious activity thresholds (recorded as security_events).
    'suspicious' => [
        'votes_per_ip_per_hour' => (int) env('SUSPICIOUS_VOTES_PER_IP_HOUR', 15),
        'failed_otp_per_phone_per_hour' => (int) env('SUSPICIOUS_FAILED_OTP_PER_PHONE_HOUR', 5),
    ],

    'sms' => [
        // log | http   ("log" never sends a real SMS — use it for development and testing)
        'driver' => env('SMS_DRIVER', 'log'),
        'sender_id' => env('SMS_SENDER_ID', 'ABGMEDIACUP'),
        'message' => env('SMS_OTP_MESSAGE', 'Your ABG MEDIA CUP verification code is :code. It expires in :minutes minutes. Do not share it.'),
        'queue' => env('SMS_QUEUE', 'sms'),

        // Generic HTTP gateway driver: works with most Bangladeshi SMS gateways
        // (BulkSMSBD, SSL Wireless, Alpha SMS, Infobip ...) by mapping parameters.
        'http' => [
            'url' => env('SMS_HTTP_URL'),
            'method' => env('SMS_HTTP_METHOD', 'POST'),          // GET | POST
            'format' => env('SMS_HTTP_FORMAT', 'form'),          // form | json
            'api_key' => env('SMS_HTTP_API_KEY'),
            'api_key_param' => env('SMS_HTTP_API_KEY_PARAM', 'api_key'),
            'auth_header' => env('SMS_HTTP_AUTH_HEADER'),       // e.g. "Authorization" (value: "Bearer {api_key}")
            'to_param' => env('SMS_HTTP_TO_PARAM', 'number'),
            'message_param' => env('SMS_HTTP_MESSAGE_PARAM', 'message'),
            'sender_param' => env('SMS_HTTP_SENDER_PARAM', 'senderid'),
            'strip_plus' => (bool) env('SMS_HTTP_STRIP_PLUS', true),
            'success_status' => env('SMS_HTTP_SUCCESS_JSON_PATH'),  // optional dot path that must be truthy
            'message_id_path' => env('SMS_HTTP_MESSAGE_ID_PATH'),
            'timeout' => (int) env('SMS_HTTP_TIMEOUT', 10),
        ],
    ],

    // Built-in "type the 4-digit number" CAPTCHA (competition setting "number_captcha_enabled").
    'number_captcha' => [
        'length' => (int) env('NUMBER_CAPTCHA_LENGTH', 4),
        'ttl_seconds' => (int) env('NUMBER_CAPTCHA_TTL_SECONDS', 300),
        'per_ip_per_minute' => (int) env('RATE_CAPTCHA_PER_IP_MINUTE', 30),
    ],

    'captcha' => [
        // Cloudflare Turnstile. Enforced only when a secret is configured AND the
        // competition setting "captcha_enabled" is true.
        'turnstile_secret' => env('TURNSTILE_SECRET_KEY'),
        'turnstile_site_key' => env('TURNSTILE_SITE_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],

    'leaderboard' => [
        'cache_ttl_seconds' => (int) env('LEADERBOARD_CACHE_TTL', 30),
        'default_refresh_seconds' => (int) env('LEADERBOARD_REFRESH_SECONDS', 15),
    ],

    'admin' => [
        'token_ttl_minutes' => (int) env('ADMIN_TOKEN_TTL_MINUTES', 480),
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    ],
];
