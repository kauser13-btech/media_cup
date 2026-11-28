# Database schema

MySQL 8 / MariaDB 10.6+, `utf8mb4`, InnoDB. All timestamps are stored in **UTC**. Migrations live in `backend/database/migrations/`.

## Entity overview

```
competitions 1─* competition_participants *─1 participants *─1 participant_categories
     │                    (vote_count, voting_enabled, is_featured, previous_rank)
     ├─* competition_settings (key/value)
     ├─* votes *─1 voters
     │     ├─* vote_audit_logs
     │     └─1 vote_verifications ─* sms_delivery_logs
     └─* security_events

admin_users *─1 roles *─* permissions (permission_role)
admin_users 1─* admin_audit_logs
blocked_phone_numbers (phone)
```

## Tables

### competitions
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name, slug (unique), tagline, description | | |
| logo_path, banner_path | varchar null | Path on the media disk |
| status | varchar(20) idx | `draft` · `active` · `paused` · `ended` · `archived` |
| voting_enabled | bool | **Global voting switch** |
| is_default | bool idx | Competition shown by the public site |
| starts_at, ends_at | timestamp null | Voting window (UTC) |
| deleted_at | | Soft delete |

### competition_settings
`(competition_id, key)` **unique**. `value` is JSON. Keys (with defaults in `App\Services\Settings\CompetitionSettings::DEFAULTS`): `vote_mode`, `otp_required`, `email_required`, `captcha_enabled`, `leaderboard_public`, `show_vote_counts`, `leaderboard_refresh_seconds`, `closed_message`, `paused_message`, `not_started_message`, `success_message`, `terms_and_conditions`, `voting_rules`.

### participant_categories
`slug` unique. Seeded: `television`, `newspaper`, `online-media`, `radio`.

### participants
| Column | Notes |
|---|---|
| category_id | FK → participant_categories (restrict) |
| name, slug (unique), description, logo_path, website_url | |
| is_active | Hidden from the public when false |
| display_order | |
| deleted_at | **Archive.** Participants are never hard-deleted, so vote history is preserved |

Index: `(category_id, display_order)`.

### competition_participants
| Column | Notes |
|---|---|
| competition_id, participant_id | FKs (restrict); **unique pair** |
| voting_enabled | **Participant-specific voting switch** |
| is_featured, display_order | |
| vote_count | Denormalised count of **valid** votes. Updated in the same transaction as the vote, and reconcilable with `php artisan votes:recount` |
| previous_rank, rank_snapshot_at | Snapshot used to compute rank change |

Index: `(competition_id, vote_count)` for leaderboard ordering.

### voters
| Column | Notes |
|---|---|
| phone | varchar(20) **unique**. E.164 (`+8801XXXXXXXXX`); the primary voter identity |
| name, email (idx) | Latest details supplied |
| phone_verified_at | Set when a vote is cast after OTP verification |
| registration_ip | |

### vote_verifications
One row per OTP request.

| Column | Notes |
|---|---|
| uuid | unique; the public `verification_id` |
| competition_id, participant_id, phone (idx), name, email | |
| otp_hash | HMAC-SHA256(app key, uuid + otp). **Never plaintext.** Nulled after successful verification |
| otp_expires_at, attempts, send_count, last_sent_at | Expiry, attempt limit, resend cooldown |
| verified_at | |
| vote_token_hash | unique; SHA-256 of the single-use vote token |
| vote_token_expires_at, consumed_at | Token lifetime; consumed inside the vote transaction |
| ip_address (idx), user_agent | |

### votes
| Column | Notes |
|---|---|
| uuid | unique; public receipt |
| competition_id, participant_id, voter_id | FKs (restrict) |
| verification_id | FK → vote_verifications (null on delete) |
| **scope_key** | `0` in *one vote per competition* mode, `participant_id` in *one vote per participant* mode |
| status | idx. `valid` · `invalidated` |
| idempotency_key | unique, nullable |
| ip_address (idx), user_agent | |
| voted_at | idx |
| invalidated_at, invalidated_by (FK admin_users), invalidation_reason | |

**Constraints that enforce the voting rules:**

- `UNIQUE (competition_id, voter_id, scope_key)` (`votes_unique_voter_scope`). Because `voters.phone` is unique, this is one vote per phone per competition (scope 0) or per participant (scope = participant). It holds even if two requests run in parallel.
- `INDEX (competition_id, participant_id, status)` for counting valid votes.
- `INDEX (competition_id, voted_at)` for reports.

Votes are never deleted by the application. Invalidation only changes `status`.

### vote_audit_logs
Append-only: `vote_id`, `admin_user_id` (null for the public creation event), `action` (`created`, `invalidated`), `previous_status`, `new_status`, `reason`, `ip_address`, `created_at`.

### sms_delivery_logs
`verification_id`, `phone` (idx), `provider`, `purpose`, `status` (`queued`/`sent`/`failed`, idx), `provider_message_id`, `error_message`, `attempts`, `sent_at`.

### blocked_phone_numbers
`phone` unique, `reason`, `blocked_by` (FK admin_users), `expires_at` (null = permanent).

### Access control
- `roles`: `name` unique (`super_admin`, `admin`, `moderator`, `analyst`), `is_system`.
- `permissions`: `name` unique (e.g. `votes.invalidate`), `group`.
- `permission_role`: composite PK.
- `admin_users`: `role_id` FK, `email` unique, `password` (bcrypt), `is_active`, `two_factor_secret` (encrypted), `two_factor_confirmed_at`, `last_login_at/ip`, soft deletes.
- `personal_access_tokens` (Sanctum): hashed bearer tokens with `abilities` and `expires_at`.
- `password_reset_tokens`.

### admin_audit_logs
Append-only: `admin_user_id`, `action` (idx, e.g. `participant.updated`), `subject_type` + `subject_id` (idx), `old_values` / `new_values` (JSON, secrets redacted), `ip_address`, `user_agent`, `created_at` (idx).

### security_events
Suspicious-activity monitoring: `competition_id`, `type` (idx), `severity`, `phone` (idx), `ip_address` (idx), `context` (JSON), `created_at` (idx). Types: `otp_failed`, `otp_locked`, `rate_limited`, `blocked_phone_attempt`, `duplicate_vote_attempt`, `captcha_failed`, `high_ip_vote_volume`, `admin_login_failed`.

### Framework tables
`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.

## How a vote is written (concurrency)

```
BEGIN
  SELECT … FROM vote_verifications WHERE id=? FOR UPDATE      -- single-use token
  INSERT INTO voters … ON DUPLICATE KEY UPDATE …              -- atomic upsert by phone
  SELECT … FROM voters WHERE phone=? FOR UPDATE               -- serialise this phone
  SELECT EXISTS(votes for voter per current rule)             -- rule check under lock
  INSERT INTO votes (…, scope_key)                            -- unique index = final guard
  UPDATE competition_participants SET vote_count = vote_count + 1
  UPDATE vote_verifications SET consumed_at = NOW()
  INSERT INTO vote_audit_logs …
COMMIT
-- after commit: bump the leaderboard cache version (Redis)
```
