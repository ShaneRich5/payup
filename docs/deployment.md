# Deployment

How production is set up and run: a Render web service at `payup.devcorestudios.com`, with the database on Neon and receipt photos on Cloudflare R2. How a change gets there, and how releases are tagged and rolled back, is in [`releasing.md`](releasing.md).

This replaces the 2026-11-08 plan of a Dokku app on the shared DigitalOcean droplet with Supabase Postgres. [`decisions.md`](decisions.md) compares the two.

## What it costs

| Item | Monthly cost | Notes |
| --- | --- | --- |
| Render web service | $7 | Starter plan, so it stays awake for the mobile app and the scheduler. The free plan sleeps after 15 idle minutes and takes about a minute to wake. |
| Resend | $0 | Free tier, sending from `devcorestudios.com`. |
| Neon Postgres | $0 | Free plan, `production` branch. |
| Cloudflare R2 | $0 | Receipt photos. Free up to 10 GB. |
| Sentry | $0 | Free tier, server and browser errors. |
| TLS certificate | $0 | Issued by Render for the custom domain. |
| Domain | already paid | `devcorestudios.com`, DNS at Namecheap. |
| Claude API (receipt scans) | about $0.30 | About 1.5¢ a scan on Sonnet 5. Set a spend limit in the Anthropic Console. |

**Total: under $8 a month.**

Not needed yet, so not paid for: a queue worker or Redis.

## Shape

```
Browser  ·  (2027) Expo app → /api/v1
  │ HTTPS
  ▼
Render web service "payup" (Docker, Virginia)
  └─ FrankenPHP: Laravel + built React
       │                 │                 │                 │
       ▼                 ▼                 ▼                 ▼
  Neon Postgres     Cloudflare R2      Anthropic API       Sentry
  production branch receipt photos     receipt scans
  (us-east-1)       (private bucket)
```

The container holds no state: logs go to stderr, sessions and cache are in Postgres, and receipt photos are in R2. Render's disk is wiped on every deploy, so nothing may be written to it that has to survive one.

## How the image runs

The `Dockerfile` builds on `dunglas/frankenphp` (PHP 8.5, Alpine):

- **Frontend build:** it runs in a stage with PHP and `vendor/`, because Wayfinder's Vite plugin calls `php artisan wayfinder:generate`.
- **Sentry in the browser:** `VITE_SENTRY_DSN` is a build arg, because Vite bakes it into the bundle.
- **FrankenPHP's file capability is stripped:** Render can't run the binary with it set (#97).
- **Upload limits:** PHP's are raised to 20 MB per file and 24 MB per request, above the app's 10 MB receipt limit (#98).
- **On start:**
  - The container caches config (`php artisan optimize`) at start rather than build time, because environment variables only exist at runtime.
  - It runs `php artisan migrate --force`. Set `RUN_MIGRATIONS=false` once there's more than one instance, and migrate from a pre-deploy command instead.
  - With `RUN_SCHEDULER=true` it runs `php artisan schedule:work` in the background, which runs the jobs in `routes/console.php`. A Render cron job would build the image a second time on every deploy. The jobs use `onOneServer`, so overlapping containers don't run one twice. A job due at the moment the container restarts is skipped until its next turn.
  - It serves `public/` with `frankenphp php-server` on `$PORT`.
- **Health check:** the image and Render both check `/up`.

## Configuration

`render.yaml` is the source of truth for the service and its environment. Values marked `sync: false` there are secrets: set them in the Render dashboard, never in the file.

| Variable | Value | Why |
| --- | --- | --- |
| `APP_URL` | `https://payup.devcorestudios.com` | Also the passkey relying party ID, so passkeys only work on this host. |
| `APP_KEY` | secret | Generated once by `scripts/deploy-render.sh`. Never rotate it casually: everyone is logged out and anything encrypted becomes unreadable. |
| `DB_URL` | secret | Neon's direct (unpooled) connection string for the `production` branch. Set by `scripts/deploy-render.sh`. Traffic is low enough not to need the pooler. |
| `SESSION_DRIVER`, `CACHE_STORE` | `database` | No Redis. |
| `QUEUE_CONNECTION` | `sync` | There's no worker, so anything queued runs inline instead of piling up unprocessed. |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` | Resend over SMTP | Port 2465 is Resend's implicit-TLS port that Render's free plan doesn't block. |
| `MAIL_PASSWORD` | secret | A Resend API key with sending access only. Without it, password resets and reminders fail. |
| `REGISTRATION_INVITE_CODE` | secret | Needed to sign up on the web or in the app. Blank lets anyone in. Use a long random value (`openssl rand -hex 8`), because the web form has no rate limit. |
| `RUN_SCHEDULER` | `true` | See [How the image runs](#how-the-image-runs). |
| `OCR_DRIVER` | `anthropic` | The default everywhere else is `fake`, so local and CI runs never spend money. |
| `ANTHROPIC_API_KEY` | secret | |
| `RECEIPTS_DISK` | `r2` | Plus `R2_BUCKET`, `R2_ENDPOINT` (`https://<account id>.r2.cloudflarestorage.com`), `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`. Without them every scan fails when it saves the photo. |
| `SENTRY_LARAVEL_DSN`, `VITE_SENTRY_DSN` | secret | Default PII is off and there's no session replay, because the pay page shows people's payment handles. |

A new environment variable has to be in `render.yaml` and set in the dashboard **before** the PR that needs it merges, because the deploy starts on merge. See the checklist in [`releasing.md`](releasing.md#before-merging).

## First-time setup

The service exists already. These steps are for rebuilding it from nothing.

1. **Neon.**
   - Create the project in AWS us-east-1, the closest region to Render's Virginia.
   - Its default branch is `production`.
   - Develop on your own branch, never `production`: `neon checkout dev && neon env pull` fills in `.env` from `.env.neon.example`'s layout.
2. **R2.**
   - Create a private bucket for receipt photos.
   - Create an API token with Object Read & Write on that bucket only.
3. **Render.**
   - Go to Dashboard → New → Blueprint → this repo. It reads `render.yaml`.
   - Leave `DB_URL` and `APP_KEY` blank. The first deploy fails without them; that's expected.
   - Fill in the other secrets.
4. **Point the service at Neon** and deploy:

   ```sh
   RENDER_API_KEY=rnd_... NEON_API_KEY=napi_... scripts/deploy-render.sh
   ```

   The script:
   - fetches the `production` branch's connection string and sets `DB_URL`;
   - generates `APP_KEY` if it isn't set;
   - sets `APP_URL` to the `onrender.com` URL on the first run;
   - then deploys and waits until the service is live.

   `SKIP_DEPLOY=1` only syncs the variables. Run it again whenever the Neon connection string changes.
5. **DNS.** Add a `CNAME` for `payup` pointing at the service's `*.onrender.com` hostname at Namecheap. Then set `APP_URL` to `https://payup.devcorestudios.com`: either in the dashboard, or with `APP_URL=... SKIP_DEPLOY=1 scripts/deploy-render.sh`.
6. **Check it.**
   - `/up` returns 200.
   - Register, scan a real receipt, and check the photo shows on the saved bill.
   - Add an uptime check against `/up`.

## Day to day

| Task | How |
| --- | --- |
| Deploy | Merge to `main`. Render builds the image and deploys it. |
| Roll back | Render → the service → **Events** → an earlier deploy → **Rollback**, then revert on `main`. See [`releasing.md`](releasing.md#rolling-back). |
| Logs | Render → the service → **Logs**. Errors also go to Sentry. |
| Change a secret | Render → the service → **Environment**. Saving restarts the service. |
| Run an artisan command | Render → the service → **Shell**. |
| Change the invite code | Change `REGISTRATION_INVITE_CODE`. Existing accounts aren't affected. |
| Restore the database | From Neon's restore history, in the Neon console. |

Migrations run on every deploy, and a rollback doesn't undo them. Keep each release's migrations additive, and drop or rename columns in a later release.

## Backups

No separate backup job runs. The only copy of the data is Neon's restore history, whose window depends on the plan, so check it in the Neon console. Move to a paid Neon plan for a longer window before other people's data is in it.

Receipt photos in R2 have no backup. They're a convenience: a bill keeps its items and amounts without them.

## Known gaps

- **Client IPs can be spoofed.** `trustProxies(at: '*')` in `bootstrap/app.php` lets a client set its own IP through `X-Forwarded-For`. That gets around every per-IP rate limit, including Fortify's login limit. Trust only Render's proxy addresses instead.

## After this

- **Alpha (2027):**
  - the Expo app against `/api/v1`, with its own Sentry project (`@sentry/react-native`).
- **Beta:**
  - a staging service on its own Neon branch ([#15](https://github.com/ShaneRich5/payup/issues/15));
  - deploys that wait for CI ([#3](https://github.com/ShaneRich5/payup/issues/3));
  - a paid Neon plan.

The GHCR image workflow (`.github/workflows/build-images.yml`) and the Dokku issues ([#31](https://github.com/ShaneRich5/payup/issues/31)–[#33](https://github.com/ShaneRich5/payup/issues/33)) come from the Dokku plan. Render builds its own image from the `Dockerfile`, so neither is used by production.
