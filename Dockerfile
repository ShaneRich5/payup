# Production image: FrankenPHP serving Laravel on $PORT (Render sets it).

FROM dunglas/frankenphp:1.14.2-php8.5-alpine AS base

RUN php -r 'exit(version_compare(PHP_VERSION, "8.5.14", ">=") ? 0 : 1);'

WORKDIR /app

RUN install-php-extensions pdo_pgsql pdo_sqlite intl opcache

# The image gives the binary cap_net_bind_service so it can bind :80/:443.
# Hosts that don't grant that capability (Render) then refuse to exec it at
# all ("Operation not permitted", exit 126). It listens on $PORT, above 1024,
# so it doesn't need the capability.
RUN apk add --no-cache --virtual .setcap libcap-utils \
    && setcap -r /usr/local/bin/frankenphp \
    && apk del .setcap

# The image ships no php.ini, so uploads default to 2 MB: most phone photos of
# a receipt were dropped before Laravel saw them ("The receipt failed to
# upload."). The app allows receipts up to 10 MB; PHP's limits sit above that
# so the app's own validation decides, with a clear message.
RUN { echo 'upload_max_filesize = 20M'; echo 'post_max_size = 24M'; } \
    > "$PHP_INI_DIR/conf.d/uploads.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Build stage: Wayfinder's Vite plugin runs `php artisan wayfinder:generate`,
# so the frontend has to build where PHP and vendor/ are available.
FROM base AS build

RUN apk add --no-cache libstdc++ libgcc
COPY --from=node:24-alpine /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-alpine /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY package.json package-lock.json ./
RUN HUSKY=0 npm ci

COPY . .
RUN composer dump-autoload --optimize --no-dev

# Vite inlines VITE_* at build time, so browser error reporting needs these as
# build args. Render passes a service's environment variables in as build args.
ARG VITE_SENTRY_DSN=""
ARG VITE_SENTRY_ENVIRONMENT="production"
ARG VITE_SENTRY_RELEASE=""
ARG VITE_SENTRY_TRACES_SAMPLE_RATE="0.1"
ENV VITE_SENTRY_DSN=$VITE_SENTRY_DSN \
    VITE_SENTRY_ENVIRONMENT=$VITE_SENTRY_ENVIRONMENT \
    VITE_SENTRY_RELEASE=$VITE_SENTRY_RELEASE \
    VITE_SENTRY_TRACES_SAMPLE_RATE=$VITE_SENTRY_TRACES_SAMPLE_RATE

RUN npm run build

# Runtime stage: app source plus the built vendor/ and assets, without Node.
FROM base

COPY . .
COPY --from=build /app/vendor ./vendor
COPY --from=build /app/bootstrap/cache ./bootstrap/cache
COPY --from=build /app/public/build ./public/build

ENV PORT=8000 \
    RUN_MIGRATIONS=true \
    RUN_SCHEDULER=false
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=10s --start-period=40s --retries=3 \
    CMD wget -qO- "http://127.0.0.1:${PORT}/up" > /dev/null || exit 1

# Config is cached at start, not build, because env vars only exist at runtime.
# Migrations run here because Render's pre-deploy command needs a paid plan;
# set RUN_MIGRATIONS=false once there is more than one instance.
# RUN_SCHEDULER=true also runs Laravel's scheduler in the background, restarted
# if it ever exits. It only works on a host that keeps the container awake.
CMD ["sh", "-c", "php artisan optimize && if [ \"$RUN_MIGRATIONS\" = true ]; then php artisan migrate --force; fi && if [ \"$RUN_SCHEDULER\" = true ]; then (while true; do php artisan schedule:work; sleep 5; done) & fi && exec frankenphp php-server --root public --listen \":${PORT}\""]
