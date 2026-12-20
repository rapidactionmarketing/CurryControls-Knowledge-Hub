#!/usr/bin/env bash
set -e
cd /app
mkdir -p "${ANALYTICS_DATA_DIR:-/data/analytics}" "${CONTACT_DATA_DIR:-/data/contact}"
if [ -n "$DATABASE_URL" ]; then
  echo 'creating/updating database tables'
  pnpm --filter @workspace/db run push || echo 'db push failed; the API falls back to file storage'
fi
echo 'starting api-server on :8080'
env NODE_ENV=production PORT=8080 node --enable-source-maps artifacts/api-server/dist/index.mjs &
caddy run --config /app/deploy/Caddyfile --adapter caddyfile &
# exit (so the orchestrator restarts us) as soon as any process dies
wait -n
exit 1
