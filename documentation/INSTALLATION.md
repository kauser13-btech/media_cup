# Installation (local development)

## Requirements

| Tool | Version |
|---|---|
| PHP | 8.2+ (8.3 recommended) with `pdo_mysql`, `intl`, `gd`, `zip`, `bcmath`; `pcntl` for the concurrency tests |
| Composer | 2.x |
| MySQL / MariaDB | MySQL 8.0+ or MariaDB 10.6+ |
| Redis | 6+ (cache, rate limiting, queues) |
| Node.js | 20.9+ (22 LTS recommended) |

## 1. Backend

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
```

Edit `.env`:

```dotenv
DB_DATABASE=votingapp
DB_USERNAME=root
DB_PASSWORD=secret

REDIS_CLIENT=predis        # or phpredis if the extension is installed
CACHE_STORE=redis
QUEUE_CONNECTION=redis

FRONTEND_URL=http://localhost:3000
CORS_ALLOWED_ORIGINS=http://localhost:3000
```

Create the databases (the second one is used by the test suite):

```sql
CREATE DATABASE votingapp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE votingapp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Migrations and seeders

```bash
php artisan migrate --seed
php artisan storage:link
```

The seeders run in this order:

| Seeder | Creates |
|---|---|
| `RolesAndPermissionsSeeder` | 19 permissions, 4 roles (Super Admin, Admin, Moderator, Analyst) |
| `ParticipantSeeder` | 4 categories and all 48 participants |
| `CompetitionSeeder` | ABG MEDIA CUP (active, voting enabled, ends in 30 days); 8 featured participants; launch settings (OTP off, number CAPTCHA on, email optional) |
| `ParticipantLogoSeeder` | Attaches the 48 official team logos from `database/seeders/assets/participant-logos/` to the media disk (runs `participants:import-logos`) |
| `AdminUserSeeder` | Super Admin from `ADMIN_EMAIL` / `ADMIN_PASSWORD` |

If `ADMIN_PASSWORD` is empty, a random password is generated and printed once. Change it after you first sign in.

Re-importing logos (for example after a fresh media disk, or to restore the official set):

```bash
php artisan participants:import-logos             # only fills participants without a logo
php artisan participants:import-logos --force     # replace all with the files in the folder
php artisan participants:import-logos --path=/some/dir --dry-run   # files named <participant-slug>.webp|png|jpg
```

Optional demo data (refuses to run when `APP_ENV=production`):

```bash
php artisan db:seed --class=DemoVotesSeeder
```

### Run

```bash
php artisan serve                              # API on http://localhost:8000
php artisan queue:work --queue=sms,default     # sends OTP SMS
php artisan schedule:work                      # auto-ends competitions, rank snapshots, recounts
```

## 2. SMS provider configuration

The SMS layer is an abstraction (`App\Services\Sms\SmsProvider`) with two drivers:

| Driver | Use |
|---|---|
| `log` | Development and testing. **Never sends SMS.** The message is written to `storage/logs/laravel.log`. With `APP_DEBUG=true` in a local/testing environment the OTP is also returned to the voting form as `debug_otp`. |
| `http` | Production. A generic HTTP gateway configured entirely through environment variables. |

`http` driver example (a typical Bangladeshi bulk-SMS gateway):

```dotenv
SMS_DRIVER=http
SMS_SENDER_ID=8809600000000
SMS_HTTP_URL=https://gateway.example.com/api/smsapi
SMS_HTTP_METHOD=POST
SMS_HTTP_FORMAT=form              # form | json
SMS_HTTP_API_KEY=your-key
SMS_HTTP_API_KEY_PARAM=api_key    # or use SMS_HTTP_AUTH_HEADER=Authorization (sends "Bearer <key>")
SMS_HTTP_TO_PARAM=number
SMS_HTTP_MESSAGE_PARAM=message
SMS_HTTP_SENDER_PARAM=senderid
SMS_HTTP_STRIP_PLUS=true          # send 8801XXXXXXXXX instead of +8801XXXXXXXXX
SMS_HTTP_SUCCESS_JSON_PATH=       # optional, e.g. "success" — must be truthy in the JSON response
SMS_HTTP_MESSAGE_ID_PATH=         # optional, e.g. "data.message_id"
```

Every delivery attempt is recorded in `sms_delivery_logs` with status `queued`, `sent` or `failed`. Failed sends are retried 3 times with backoff. Queued SMS payloads are encrypted because they contain the OTP.

To add a dedicated provider, implement `SmsProvider` and register it in `App\Services\Sms\SmsManager::driver()`.

OTP settings:

| Variable | Default | Meaning |
|---|---|---|
| `OTP_LENGTH` | 6 | Digits |
| `OTP_TTL_SECONDS` | 300 | Code lifetime |
| `OTP_RESEND_COOLDOWN_SECONDS` | 60 | Minimum gap between codes for a phone |
| `OTP_MAX_ATTEMPTS` | 5 | Wrong codes before the verification locks |
| `OTP_MAX_SENDS` | 3 | Resends per verification |
| `VOTE_TOKEN_TTL_SECONDS` | 900 | Time allowed between verifying and submitting |

## 3. Redis

Redis backs the cache (leaderboard, settings, RBAC), the rate limiters and the queue. `predis` (pure PHP) is installed, so the `phpredis` extension is optional. Production should use `phpredis` (`REDIS_CLIENT=phpredis`, already in the Docker image).

## 4. Cloudflare Turnstile (optional)

```dotenv
TURNSTILE_SITE_KEY=0x4AAAA...
TURNSTILE_SECRET_KEY=0x4AAAA...
```

Then turn on **Cloudflare Turnstile CAPTCHA** in *Admin → Settings*. The widget appears in the voting form and the token is verified server-side. Verification fails closed: if Turnstile can't be reached, the request is rejected.

## 5. Frontend

```bash
cd front
cp .env.example .env.local
npm install
npm run dev
```

| Variable | Example |
|---|---|
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000/api/v1` |
| `NEXT_PUBLIC_COMPETITION_SLUG` | `abg-media-cup` |
| `NEXT_PUBLIC_SITE_URL` | `http://localhost:3000` |

Admin panel: http://localhost:3000/admin

## 6. Tests

```bash
cd backend && php artisan test     # uses DB votingapp_test (see phpunit.xml)
cd front && npm test && npm run lint && npm run build
```

The backend suite includes `ConcurrentVotingTest`, which starts 6 separate PHP processes that submit votes for one phone number at the same instant and asserts that exactly one vote is recorded.
