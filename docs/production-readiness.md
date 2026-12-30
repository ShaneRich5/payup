# Production readiness

Audit of the web app and `/api/v1` against the beta goal in the Codex master plan: run one sample bill through receipt scan → corrections → split → a signed-out payer's payment page, with totals that reconcile and no receipt details shown to the wrong people.

Audited on 2026-12-20 at `cd453bb` (`main`, after #136, #137, #140 and #141 merged). It builds on the API review in [#139](https://github.com/ShaneRich5/payup/issues/139) and the known gaps in [`deployment.md`](deployment.md).

Ranking: **blocker** = fix before anyone outside the owner's circle uses it; **should** = fix during the beta; **nice** = later.

## Summary

The application code is in good shape for a small beta. Money is integer cents with tested largest-remainder rounding, every owner resource is scoped, public links use 40-character random tokens, and payers only see their own items. The gaps are operational: mail, the scheduler, backups, the Laravel Cloud move, and a few hardening items.

| # | Gap | Rank | Who | Status |
| --- | --- | --- | --- | --- |
| 1 | No mail provider: password resets and reminders only reach the log | blocker | owner (Resend key) | configured in `render.yaml`; needs `MAIL_PASSWORD` set, then a test email |
| 2 | Scheduler never runs: receipt-photo prune, IP scrub, digests | blocker | code | runs in the web container (`RUN_SCHEDULER`); check once in production |
| 3 | Laravel Cloud environment not created; deploy docs describe Render | later | owner (account) | deferred: staying on Render for the beta; runbook below (#37) |
| 4 | Backups are only Neon's restore window | blocker before real users | owner (plan) | open |
| 5 | No security headers; token pages cacheable and indexable | should | code | **fixed in #143** |
| 6 | Sanctum tokens never expire | should | code | **fixed in #144** |
| 7 | Registration is open to anyone with the URL (spends the OCR key) | should | owner (code value) | invite code added; needs `REGISTRATION_INVITE_CODE` set |
| 8 | Receipt photos keep EXIF (including GPS) and it is sent to the OCR provider | should | code | open |
| 9 | OCR runs inline; 20-second request timeout and recoverable connection errors | should | code | open (#139 §5) |
| 10 | Public links never expire; preview links can only be deleted | nice | code | open |
| 11 | Browser Sentry events include the `/pay/{token}` URL | nice | code | fixed: redact pay/preview paths in errors, transactions, spans and breadcrumbs |
| 12 | Trusted-proxy setup must be re-checked on Laravel Cloud | should | owner + code | open |

## CI and checks

- `tests` workflow (Larastan, Pint, Pest with 80% coverage, Rector dry-run, `composer audit`, `npm audit --audit-level=high`) is **green on `main`** (`cd453bb`).
- Since #138, workflows run only on pushes to `main` or by hand. Pull requests get no automatic checks, so a PR must be run by hand (Actions → tests → Run workflow → the PR's branch) before merge. **Should:** decide whether that saving is worth merging unchecked code; deploys start on merge (#3).
- December 23 dependency audit: CommonMark 2.11.1 and es-toolkit 1.54.0 resolve newly reported advisories; both audits pass on the integration branch. The Dependabot gate fix (#136) and the Composer update (#137) have both merged, in the required order; dependency PRs are reviewed in the December 23 integration update.
- Local checks need PHP 8.5 (`composer.json` requires `^8.5`).

## Secrets

- History scanned with gitleaks 8.28.0 (checksum-verified release binary), 151 commits across all fetched refs on December 23: two hits, both placeholders in `.claude/skills/.../config.md` and `.cursor/skills/.../config.md` (`<your-aws-secret>`). **No real secrets committed.**
- No `.env` is tracked; `.env.*.example` files hold empty secrets.
- Production secrets live in the host's dashboard (`sync: false` in `render.yaml`).

## Configuration

- Production sets `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `SESSION_SECURE_COOKIE=true`, a private R2 disk for receipts and Sentry without default PII.
- `DB::prohibitDestructiveCommands()` and strong password rules (12+, mixed, symbols, uncompromised) apply in production.
- `.env.*.example` files default to `APP_DEBUG=true` and `LOG_LEVEL=debug`, which is right for local use. Laravel Cloud needs these set explicitly (see the runbook).
- `SESSION_ENCRYPT=false`: sessions are in the database and hold no secrets beyond Laravel's own. Nice to turn on.

## Authentication and authorization

- Web routes: everything except `/`, `/health`, `/up`, `preview/{token}`, `pay/{token}` and `pay/{token}/report-paid` is behind `auth` + `verified`.
- API: everything except `auth/token` and `auth/register` is behind `auth:sanctum`.
- Ownership: bills and receipt uploads use policies; recipients, payment methods, payment requests and preview links use `abort_unless(owner === user, 404)`. `exists` rules are scoped by `user_id`. Covered by tests for cross-user access.
- Rate limits: login, 2FA, passkeys, API token, register, receipt scans (10/min), owner writes, payment-request actions, public links (60/min, 15 misses/min per IP) and payer reports (5/min per IP and token).
- Email verification is a Fortify feature, but `User` does not implement `MustVerifyEmail`, so unverified users are not blocked. Good while there is no mail.
- **Should (6):** Sanctum tokens had `expiration => null`. Fixed in #144: 90-day default (`SANCTUM_EXPIRATION`), plus a daily `sanctum:prune-expired`. The mobile app must send people back to sign-in on a 401 (it does: see payup-mobile's readiness doc).
- **Should (7):** open registration. Anyone can sign up and run up to 10 scans a minute on the Anthropic key. Before sharing the URL widely: an invite code or allow-list, and a spend limit in the Anthropic Console.

## Guest and share links

What a signed-out payer gets at `pay/{token}`:

- **Token:** 40 random characters from `Str::random` (about 238 bits), separate from the ULID, unique-checked on create. Unguessable; misses are rate-limited per IP.
- **Shown:** bill title, owner's name, amount, paid so far, status, the payer's own items (with an "is shared" flag) and one extras line. `BuildPaymentRequestBreakdown` loads only that recipient's splits, so other people's names and amounts never reach the page. Payment handles disappear once the request is settled or cancelled.
- **Not shown:** the receipt photo (owner-only stream, `Gate::authorize('view')`), merchant, other recipients, the owner's email or other bills.
- **Revocation:** cancelling a request removes its breakdown and handles, but the page still loads with the status. A preview link is revoked by deleting it (404 afterwards).
- **Payer actions:** "I've paid" only records a report; it can never mark a request paid on its own.
- **Gap (5):** no security headers. The payment-method links already use `rel="noreferrer"`, but nothing else stopped the token-bearing URL leaking through `Referer`, shared caches or search engines. Fixed in #143: `Referrer-Policy: strict-origin-when-cross-origin` everywhere, `no-referrer` plus `noindex` and `Cache-Control: no-store` on the token pages, and `X-Content-Type-Options`, `X-Frame-Options`, `Permissions-Policy` and HSTS (production, HTTPS only).
- **Nice (10):** payment request links have no expiry. That is deliberate (a payer may open the link weeks later), but a settled or cancelled link could stop resolving after, say, 90 days.
- **Fixed (11):** browser reporting redacts `/pay/*` and `/preview/*` tokens throughout errors, transactions, spans and breadcrumbs before sending.

## Money math

- Every amount is an `int` `*_cents` column. No floats in storage or arithmetic (`intdiv`, largest remainder with ties broken by id).
- Splits are resolved once and stored, so a rounding change can't move old bills. Exact-amount splits can be less than the item (the owner absorbs the rest) but never more.
- `AllocateBillTotal` spreads tax, tip and modifiers in proportion to each person's items; the breakdown's extras line is the frozen request amount minus their items, so a payer's page always adds up to what they were asked for.
- Tests: `BillTotalAllocationTest` (including the $54 fixture), `BillItemSplitTest`, `BillModifierTest`, `PartialPaymentTest`, `PaymentRequestTest`.
- Open feature work, not a readiness gap: caps and shortfall (#51), bill-level modifiers per recipient (#28), multi-currency (#20, two decimal places assumed).

## Receipt uploads

- Validation: `image` (no SVG), 10 MB. PHP limits are 20 MB per file and 24 MB per request.
- Storage: private disk, per-user folder, random ULID file name, never publicly linked. Orphans are pruned daily **if the scheduler runs** (gap 2).
- **Should (8):** EXIF, including GPS, is stored as uploaded and sent to the OCR provider. Still open: the production Dockerfile installs neither GD nor Imagick. Re-encoding requires an image extension and orientation-aware handling across JPEG, PNG, GIF, BMP and WebP; do not silently discard orientation or narrow accepted formats. Strip it on upload once that runtime capability is provisioned, or at least on the clients. The mobile app re-encodes before upload (see its doc), the web upload does not.
- R2 photos have no backup. Acceptable: a bill keeps its items without them.

## OCR and third-party keys

- Claude through `laravel/ai`; `OCR_DRIVER=fake` everywhere except production, so tests and local runs never spend money.
- **Should (9):** the scan runs inside the request (`QUEUE_CONNECTION=sync`) with a 20-second per-request timeout (previously 90 seconds). Provider connection failures return a recoverable validation error; the browser offers retry or manual entry. Queue it once a worker exists. Confirm the host request limit exceeds this budget; SDK retries for rate limits/overload can add time.
- **Owner:** set a monthly spend limit on the Anthropic key; rotate it if it was ever shared.

## Security headers and CSRF

- CSRF: Laravel's default web middleware; the public `report-paid` form posts with the session's token.
- Headers: none before this audit (gap 5, fixed in #143).
- Content-Security-Policy: not added. Vite, Inertia and Sentry need a nonce-based policy; worth doing after the beta.

## Error monitoring

- Sentry (server and browser), PII off, no session replay, release names matched between both. Owner: confirm alerts reach an inbox.

## Data, migrations and backups

- Migrations run on container start (free plan); keep releases additive, as `deployment.md` says.
- **Blocker (4):** only Neon's restore window, whose length depends on the plan. Before other people's money data is in it: a paid Neon plan with a longer window, or a nightly `pg_dump` to R2 from the scheduler.
- Privacy promise: payer IPs and user agents are scrubbed after 90 days by `payup:scrub-payment-request-events`, which only happens once the scheduler runs (gap 2).

## Queues and mail

- **Blocker (1):** `MAIL_MAILER=log` in production. Password resets, reminders and digests never arrive, and the mobile app's "Forgot password" depends on it.
- `QUEUE_CONNECTION=sync`: nothing piles up, but slow work (OCR, mail) runs in the request.

## Deployment: Laravel Cloud

The beta stays on Render, which already works. Laravel Cloud (#37) is a later option; if it's picked up, the Dokku issues (#31–#33) and the GHCR image workflow are obsolete. A runbook for the move, all of it owner-only (accounts, billing, DNS, secrets):

1. Create the Cloud application from this repo and a `production` environment. Pick a region near the database.
2. Database: Laravel Cloud Postgres, or keep Neon by setting `DB_URL`. Decide whether to migrate data from the live app or start clean.
3. Build commands: `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build` (Wayfinder's Vite plugin needs PHP, which Cloud's build has). Deploy command: `php artisan migrate --force`.
4. Environment: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://payup.devcorestudios.com` (also the passkey relying party), `LOG_LEVEL=info`, `SESSION_SECURE_COOKIE=true`, `OCR_DRIVER=anthropic`, `ANTHROPIC_API_KEY`, `RECEIPTS_DISK` (Cloud object storage, kept private, or R2 with its four variables), `SENTRY_LARAVEL_DSN`, `VITE_SENTRY_DSN` (needed at build time), `SANCTUM_EXPIRATION` if 90 days isn't right.
5. Turn on the **scheduler** for the environment (fixes gap 2) and, once anything is queued, a queue worker with `QUEUE_CONNECTION=database` (or Cloud's queue).
6. Mail: a provider (Postmark, Resend or SES) with SPF, DKIM and DMARC on `devcorestudios.com` (gap 1).
7. Trusted proxies: Laravel's `trustProxies(at: '*')` trusts only the immediate peer. Behind Cloud's edge, check that `$request->ip()` is the real client (log it once) so per-IP limits can't be dodged or shared by everyone (gap 12).
8. Domain: point `payup` at Cloud only after `/up`, sign-in (including 2FA and passkeys), a receipt scan and a `pay/{token}` page work on the Cloud URL. Then retire the Render service and close #31–#33.

## What only the owner can do

- Mail provider account and DNS records (1).
- Create the Laravel Cloud app, environment, database, scheduler and secrets (2, 3); cut DNS over.
- Pick a backup plan and pay for it (4).
- Anthropic spend limit; decide on an invite gate (7).
- Run CI by hand on each PR before merging, and the end-to-end beta check on the deployed host: scan a real receipt, correct it, split it, open the pay link signed out, and confirm totals and that no receipt details show. No real payments.
