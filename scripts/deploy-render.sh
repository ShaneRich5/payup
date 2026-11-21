#!/usr/bin/env bash
# Deploy Payup to Render with its database on Neon.
#
# Points the Render service at the Neon branch (DB_URL), makes sure APP_KEY
# and APP_URL are set, triggers a deploy and waits until it's live. The image
# runs migrations on start, so a successful deploy means the schema is current.
#
# One-time setup:
#   1. Render dashboard → New → Blueprint → this repo (reads render.yaml).
#      Leave DB_URL and APP_KEY blank there; this script sets them. The very
#      first deploy fails without them, which is expected.
#   2. Render API key: Account settings → API Keys.
#   3. Neon API key: Neon console → Account settings → API keys.
#
# Usage:
#   RENDER_API_KEY=rnd_... NEON_API_KEY=napi_... scripts/deploy-render.sh
#
# Optional:
#   RENDER_SERVICE_NAME  Render service name (default: payup)
#   NEON_PROJECT_ID      default: projectId in .neon
#   NEON_BRANCH          default: production (not .neon's branch, which is
#                        whatever you last checked out for local dev)
#   NEON_DATABASE        default: neondb
#   NEON_ROLE            default: neondb_owner
#   APP_URL              set or replace APP_URL (default: the onrender.com URL, first run only)
#   SKIP_DEPLOY=1        only sync the environment variables

set -euo pipefail

RENDER_API="https://api.render.com/v1"
RENDER_SERVICE_NAME="${RENDER_SERVICE_NAME:-payup}"
NEON_DATABASE="${NEON_DATABASE:-neondb}"
NEON_ROLE="${NEON_ROLE:-neondb_owner}"

cd "$(dirname "$0")/.."

fail() { echo "error: $*" >&2; exit 1; }
step() { echo "==> $*"; }

for tool in curl node npx; do
    command -v "$tool" > /dev/null || fail "$tool is required"
done
[ -n "${RENDER_API_KEY:-}" ] || fail "set RENDER_API_KEY"
[ -n "${NEON_API_KEY:-}" ] || fail "set NEON_API_KEY"

# Read one field from a JSON document on stdin: json_field 'path.to.field'
json_field() {
    node -e '
        let input = "";
        process.stdin.on("data", (chunk) => (input += chunk)).on("end", () => {
            const value = process.argv[1].split(".").reduce((node, key) => node?.[key], JSON.parse(input));
            process.stdout.write(value == null ? "" : String(value));
        });
    ' "$1"
}

# render METHOD PATH [JSON_BODY] — prints the body; fails on HTTP errors.
render() {
    local args=(-fsS -X "$1" "$RENDER_API$2" -H "Authorization: Bearer $RENDER_API_KEY" -H "Accept: application/json")
    [ $# -ge 3 ] && args+=(-H "Content-Type: application/json" --data "$3")
    curl "${args[@]}"
}

# Prints the HTTP status of a GET without failing on 404.
render_status() {
    curl -sS -o /dev/null -w '%{http_code}' "$RENDER_API$1" -H "Authorization: Bearer $RENDER_API_KEY"
}

set_env() {
    local body
    body=$(node -e 'process.stdout.write(JSON.stringify({ value: process.argv[1] }))' "$2")
    render PUT "/services/$SERVICE_ID/env-vars/$1" "$body" > /dev/null
    echo "    set $1"
}

# --- Neon -------------------------------------------------------------------

if [ -f .neon ]; then
    NEON_PROJECT_ID="${NEON_PROJECT_ID:-$(json_field projectId < .neon)}"
fi
NEON_BRANCH="${NEON_BRANCH:-production}"
[ -n "${NEON_PROJECT_ID:-}" ] || fail "set NEON_PROJECT_ID (no .neon file found)"

step "Fetching the Neon connection string (branch: $NEON_BRANCH)"
DB_URL=$(npx --yes neonctl@2 connection-string "$NEON_BRANCH" \
    --project-id "$NEON_PROJECT_ID" \
    --database-name "$NEON_DATABASE" \
    --role-name "$NEON_ROLE" \
    --api-key "$NEON_API_KEY")
case "$DB_URL" in
    postgres*://*) ;;
    *) fail "unexpected output from neonctl: $DB_URL" ;;
esac

# --- Render -----------------------------------------------------------------

step "Finding Render service \"$RENDER_SERVICE_NAME\""
services=$(render GET "/services?name=$RENDER_SERVICE_NAME&limit=20")
SERVICE_ID=$(printf '%s' "$services" | node -e '
    let input = "";
    process.stdin.on("data", (chunk) => (input += chunk)).on("end", () => {
        const match = JSON.parse(input).find((row) => row.service.name === process.argv[1]);
        process.stdout.write(match ? `${match.service.id} ${match.service.serviceDetails?.url ?? ""}` : "");
    });
' "$RENDER_SERVICE_NAME")
[ -n "$SERVICE_ID" ] || fail "no Render service named $RENDER_SERVICE_NAME; create it from render.yaml first"
SERVICE_URL="${SERVICE_ID#* }"
SERVICE_ID="${SERVICE_ID%% *}"
echo "    $SERVICE_ID $SERVICE_URL"

step "Syncing environment variables"
set_env DB_URL "$DB_URL"

if [ "$(render_status "/services/$SERVICE_ID/env-vars/APP_KEY")" != 200 ]; then
    # Generated once and never rotated here: changing it logs everyone out
    # and makes anything encrypted unreadable.
    set_env APP_KEY "base64:$(node -e 'process.stdout.write(require("crypto").randomBytes(32).toString("base64"))')"
fi

if [ -n "${APP_URL:-}" ]; then
    set_env APP_URL "$APP_URL"
elif [ "$(render_status "/services/$SERVICE_ID/env-vars/APP_URL")" != 200 ] && [ -n "$SERVICE_URL" ]; then
    set_env APP_URL "$SERVICE_URL"
fi

if [ "${SKIP_DEPLOY:-}" = 1 ]; then
    step "SKIP_DEPLOY=1, not deploying"
    exit 0
fi

# --- Deploy -----------------------------------------------------------------

step "Deploying"
DEPLOY_ID=$(render POST "/services/$SERVICE_ID/deploys" '{}' | json_field id)
[ -n "$DEPLOY_ID" ] || fail "Render did not return a deploy id"
echo "    deploy $DEPLOY_ID"

last=""
for _ in $(seq 1 120); do
    status=$(render GET "/services/$SERVICE_ID/deploys/$DEPLOY_ID" | json_field status)
    if [ "$status" != "$last" ]; then
        echo "    $status"
        last="$status"
    fi
    case "$status" in
        live)
            step "Live at ${APP_URL:-$SERVICE_URL}"
            exit 0
            ;;
        build_failed | update_failed | pre_deploy_failed | canceled | deactivated)
            fail "deploy $status; see the logs in the Render dashboard"
            ;;
    esac
    sleep 10
done

fail "deploy still $last after 20 minutes; check the Render dashboard"
