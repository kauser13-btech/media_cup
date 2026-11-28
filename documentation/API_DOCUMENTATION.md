# API documentation (v1)

Base URL: `https://api.example.com/api/v1` (local: `http://localhost:8000/api/v1`)

All requests and responses are JSON. Send `Accept: application/json`.

## Response envelope

```json
{ "success": true, "message": "optional", "data": { }, "meta": { "current_page": 1, "per_page": 25, "total": 48, "last_page": 2 } }
```

Errors:

```json
{ "success": false, "message": "Human readable", "code": "machine_code", "errors": { "field": ["…"] }, "meta": { } }
```

| HTTP | Typical `code` values |
|---|---|
| 401 | `unauthenticated`, `invalid_credentials`, `invalid_vote_token`, `vote_token_expired`, `two_factor_required`, `account_inactive` |
| 403 | `forbidden`, `voting_closed`, `voting_paused`, `voting_not_started`, `voting_ended`, `participant_voting_disabled`, `phone_blocked`, `leaderboard_hidden` |
| 404 | `not_found`, `verification_not_found` |
| 409 | `already_voted`, `otp_already_used`, `vote_token_used`, `already_invalidated` |
| 422 | `validation_failed`, `otp_invalid` (meta.attempts_remaining), `otp_expired`, `captcha_failed`, `idempotency_conflict` |
| 429 | `rate_limited` (meta.retry_after), `otp_cooldown` (meta.retry_after), `otp_locked`, `otp_send_limit` |

## Rate limits (per IP unless noted; configurable via env)

| Group | Limit |
|---|---|
| Public GET endpoints | 120/min |
| `request-otp`, `resend-otp` | 20/hour per IP **and** 5/hour per phone number |
| `verify-otp` | 20/min |
| `submit` | 10/min |
| Admin login, forgot/reset password | 5/min per IP and per email |
| Authenticated admin API | 300/min per admin |

---

## Public

### GET `/competitions`
Lists public competitions (status not `draft`/`archived`).

### GET `/competitions/{slug}`
```json
{
  "data": {
    "competition": {
      "id": 1, "name": "ABG MEDIA CUP", "slug": "abg-media-cup", "tagline": "One Vote. One Voice. One Champion.",
      "status": "active", "starts_at": "…", "ends_at": "…", "server_time": "…",
      "voting": { "state": "open|paused|not_started|ended|closed", "is_open": true, "message": null },
      "rules": { "vote_mode": "per_competition", "otp_required": true, "email_required": true, "captcha_enabled": false, "captcha_site_key": null, "otp_resend_cooldown_seconds": 60, "otp_length": 6 },
      "leaderboard": { "public": true, "show_vote_counts": true, "refresh_seconds": 15 },
      "content": { "terms_and_conditions": "…", "voting_rules": "…", "success_message": "…" }
    },
    "stats": { "total_participants": 48, "total_votes": 585, "total_verified_voters": 585 },
    "categories": [{ "id": 1, "name": "Television", "slug": "television" }]
  }
}
```
`stats.total_votes` is `null` when vote counts are hidden.

### GET `/competitions/{slug}/participants`
Query: `search`, `category` (slug), `sort` = `order|name|-name|votes`, `featured=1`, `page`, `per_page` (≤100).

Each item: `id, name, slug, description, logo_url, website_url, category{}, is_featured, voting_enabled, can_vote, rank, rank_change, votes, percentage`.

### GET `/participants/{slug}?competition={slug}`
Returns `{ participant, competition: { slug, name, voting }, total_participants }`. Returns 404 for inactive or archived participants.

### GET `/competitions/{slug}/leaderboard`
Query: `category` (slug), `search`, `page`, `per_page` (≤100, default 50).
```json
{ "data": { "entries": [{ "rank": 1, "previous_rank": 3, "rank_change": 2, "votes": 29, "percentage": 4.96,
  "voting_enabled": true, "participant": { "id": 46, "name": "BANGLANEWS24.COM", "slug": "…", "logo_url": null, "category": {} } }],
  "podium": [], "total_votes": 585, "generated_at": "…", "refresh_seconds": 15, "voting": {} },
  "meta": { "current_page": 1, "per_page": 50, "total": 48, "last_page": 1 } }
```
Ranking uses valid votes only, with standard competition ranking (ties share a rank). Returns 403 `leaderboard_hidden` when the organisers hide the leaderboard.

---

## Voting

### GET `/votes/captcha`
Returns a fresh, single-use "type the number" challenge (rate limit 30/min per IP):
```json
{ "data": { "captcha_id": "uuid", "image": "data:image/png;base64,…", "expires_at": "…" } }
```
Required when the competition setting `number_captcha_enabled` is on (`rules.number_captcha_enabled` in the competition payload). The challenge is consumed by the first `request-otp` call that uses it, whether the answer is right or wrong, so fetch a new one after every attempt.

### POST `/votes/request-otp`
```json
{ "competition": "abg-media-cup", "participant": "ntv", "name": "Rahim Uddin", "phone": "01712345678",
  "email": "rahim@example.com", "terms_accepted": true, "captcha_token": "optional Turnstile token",
  "captcha_id": "uuid (when number CAPTCHA is on)", "captcha_answer": "4821" }
```
A wrong number CAPTCHA answer returns 422 `captcha_invalid`.
Validates the voting window, the participant switch, CAPTCHA, the blocklist, a duplicate pre-check and the cooldown. It then sends an OTP by SMS (queued).
```json
{ "data": { "verification_id": "uuid", "otp_required": true, "phone_masked": "+88017*****678",
  "expires_at": "…", "resend_available_at": "…" } }
```
When OTP is disabled for the competition, the response contains `otp_required: false` and a `vote_token` straight away.

### POST `/votes/resend-otp`
`{ "verification_id": "uuid" }`. Honours the cooldown, max sends and lockout.

### POST `/votes/verify-otp`
`{ "verification_id": "uuid", "otp": "123456" }` → `{ "vote_token": "64 chars", "vote_token_expires_at": "…" }`

### POST `/votes/submit`
Headers: `Idempotency-Key: <uuid>` (recommended; 8–100 chars `[A-Za-z0-9_-:.]`)
Body: `{ "vote_token": "…" }`

Returns **201**:
```json
{ "message": "Thank you! …", "data": { "receipt": "uuid", "status": "valid", "voted_at": "…", "participant": { "name": "NTV", "slug": "ntv" } } }
```
Replaying the same token or idempotency key returns the original receipt and never records a second vote. Every eligibility rule is re-checked here.

### GET `/votes/status?competition={slug}&receipt={uuid}`
Returns the current voting state and, when given a receipt, its status.

---

## Admin

Authenticate with `Authorization: Bearer <token>`. Each endpoint requires the listed permission. Admin endpoints accept an optional `competition_id` query parameter (default: the default competition).

### Auth
| Method | Path | Notes |
|---|---|---|
| POST | `/admin/login` | `{email,password}` → `{token, expires_at, admin}` or `{two_factor_required, challenge_token}` |
| POST | `/admin/two-factor-challenge` | Bearer challenge token; `{code}` → full token |
| POST | `/admin/logout` | Revokes the current token |
| GET | `/admin/me` | Admin, role and permission names |
| POST | `/admin/forgot-password` | `{email}`; always returns 200 |
| POST | `/admin/reset-password` | `{token,email,password,password_confirmation}`; revokes all tokens |
| PUT | `/admin/profile/password` | `{current_password,password,password_confirmation}` |
| POST / DELETE | `/admin/profile/two-factor` | Start setup (returns secret and otpauth URL) / disable (`{password}`) |
| POST | `/admin/profile/two-factor/confirm` | `{code}` |

### Dashboard: `dashboard.view`
`GET /admin/dashboard` → `kpis` (total/invalidated votes, verified voters, participants, today, this week, voting state), `votes_by_date`, `votes_by_hour`, `votes_by_category`, `top_participants`, and `recent_activity` (only with `votes.view`).

### Participants
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/participants?search=&category_id=&status=active\|inactive\|archived\|all&voting=enabled\|disabled&sort=order\|name\|-name\|votes\|-votes\|created&per_page=` | participants.view |
| POST | `/admin/participants` (multipart: `name, category_id, slug?, description?, website_url?, display_order?, is_active?, voting_enabled?, is_featured?, logo?`) | participants.manage |
| GET | `/admin/participants/{id}` (with stats) | participants.view |
| PUT | `/admin/participants/{id}`. For a logo upload send POST with `_method=PUT`; `remove_logo=1` removes it | participants.manage |
| DELETE | `/admin/participants/{id}` (archive; votes kept) | participants.delete |
| POST | `/admin/participants/{id}/restore` | participants.delete |
| PATCH | `/admin/participants/{id}/voting-status` `{voting_enabled}` | voting.control |
| PATCH | `/admin/participants/reorder` `{order:[ids]}` | participants.manage |
| GET/POST/PUT | `/admin/categories[/{id}]` | participants.view / manage |

Logos: PNG/JPG/WebP, ≤ 2 MB, ≤ 4000×4000 px. SVG is rejected for XSS safety.

### Voters
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/voters?search=&name=&phone=&email=&verified=&participant_id=&from=&to=&per_page=` | voters.view |
| GET | `/admin/voters/{id}` (vote history and OTP summary; access is audited) | voters.view |
| GET | `/admin/voters/export?format=csv\|xlsx` | voters.export |
| GET | `/admin/blocked-phones` | voters.view |
| POST | `/admin/blocked-phones` `{phone or voter_id, reason, expires_at?}` | voters.block |
| DELETE | `/admin/blocked-phones/{id}` | voters.block |

Phone numbers and emails are masked unless the admin has `voters.view_sensitive`.

### Votes
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/votes?participant_id=&participant=&voter=&voter_id=&status=&from=&to=&ip=&per_page=` | votes.view |
| GET | `/admin/votes/{id}` (with audit history) | votes.view |
| PATCH | `/admin/votes/{id}/invalidate` `{reason}` (5–1000 chars) | votes.invalidate |

### Leaderboard
`GET /admin/leaderboard?category=` (leaderboard.view; uncached, visible even when hidden publicly) · `POST /admin/leaderboard/recount` · `POST /admin/leaderboard/snapshot` (voting.control).

### Settings and voting control
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/settings` | settings.view |
| PUT | `/admin/settings` | `status, voting_enabled, starts_at, ends_at` need **voting.control**; all other fields need **settings.manage** |
| PATCH | `/admin/settings/voting` `{action: open\|close\|pause\|resume\|end}` | voting.control |

Fields for `PUT /admin/settings`: `name, tagline, description, logo, remove_logo, status, voting_enabled, starts_at, ends_at, vote_mode (per_competition|per_participant), otp_required, email_required, captcha_enabled, leaderboard_public, show_vote_counts, leaderboard_refresh_seconds, closed_message, paused_message, not_started_message, success_message, terms_and_conditions, voting_rules`.

### Reports
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/reports/overview` | reports.view |
| GET | `/admin/reports/votes?from=&to=&date=` (daily and hourly) | reports.view |
| GET | `/admin/reports/participants` | reports.view |
| GET | `/admin/reports/suspicious` | security.view |
| GET | `/admin/reports/export?type=participants\|categories\|daily\|votes\|voters&format=csv\|xlsx&status=&from=&to=` | reports.export (+ votes.view for `votes`, voters.export for `voters`) |

Exports are streamed as file downloads and every export is audit-logged. Cells are protected against spreadsheet formula injection.

### Administration
`GET/POST /admin/admin-users`, `PUT/DELETE /admin/admin-users/{id}`, `GET /admin/roles`, `PUT /admin/roles/{id}` `{permissions:[names]}` (all need admins.manage). `GET /admin/audit-logs?action=&admin_user_id=&subject_type=&subject_id=&from=&to=` (audit.view).

Guards: only a Super Admin can grant the Super Admin role, the last active Super Admin can't be demoted or removed, and admins can't change their own role or deactivate themselves.
