# Security

## Voting integrity

| Threat | Control |
|---|---|
| Duplicate votes (same phone) | `voters.phone` unique + `votes UNIQUE(competition_id, voter_id, scope_key)`. The check runs inside a transaction that locks the voter row (`SELECT … FOR UPDATE`). Verified by `ConcurrentVotingTest` (6 parallel OS processes) |
| Double submit / network retry | Single-use vote token (consumed in the same transaction) + `Idempotency-Key` (unique column). A replay returns the original receipt |
| Counting votes that failed | The counter is incremented inside the vote transaction. Caches are invalidated only after commit. Invalidated votes are excluded, and `votes:recount` reconciles from the source table |
| Bypassing rules in the browser | Every rule (window, global switch, pause, participant switch, blocklist, vote mode) is checked server-side at OTP request **and** again at submission. The frontend only reflects server state |
| OTP brute force | 6-digit code, 5-minute expiry, max 5 attempts per verification (counter committed under a row lock), max 3 sends, 60 s resend cooldown, per-IP verify rate limit |
| OTP theft at rest | Stored as HMAC-SHA256 (app key + per-verification UUID salt) and cleared after use. Queued SMS jobs are encrypted (`ShouldBeEncrypted`) |
| SMS pumping / toll fraud | Per-phone (5/h) and per-IP (20/h) OTP limits, cooldowns, Bangladeshi numbers only by default (`VOTING_PHONE_ALLOW_INTERNATIONAL=false`), optional Turnstile |
| Bots | Cloudflare WAF and bot management, Turnstile (verified server-side, fails closed), rate limits |
| Fraud investigation | `security_events` (failed or locked OTPs, rate-limit hits, blocked-number attempts, duplicate attempts, high vote volume per IP, failed admin logins), IP/user-agent per vote, voter blocklist, invalidation with reason and audit trail |

### Launch configuration: OTP disabled, number CAPTCHA enabled
SMS OTP is currently switched off (competition setting `otp_required=false`), and the built-in number CAPTCHA (`number_captcha_enabled=true`) protects the form. The code is rendered server-side as a distorted PNG with no text in the DOM. Only an HMAC of the answer is kept in Redis, with a 5-minute expiry, and each challenge is single-use (consumed even on a wrong answer). Challenge generation is limited to 30/min per IP.

Trade-off: without OTP the platform still enforces **one vote per phone number**, but it can't prove the voter owns that number. Someone could vote using other people's numbers, and a determined bot with OCR can beat a simple image CAPTCHA. Mitigations still in place: per-IP and per-phone rate limits, duplicate blocking, suspicious-activity monitoring (high vote volume per IP), the blocklist and vote invalidation. Re-enable OTP (and/or Turnstile) before a high-stakes voting period.

## Admin security

- **Authentication:** Sanctum bearer tokens (hashed in the DB) with server-side expiry (`ADMIN_TOKEN_TTL_MINUTES`, default 8 h). Tokens are revoked on logout, password change/reset and deactivation. Login is rate-limited per IP and per email, failures are logged, and error messages are generic.
- **Two-factor authentication:** RFC 6238 TOTP (secret encrypted at rest). Sign-in first returns a 5-minute challenge token that can't access any admin endpoint.
- **Passwords:** bcrypt. Minimum 12 characters with mixed case, digits and symbols. Reset links are single-use and expire after 60 minutes, and the reset form doesn't reveal whether an account exists.
- **Authorisation:** permission-based. The DB holds `roles` ↔ `permissions`, every route declares the permission it requires (`permission:` middleware), and fine-grained checks happen in controllers (e.g. settings vs. voting controls, export types). Role names are never hard-coded in checks. The Super Admin role is immutable and the last Super Admin can't be removed.
- **Personal data:** phone numbers, emails, IPs and user agents are masked unless the admin holds `voters.view_sensitive`. Viewing a voter's details with that permission is audit-logged. Exports of personal data need `voters.export` and are audit-logged.
- **Audit trail:** `admin_audit_logs` (who, what, before/after values with secrets redacted, IP, user agent) and `vote_audit_logs` (every status change of every vote). Both are append-only through the application.

## Application hardening

- Validation through Form Requests on every input. Mass assignment is restricted to explicit `$fillable`. `Model::shouldBeStrict()` is on outside production.
- Uploads: images only (PNG/JPG/WebP), 2 MB / 4000 px limits, stored under random file names. SVG is rejected to avoid stored XSS.
- CSV/XLSX exports neutralise formula injection.
- CORS is restricted to `CORS_ALLOWED_ORIGINS`. API responses send `X-Content-Type-Options`, `X-Frame-Options: DENY` and `Referrer-Policy`, and admin responses are `no-store`.
- Frontend: `X-Frame-Options: DENY` and `noindex` on `/admin`. Admin-managed content is rendered as plain text (no `dangerouslySetInnerHTML`).
- No credentials in code. All secrets come from the environment.

### Token storage trade-off
The admin SPA stores its bearer token in `localStorage` so sessions survive page reloads and new tabs. Mitigations: short server-side expiry, revocation on logout, no third-party scripts in the admin panel, and plain-text rendering of all dynamic content. For a stricter posture, put the frontend and API on the same registrable domain and switch to Sanctum's cookie-based SPA authentication.

## Operational checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, unique `APP_KEY`
- [ ] `SMS_DRIVER=http` (the `log` driver exposes OTPs only when debug is on in local/testing, but don't use it in production)
- [ ] `ADMIN_PASSWORD` removed from `.env` after seeding. Change the initial password and enable 2FA for every Super Admin and Admin
- [ ] `CORS_ALLOWED_ORIGINS` set to the production site only
- [ ] `TRUSTED_PROXIES` and the Nginx Cloudflare IP list are correct (otherwise per-IP limits see the proxy's IP)
- [ ] Turnstile keys configured and enabled
- [ ] MySQL and Redis are reachable only on the private network
- [ ] Backups and restore have been tested
- [ ] Monitoring covers failed SMS, queue backlog and security events

## Reporting a vulnerability
Email the platform owner privately with steps to reproduce. Don't open a public issue.
