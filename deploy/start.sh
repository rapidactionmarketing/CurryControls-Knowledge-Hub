#!/usr/bin/env bash
set -e
cd /app
mkdir -p "${ANALYTICS_DATA_DIR:-/data/analytics}" "${CONTACT_DATA_DIR:-/data/contact}"
if [ -n "$DATABASE_URL" ]; then
  echo 'creating/updating database tables'
  pnpm --filter @workspace/db run push || echo 'db push failed; the API falls back to file storage'
fi
# Contact-form mail settings created on the cPanel host live on the private
# volume (/data/smtp.env, mode 600), not in the image or in Git. Settings made
# in Coolify win: the file is used only while SMTP_HOST is unset there.
if [ -z "$SMTP_HOST" ] && [ -f /data/smtp.env ]; then
  set -a; . /data/smtp.env; set +a
  echo "[mail] using contact-form mailbox settings from /data/smtp.env"
fi
# Notifications go to the site mailbox itself unless CONTACT_TO is set.
if [ -z "$CONTACT_TO" ] && [ -n "$SMTP_USER" ]; then export CONTACT_TO="$SMTP_USER"; fi
echo 'starting api-server on :8080'
env NODE_ENV=production PORT=8080 node --enable-source-maps artifacts/api-server/dist/index.mjs &
caddy run --config /app/deploy/Caddyfile --adapter caddyfile &
# Publish the built site to the cPanel host (currycontrols.com stays hosted there).
# Off unless DEPLOY_TO_CPANEL=true and the CPANEL_* (or HOSTING_COM_CPANEL_*) settings are present.
if [ "$DEPLOY_TO_CPANEL" = "true" ]; then
  (cd /app/artifacts/currycontrols && node scripts/deploy-cpanel.mjs --skip-build) \
    && echo '[deploy] cPanel publish finished' || echo '[deploy] cPanel publish FAILED (site on cPanel unchanged or partial; see above)'
fi
# exit (so the orchestrator restarts us) as soon as any process dies
wait -n
exit 1
