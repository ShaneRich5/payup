# Deployment plan

How to put the rebuilt app into production as cheaply as possible: a Dokku app on the DigitalOcean droplet that already hosts other projects, with Supabase as the database. Written 2026-11-08 for the first deployment, while the only users are Shane and his wife.

## What it costs

| Item | Monthly cost | Notes |
| --- | --- | --- |
| DigitalOcean droplet | already paid | Shared with the other apps. Payup needs roughly 300–500 MB of its RAM. |
| Supabase Free | $0 | 500 MB database. Pauses after 7 days without activity. No backups. |
| Cloudflare R2 (backups) | $0 | Free up to 10 GB. A nightly dump of this database is a few hundred KB. |
| TLS certificate | $0 | Let's Encrypt, through the Dokku plugin. |
| Domain | already paid | `devcorestudios.com` |
| Uptime check | $0 | UptimeRobot or Better Stack free tier. |
| Claude API (receipt scans) | about $0.30 | About 1.5¢ a scan on Sonnet 5. Set a spend limit in the Anthropic Console. |

**Total on top of what you already pay: under $1 a month.**

Not needed yet, so not paid for: a queue worker, Redis, file storage (receipt photos are scanned and thrown away), a mail service, or DigitalOcean droplet backups (the container holds no data, so rebuilding it is just a redeploy).

## Shape

```
Browser
  │ HTTPS
  ▼
DigitalOcean droplet (shared)
  └─ Dokku nginx ── Let's Encrypt
       ├─ payup-v2   (this app, one container, memory-capped)
       ├─ other app
       └─ other app
  │ Postgres over TLS (session pooler, port 5432)
  ▼
Supabase Free (same region as the droplet)

Host cron on the droplet ── nightly pg_dump ──▶ Cloudflare R2
```

The container is stateless: logs go to stderr, and sessions and cache are stored in Postgres. Nothing on the droplet needs backing up.

## 1. Code changes before the first deploy

The image build has been failing on `main` since September, so these come first.

- [ ] **Fix the Docker build.**
  - [ ] Drop `postcss.config.js` from the `COPY` line in the frontend stage. The file doesn't exist, and this is the current CI failure.
  - [ ] Build the frontend in a stage that has PHP and `vendor/`. Wayfinder's Vite plugin runs `php artisan wayfinder:generate`, and the generated `resources/js/{actions,routes,wayfinder}` folders are gitignored, so the Node-only stage will fail as soon as the `COPY` is fixed.
- [x] **Install `pdo_pgsql`.** Installed alongside `pdo_sqlite`, which local runs and tests still use.
- [ ] **Replace `php -S`.** That's PHP's development server, which handles one request at a time. Use FrankenPHP's `php-server` (no Composer change needed) or nginx + php-fpm.
- [ ] **Cache config at container start, not at build time.** Environment variables only exist at runtime. Start with `php artisan optimize && <server>`.
- [x] **Add `.env` to `.dockerignore`.** A local `docker build` used to copy your `.env`, including your Anthropic key, into the image.
- [ ] **Trust Dokku's proxy.** Add `$middleware->trustProxies(at: '*');` in `bootstrap/app.php`. Dokku's nginx terminates TLS, so without this Laravel builds `http://` links and redirects. Trusting all proxies is safe because the container can only be reached through Dokku's nginx.
- [ ] **Add `app.json`** so Dokku runs migrations before switching traffic, and only switches once the new container answers:

  ```json
  {
      "scripts": {
          "dokku": {
              "predeploy": "php artisan migrate --force"
          }
      },
      "healthchecks": {
          "web": [
              { "type": "startup", "name": "up", "path": "/up", "attempts": 5 }
          ]
      }
  }
  ```

- [ ] Run the image locally against a Supabase connection once (`docker build` + `docker run --env-file`) before going near the droplet.

## 2. Supabase (one time)

1. **Find the droplet's region**, then create the Supabase project in the nearest region. Every page load makes several queries, so a cross-country round trip adds up fast. On the droplet: `curl -s http://169.254.169.254/metadata/v1/region`.
2. **Use a generated password made of letters and digits only**, so it never needs URL-encoding. Store it in your password manager.
3. **Turn off the Data API** (Project Settings → Data API). Laravel connects straight to Postgres and doesn't use it. Tables Laravel creates in `public` have no row-level security, so if the API is left on, the data is only protected by nobody using the public anon key.
4. **Copy the connection details** from **Connect → Session pooler**:
   - Use the session pooler because it works over IPv4. The direct connection is IPv6-only unless you pay for the IPv4 add-on.
   - Avoid the transaction pooler (port 6543). It doesn't play well with the prepared statements Laravel's PDO driver uses.
5. **Optional:** under Database → Network restrictions, allow only the droplet's IP and your home IP.
6. **Check the Postgres major version** (`select version();`). The backup container has to match it.

## 3. Backups to R2 (one time, shared by every app on the droplet)

Supabase Free has no backups, so a nightly `pg_dump` runs from the droplet's host cron. One script serves every project; each app adds one env file and one crontab line.

1. **Create the bucket and token.** Create an R2 bucket (for example `devcore-backups`) with a lifecycle rule that deletes objects after 30 days. Then create an R2 API token scoped to that bucket.
2. **Install rclone.** On the droplet: `apt install rclone`, then `rclone config` with the remote name `r2`, storage type S3 and provider Cloudflare.
3. **Store the connection details.** Create `/opt/backups/payup.env` (`chmod 600`, owned by root):

   ```
   PGHOST=<pooler host from Supabase>
   PGPORT=5432
   PGDATABASE=postgres
   PGUSER=postgres.<project-ref>
   PGPASSWORD=<password>
   PGSSLMODE=require
   ```

4. **Add the script** at `/opt/backups/pg-backup.sh` (`chmod 700`):

   ```sh
   #!/bin/sh
   # Usage: pg-backup.sh <app-name>  (reads /opt/backups/<app-name>.env)
   set -eu
   name="$1"
   stamp=$(date -u +%Y-%m-%dT%H%M)
   docker run --rm --env-file "/opt/backups/$name.env" postgres:17-alpine \
       pg_dump --schema=public --no-owner --format=custom \
       | rclone rcat "r2:devcore-backups/$name/$name-$stamp.dump"
   ```

   - Match `postgres:17-alpine` to the major version from step 2.6.
   - `--schema=public` dumps only Laravel's tables, not Supabase's own `auth` and `storage` schemas.

5. **Schedule it** with `crontab -e`:

   ```
   15 3 * * * /opt/backups/pg-backup.sh payup >> /var/log/pg-backup.log 2>&1
   ```

6. **Do one test restore**, into a local Postgres rather than Supabase. An untested backup isn't a backup:

   ```sh
   pg_restore --no-owner --clean --if-exists -d postgresql://localhost/payup_restore payup-<stamp>.dump
   ```

The nightly dump should also count as database activity and stop the free project from pausing, but don't rely on that. If the app goes unused for a week, check the Supabase dashboard. Restoring a paused project is one click and takes a few minutes.

## 4. Droplet prep (one time, check before adding a new app)

Most of this is probably already done for the existing apps; tick off what is.

- [ ] **Headroom.** Run `free -h` and `docker stats --no-stream`. Payup needs about 300–500 MB at runtime, and more while Dokku builds the image.
- [ ] **Swap.** Add a 2 GB swap file if there isn't one. A Vite and Composer build on a shared 2–4 GB box is the most likely cause of a failed deploy.
- [ ] **Docker log rotation.** Set it in `/etc/docker/daemon.json` so one chatty app can't fill the disk for all of them: `{"log-driver": "json-file", "log-opts": {"max-size": "10m", "max-file": "3"}}`. Restarting Docker restarts every app, so do it at a quiet time.
- [ ] **Firewall and updates.** `ufw` should allow only 22, 80 and 443, and `unattended-upgrades` should be on.
- [ ] **Let's Encrypt plugin.** Check the `dokku-letsencrypt` plugin is installed: `dokku plugin:list`.

## 5. Create the app and deploy

The old app is still live at `payup.devcorestudios.com` on this droplet. Deploy the rebuild next to it as a separate app on a temporary subdomain, check it works, then move the domain across (step 6).

Run `dokku apps:list` first. The commands below call the new app `payup-v2` in case the old one already uses `payup`; you can rename it after the cutover with `dokku apps:rename`.

**On the droplet:**

```sh
dokku apps:create payup-v2
dokku git:set payup-v2 deploy-branch main   # Dokku deploys `master` by default
dokku resource:limit --memory 512m payup-v2 # so one app can't starve the others
dokku domains:set payup-v2 next.payup.devcorestudios.com
dokku ports:set payup-v2 http:80:8000

dokku config:set --no-restart payup-v2 \
    APP_NAME=Payup APP_ENV=production APP_DEBUG=false \
    APP_KEY='<php artisan key:generate --show>' \
    APP_URL=https://next.payup.devcorestudios.com \
    DB_CONNECTION=pgsql DB_HOST='<pooler host>' DB_PORT=5432 \
    DB_DATABASE=postgres DB_USERNAME='postgres.<project-ref>' \
    DB_PASSWORD='<password>' DB_SSLMODE=require \
    LOG_CHANNEL=stderr LOG_LEVEL=info \
    SESSION_DRIVER=database SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database QUEUE_CONNECTION=sync \
    MAIL_MAILER=log \
    OCR_DRIVER=anthropic ANTHROPIC_API_KEY='<key>' ANTHROPIC_OCR_MODEL=claude-sonnet-5 \
    RECEIPTS_DISK=local \
    SENTRY_LARAVEL_DSN='<dsn>' SENTRY_ENVIRONMENT=production SENTRY_TRACES_SAMPLE_RATE=0.1

# Browser error reporting is baked in by Vite at build time, so it is a build arg, not runtime config
dokku docker-options:add payup-v2 build '--build-arg VITE_SENTRY_DSN=<dsn>'
```

A few of those settings deserve a note:

- `QUEUE_CONNECTION=sync`: there is no worker, so anything queued in the future runs inline rather than piling up in the `jobs` table unprocessed.
- `SENTRY_*`: server errors go to Sentry from `bootstrap/app.php`, browser errors from `resources/js/lib/sentry.ts`. Default PII is off and there is no session replay, because the pay page shows people's payment handles. Run `dokku run payup-v2 php artisan sentry:test` once after the first deploy.
- `RECEIPTS_DISK`: scanned receipt photos are kept with their bills, on a private disk. The container's filesystem is thrown away on every deploy, so on `local` they need a persistent volume: `mkdir -p /var/lib/dokku/data/storage/payup-v2 && chown -R 82:82 /var/lib/dokku/data/storage/payup-v2` (82 is `www-data` in the Alpine image), then `dokku storage:mount payup-v2 /var/lib/dokku/data/storage/payup-v2:/app/storage/app/private`. Back that folder up with the database. To keep the host stateless instead, use the `r2` disk (Cloudflare R2, a private bucket): set `RECEIPTS_DISK=r2`, `R2_BUCKET`, `R2_ENDPOINT` (`https://<account id>.r2.cloudflarestorage.com`), `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`. The key needs Object Read & Write on that bucket only.
- **Scheduler**: unattached receipt photos are pruned daily by `model:prune` (`routes/console.php`). Nothing runs the scheduler yet, so add `"cron": [{"command": "php artisan schedule:run", "schedule": "* * * * *"}]` to `app.json` when that file is added.
- `MAIL_MAILER=log`: password-reset and verification emails go to the log, which is fine for two users. Fix a lockout with `dokku run payup-v2 php artisan tinker`. When friends join, switch to Resend's or Postmark's SMTP. Both have free tiers, and SMTP needs no new Composer package.

**DNS:** add an `A` record for `next.payup.devcorestudios.com` pointing at the droplet.

**From your machine:**

```sh
git remote add dokku dokku@<droplet-ip>:payup-v2
git push dokku main
```

**Back on the droplet**, once the first deploy succeeds:

```sh
dokku letsencrypt:set payup-v2 email <your-email>
dokku letsencrypt:enable payup-v2
dokku letsencrypt:cron-job --add   # once per droplet; renews every app's certificate
```

Register both accounts, scan a real receipt, then add an uptime check against `https://next.payup.devcorestudios.com/up`.

**Why `git push` and not the GHCR images CI builds:**

- It's the fewest moving parts: no registry login on the droplet and no CI dependency.
- The cost is that Dokku builds on the shared droplet, which is what the swap is for.
- Switch to `dokku git:from-image` with the CI-built image when deploys move into CI ([#3](https://github.com/ShaneRich5/payup/issues/3)). That takes builds off the droplet entirely.
- The repo is private, so if you do switch, watch GitHub Packages' free allowance (500 MB storage, 1 GB transfer a month) and prune old image versions.

## 6. Cut over from the old app

The old app has no data to migrate, so the rebuild starts clean. Settle whether to keep this subdomain first (see [`decisions.md`](decisions.md)).

```sh
dokku domains:remove <old-app> payup.devcorestudios.com
dokku domains:set payup-v2 payup.devcorestudios.com
dokku config:set payup-v2 APP_URL=https://payup.devcorestudios.com
dokku letsencrypt:enable payup-v2
dokku ps:stop <old-app>          # keep it for two weeks, then: dokku apps:destroy <old-app>
```

Expect about a minute of downtime between the first and fourth commands. Point the uptime check at the real domain.

## Day to day

| Task | Command |
| --- | --- |
| Deploy | `git push dokku main` |
| Roll back | `git push dokku <good-sha>:refs/heads/main --force` |
| Logs | `dokku logs payup-v2 -t` |
| Tinker / artisan | `dokku run payup-v2 php artisan <command>` |
| Change a secret | `dokku config:set payup-v2 KEY=value` (restarts the app) |
| Restore a backup | `rclone copy r2:devcore-backups/payup/<file> .` then `pg_restore --no-owner --clean --if-exists -d "<supabase session-pooler URL>" <file>` |

Migrations run on every deploy, so a rollback doesn't undo a schema change. Make migrations that drop or rename columns their own deploy.

## Sharing the droplet and Supabase with other projects

- **Droplet.** Each project gets its own Dokku app, memory limit, and line in the backup crontab. Deploy one app at a time so two builds don't compete for RAM. JVM apps also need an explicit `-Xmx`, or they size their heap against the whole droplet.
- **Supabase.** The free plan allows **two active free projects per account**, so payup and one other project use up the allowance. When a third project needs a database, the options are:
  - **One free Supabase project with a schema per app**, each app with its own Postgres role. This needs `search_path` driven by an env var, because `config/database.php` currently hardcodes `public`.
  - **Supabase Pro at $25 a month.** It includes compute for one project, and each extra project costs roughly $10 a month.
  - **The Dokku Postgres plugin on the droplet** for low-stakes apps. It's free, but it uses droplet RAM and you own the backups.

  Decide when the third project actually arrives.

## After this

The alpha and beta steps are in the Hosting Architecture section of the Payup Notion page:

- **Alpha:** Sanctum API for the Expo app, a mail provider, and Sentry for the Expo app (`@sentry/react-native`, a separate Sentry project). Sentry for the web app is already in place.
- **Beta:**
  - a `payup-staging` Dokku app ([#15](https://github.com/ShaneRich5/payup/issues/15));
  - CI deploys ([#3](https://github.com/ShaneRich5/payup/issues/3));
  - an invite gate;
  - Supabase Pro once real users would notice a pause or a lost day of data.

## Open decisions

- **Domain:** keep `payup.devcorestudios.com`?
- **Registration:** leave it open? Until the beta invite gate exists, anyone who finds the URL can sign up and run receipt scans on your Anthropic key. The spend limit caps the damage. Turning off Fortify's registration feature after both accounts exist closes it.
