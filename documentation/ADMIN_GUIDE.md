# Admin guide

Sign in at **`/admin`**. What you see depends on your role's permissions.

| Role | Can |
|---|---|
| **Super Admin** | Everything, including admin users and role permissions |
| **Admin** | Participants, voting controls, voters, votes, settings, reports, audit logs |
| **Moderator** | View voters and votes, investigate suspicious activity, block numbers, invalidate votes |
| **Analyst** | Read-only dashboard, leaderboard, participants and reports (incl. exports without personal data) |

A Super Admin can change what each role can do under *Admin users → Roles & permissions*.

## First steps
1. Sign in with the seeded Super Admin, open *Profile & security*, change the password and **set up two-factor authentication**.
2. Create named accounts for your team under *Admin users*. Don't share accounts.
3. Check the participant logos. The official logos are pre-loaded; replace any of them under *Participants → Edit → Logo*.
4. Review *Settings & voting*: dates, rules, messages, terms.

## Voting controls (*Settings & voting*)

| Control | Effect |
|---|---|
| **Global voting switch** / *Disable voting* | All vote buttons are disabled and new OTP requests and submissions are rejected. Existing votes and the leaderboard are unaffected. Visitors see the *closed message* |
| **Pause / Resume** | A temporary stop that shows the *paused message* |
| **Voting starts / ends** (Dhaka time) | Before the start, visitors see a countdown and the *not started* message. After the end, voting closes automatically, and within a minute the competition is marked *ended* and final ranks are stored |
| **End competition** | Closes voting permanently (status *ended*) |
| **Competition status** | `draft` hides the competition, `archived` closes it |
| **Per-participant switch** | *Participants* table toggle, or *Edit → Voting enabled*. The participant stays visible with its votes, but its button is disabled. Other participants are unaffected |

Every change is recorded in *Audit logs*.

### Voting rules
- **One vote per phone number per competition** (default): each verified number can vote once in total.
- **One vote per phone number per participant**: each verified number can vote once for each participant.
- **Require SMS OTP**, **Require email**, **Number CAPTCHA** (voters type a 4-digit number from a distorted image; built in), **Cloudflare Turnstile** (needs server keys).
- **Current launch setup:** SMS OTP is **off**, email is **optional**, and the Number CAPTCHA is **on**. Turn OTP on once an SMS gateway is configured (see INSTALLATION.md). While OTP is off, phone numbers aren't proven to belong to the voter, so watch *Suspicious activity* closely.
- Changing rules never deletes votes.

### Leaderboard
Make it public or hidden, show or hide vote counts (ranks stay visible), and set the refresh interval. *Leaderboard → Save rank snapshot* resets the baseline for the ▲/▼ indicators (also done automatically every hour). *Recount votes* rebuilds every counter from the votes table. It's safe to run at any time.

## Participants
- **Create / edit:** name, category, description, website, display order (lower comes first), logo (PNG/JPG/WebP ≤ 2 MB), active, voting enabled, featured on the homepage.
- **Inactive:** hidden from the public site.
- **Archive:** hidden and removed from the leaderboard, but **every vote is preserved**. Restore at any time from the *Archived* filter. Participants are never permanently deleted.

## Voters
Search by name, phone or email. Filter by verification status and registration date. Click a voter to see their details, OTP history and votes. With *voters.view_sensitive* you see full contact details, and each view is logged.

**Blocking a number** stops it from requesting codes or voting. You can set an expiry. Blocking does **not** change existing votes, so invalidate those separately if needed. *Export voters* (CSV/Excel) requires *voters.export*.

## Votes
Filter by participant, voter, status, date or IP. Open a vote to see its details and audit history. **Invalidate** a fraudulent vote with a reason. The vote is kept with status *invalidated*, removed from all counts immediately, and the action is logged with your name, the time, and the previous and new status. Votes can't be deleted.

## Suspicious activity
Shows the last 7 days of automatic flags: wrong or locked OTPs, rate-limit hits, blocked-number attempts, duplicate vote attempts, CAPTCHA failures, high vote volume from one IP, and failed admin logins. It also lists IPs with multiple votes; click one to see those votes. Shared networks (mobile carriers, offices) can produce legitimate clusters, so look for patterns (same participant, burst timing, unverified numbers) before invalidating anything.

## Reports
Voting trend (daily valid and invalidated), hourly activity, votes by category, newly verified voters, and a full participant table. Exports: participants, categories, daily, votes (personal data masked unless permitted) and voters, as CSV or Excel. Every export is logged.

## Troubleshooting
| Symptom | Check |
|---|---|
| Voters don't receive codes | *Settings* shows the SMS driver (`log` never sends). Check `sms_delivery_logs`, the queue worker and the provider balance |
| "Voting is closed" unexpectedly | Global switch, status, start and end dates (Dhaka time), the participant's switch |
| Leaderboard looks stale | It refreshes every N seconds (Settings). Run *Recount votes* if counts look wrong |
| An admin can't see a page | Their role lacks the permission (*Admin users → Roles & permissions*) |
