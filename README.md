# ABG MEDIA CUP

> **One Vote. One Voice. One Champion.**

A national media voting competition platform for Bangladesh. The public votes for their favourite television channels, newspapers, online news portals and radio stations. Votes are verified by SMS OTP, a live leaderboard shows the standings, and administrators manage the competition from a role-based admin panel.

| Part | Stack | Path |
|---|---|---|
| REST API | Laravel 12, PHP 8.2+ (8.3 recommended), MySQL 8 / MariaDB 10.6+, Redis, Sanctum | [`backend/`](backend/) |
| Website + admin panel | Next.js 16 (App Router, JavaScript), React 19, Tailwind CSS 4, Recharts | [`front/`](front/) |
| Deployment | Docker Compose, Nginx (Cloudflare-aware), PHP-FPM, queue worker, scheduler | [`deployment/`](deployment/) |
| Docs | Installation, schema, API, deployment, security, admin guide | [`documentation/`](documentation/) |

## Features

- **Public site:** premium homepage with countdown and live stats, participant directory (search, filter, sort, pagination), participant pages, a live leaderboard (podium, category boards, rank movement), and a mobile-first voting wizard.
- **Secure voting engine:** SMS OTP (hashed, expiring, attempt-limited, with resend cooldown) and single-use vote tokens. Votes are submitted in a transaction that locks the voter row, a database unique constraint makes duplicates impossible even under concurrency, and an idempotency key makes retries safe. Rate limiting and Cloudflare Turnstile are also supported.
- **Launch setup:** SMS OTP is **off** for now, email is **optional**, and voters type a 4-digit number from a server-generated image (built-in CAPTCHA). All three are switches in *Admin → Settings*.
- **Configurable rules:** one vote per phone per competition, or one per phone per participant. OTP and email can each be switched on or off, and there's a voting schedule, a global switch, a pause control and a per-participant switch.
- **Admin panel:** dashboard KPIs and charts, participant CRUD with logo upload and archiving, voters (masked or full contact details by permission, blocklist), votes (invalidation with reason and audit trail), reports (CSV/Excel), suspicious-activity monitor, settings, admin users, a role-permission matrix, audit logs, and TOTP two-factor authentication.
- **Seeded data:** 48 official participants in 4 categories, 4 roles and 19 permissions.

## Quick start (local)

```bash
# Backend
cd backend
cp .env.example .env            # set DB_* credentials
composer install
php artisan key:generate
php artisan migrate --seed      # prints the Super Admin password if ADMIN_PASSWORD is empty
php artisan storage:link
php artisan db:seed --class=DemoVotesSeeder   # optional: sample votes for development
php artisan serve               # http://localhost:8000
php artisan queue:work --queue=sms,default    # second terminal
php artisan schedule:work                     # third terminal

# Frontend
cd ../front
cp .env.example .env.local
npm install
npm run dev                     # http://localhost:3000  (admin: /admin)
```

With `SMS_DRIVER=log` no SMS is sent. In local debug mode the OTP is written to `storage/logs/laravel.log` and also shown in the voting form.

## Tests

```bash
cd backend && php artisan test    # 80 tests, incl. real multi-process concurrency tests (needs MySQL DB votingapp_test)
cd front && npm test              # 31 Vitest tests
cd front && npm run lint && npm run build
```

## Documentation

- [INSTALLATION.md](documentation/INSTALLATION.md): local setup, environment, SMS, Redis, queues
- [DATABASE_SCHEMA.md](documentation/DATABASE_SCHEMA.md): tables, constraints and indexes
- [API_DOCUMENTATION.md](documentation/API_DOCUMENTATION.md): every endpoint
- [DEPLOYMENT.md](documentation/DEPLOYMENT.md): production deployment
- [SECURITY.md](documentation/SECURITY.md): threat model and controls
- [ADMIN_GUIDE.md](documentation/ADMIN_GUIDE.md): operating the competition

## Assumptions and decisions

| Topic | Decision |
|---|---|
| Folder names | The existing `backend/` and `front/` folders were kept (`front/` has its own git history) instead of renaming to `frontend/`. |
| PHP version | The local environment runs PHP 8.2, so `composer.json` requires `^8.2`. Production images use PHP 8.3. |
| Database | Developed and tested on MariaDB 11.7. The schema uses only features common to MySQL 8 and MariaDB. |
| RADIO CAPITAL | Listed under "Television Channels and Radio", but seeded in the **Radio** category so that category isn't empty. Admins can change this. |
| Logos | The official team logos were collected from the ABG Media Cup 2026 teams page (abgsportscity.com), normalised to ≤512 px WebP, and stored in `backend/database/seeders/assets/participant-logos/`. They are attached on seeding (`php artisan participants:import-logos`). Admins can replace any logo, and participants without one show a navy/gold monogram. |
| Invalidated votes | An invalidated vote still consumes the phone number's vote, so fraudsters can't simply vote again. |
| Rule changes mid-competition | Switching the vote mode never deletes votes. The stricter check applies to voters who already voted. |
| Admin auth | Stateless Sanctum bearer tokens with server-side expiry (default 8 h), revoked on logout or deactivation. The frontend keeps the token in `localStorage`; see SECURITY.md. |
| Leaderboard updates | Polling, with the interval configurable in admin settings (default 15 s). It's simpler to operate than WebSockets and behaves well behind a CDN. |
| SMS | A generic, env-configured HTTP gateway driver plus a `log` driver for development. No provider is hard-coded. |
| Timezone | Stored in UTC. Reports and the admin UI display Asia/Dhaka. |
