# One image runs everything the app needs: the web server (FrankenPHP), the queue worker and the scheduler.
# See docker/start.sh. Built for Render's free plan, which offers a single web service.

FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN install-php-extensions bcmath intl opcache pcntl pdo_pgsql zip \
    # The binary may bind ports below 1024 via a file capability, which Render's runtime refuses to exec.
    # We listen on 8080, so drop it.
    && setcap -r /usr/local/bin/frankenphp
WORKDIR /app

FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:24-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
# Wayfinder generates the typed routes with artisan during the Vite build, so the app must boot here.
RUN composer dump-autoload --optimize --no-dev \
    && cp .env.example .env && php artisan key:generate \
    && npm run build \
    && rm -rf node_modules .env

FROM base
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
COPY --from=build /app /app
RUN chown -R www-data:www-data storage bootstrap/cache /data/caddy /config/caddy && chmod +x docker/start.sh
USER www-data
EXPOSE 8080
CMD ["docker/start.sh"]
