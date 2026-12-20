# Runs the CurryControls site (prerendered static files) and its analytics/contact API in one container.
FROM caddy:2-alpine AS caddy

FROM node:24-slim AS build
ENV PNPM_HOME=/pnpm PATH=/pnpm:$PATH CI=true
RUN corepack enable && corepack prepare pnpm@10 --activate
WORKDIR /app
COPY . .
RUN pnpm install --frozen-lockfile
ENV NODE_ENV=production
RUN pnpm --filter @workspace/api-server run build
# Where the published site (A2 Hosting cPanel) sends contact/analytics calls. Empty = same origin.
ARG VITE_API_BASE_URL=""
RUN PORT=3000 BASE_PATH=/ VITE_API_BASE_URL="$VITE_API_BASE_URL" pnpm --filter @workspace/currycontrols run build

FROM node:24-slim
ENV PNPM_HOME=/pnpm PATH=/pnpm:$PATH NODE_ENV=production
RUN apt-get update && apt-get install -y --no-install-recommends curl ca-certificates zip unzip && rm -rf /var/lib/apt/lists/*
RUN corepack enable && corepack prepare pnpm@10 --activate
COPY --from=caddy /usr/bin/caddy /usr/bin/caddy
WORKDIR /app
COPY --from=build /app /app
ENV PORT=3000 ANALYTICS_DATA_DIR=/data/analytics CONTACT_DATA_DIR=/data/contact
EXPOSE 3000
CMD ["bash", "deploy/start.sh"]
