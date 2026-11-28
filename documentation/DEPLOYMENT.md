# Production deployment

## Architecture

```
Visitors ──► Cloudflare (CDN, WAF, DDoS, Turnstile)
                │
                ▼
             Nginx ──► Next.js (frontend:3000)            www.example.com
                │
                └────► PHP-FPM Laravel (backend:9000)     api.example.com
                          │        ├── queue worker  (SMS, non-critical jobs)
                          │        └── scheduler     (auto-end, rank snapshots, recount, pruning)
                          ├── MySQL 8   (source of truth, InnoDB)
                          ├── Redis 7   (cache, rate limits, queues; AOF, noeviction)
                          └── Object storage (S3 / R2 / Spaces) for logos, served via CDN
```

## Option A: Docker Compose

```bash
cp deployment/.env.production.example backend/.env
# Fill in APP_KEY (php artisan key:generate --show), DB_*, SMS_*, AWS_*, MAIL_*, TURNSTILE_*.
export DB_PASSWORD=... DB_ROOT_PASSWORD=...
export NEXT_PUBLIC_API_URL=https://api.example.com/api/v1 NEXT_PUBLIC_SITE_URL=https://www.example.com

docker compose -f deployment/docker-compose.yml up -d --build
docker compose -f deployment/docker-compose.yml exec backend php artisan migrate --force
docker compose -f deployment/docker-compose.yml exec backend php artisan db:seed --force
docker compose -f deployment/docker-compose.yml exec backend php artisan storage:link   # only if MEDIA_DISK=public
docker compose -f deployment/docker-compose.yml exec backend php artisan optimize
```

Replace `api.example.com` and `www.example.com` in `deployment/nginx/abg-media-cup.conf`. Remove `ADMIN_PASSWORD` from `.env` once the Super Admin exists.

## Option B: Traditional servers

1. **PHP 8.3-FPM** with `pdo_mysql intl gd zip bcmath opcache redis pcntl`. Use `deployment/docker/php.ini` as the baseline (OPcache on, `validate_timestamps=0`).
2. Deploy `backend/`, then:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan db:seed --force          # first deploy only
   php artisan optimize                  # config, route, event and view caches
   ```
3. **Queue worker** (systemd or Supervisor):
   ```ini
   [program:abg-queue]
   command=php /var/www/backend/artisan queue:work redis --queue=sms,default --sleep=1 --tries=3 --max-time=3600
   numprocs=2
   autorestart=true
   user=www-data
   stopwaitsecs=60
   ```
4. **Scheduler**: add `* * * * * www-data php /var/www/backend/artisan schedule:run >> /dev/null 2>&1` to cron.
5. **Frontend**: `cd front && npm ci && npm run build` with the `NEXT_PUBLIC_*` variables set at build time. Then run `node .next/standalone/server.js`, after copying `.next/static` and `public` next to it (see `deployment/docker/frontend.Dockerfile`), under systemd or PM2.
6. **Nginx**: `deployment/nginx/abg-media-cup.conf`.
7. After each deploy: `php artisan optimize && php artisan queue:restart`.

## Scheduled tasks (`routes/console.php`)

| Command | Schedule | Purpose |
|---|---|---|
| `competitions:sync-status` | every minute | Marks competitions as `ended` after `ends_at` and snapshots final ranks |
| `leaderboard:snapshot` | hourly | Stores ranks so the leaderboard can show movement |
| `votes:recount` | daily 03:00 | Reconciles counters with the votes table |
| `verifications:prune` | daily 04:00 | Removes unused OTP requests older than 30 days |
| `sanctum:prune-expired` | daily | Removes expired admin tokens |

Voting start and end are enforced live on every request, so the scheduler only handles housekeeping.

## Cloudflare

- **DNS:** proxy (orange cloud) both `www` and `api`.
- **SSL/TLS:** Full (strict). Use an origin certificate on Nginx.
- **WAF:** enable the managed rulesets. Add a rate-limiting rule for `api.example.com/api/v1/votes/*`, e.g. 30 requests per 10 s per IP with a managed challenge.
- **Bot management / Super Bot Fight Mode:** on. Consider *Challenge* for verified-bot-free paths such as `/vote/*`.
- **Turnstile:** create a widget for `www.example.com` and put the keys in the backend `.env`, then enable it in *Admin → Settings*.
- **Caching:** cache `/_next/static/*` and `/storage/*` (or the bucket CDN). **Never cache `/api/*`** (responses already send `Cache-Control: no-store` for admin routes).
- **Real IP:** Nginx restores the client IP from `CF-Connecting-IP` (list of Cloudflare ranges in the config). Laravel trusts the proxy via `TRUSTED_PROXIES`. Keep the IP list current, because per-IP rate limits depend on it.

## MySQL

- InnoDB, `utf8mb4_unicode_ci`, `default-time-zone=+00:00`.
- Size `innodb_buffer_pool_size` to roughly 60–70% of RAM on a dedicated host.
- Use a dedicated DB user with privileges on the application schema only.
- Back up daily (e.g. `mysqldump --single-transaction` or managed snapshots) and keep point-in-time binlogs during the campaign.

## Redis

- `appendonly yes`, `maxmemory-policy noeviction` (queues must not be evicted).
- Keep Redis on a private network and set `REDIS_PASSWORD` if it's shared.

## Scaling for voting peaks

- PHP-FPM workers scale horizontally behind Nginx. The app is stateless: tokens live in the DB and cache/limits in Redis.
- Votes are written transactionally to MySQL, so correctness doesn't depend on the queue. Only SMS delivery is queued, so add queue workers when SMS volume rises.
- The leaderboard is cached in Redis (default 30 s TTL) and invalidated after every committed vote, which costs one cheap recompute of about 50 rows. Clients poll at the configured interval.
- Watch for hot-row contention on `competition_participants` (one counter row per participant). It's fine for thousands of votes per minute. Beyond that, raise the leaderboard cache TTL and consider sharded counters.

## Monitoring

- Laravel logs (`LOG_STACK=daily`). Ship them to your log platform. Failed jobs are in `failed_jobs` (`php artisan queue:failed`).
- Health check: `GET https://api.example.com/up`.
- Alert on: `sms_delivery_logs.status = failed`, queue length (`redis LLEN queues:sms`), 5xx rate, MySQL slow queries, and spikes in `security_events` (*Admin → Suspicious activity*).
