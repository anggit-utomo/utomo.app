# syntax=docker/dockerfile:1

FROM node:22-alpine AS assets
WORKDIR /app
RUN corepack enable && corepack prepare pnpm@10 --activate
COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile
COPY vite.config.* tsconfig.* ./
COPY app/ui/resources ./app/ui/resources
COPY public ./public
RUN pnpm build

FROM php:8.6-cli-alpine AS app
WORKDIR /app

RUN apk add --no-cache libpq-dev icu-dev linux-headers \
    && docker-php-ext-install pdo_pgsql pgsql bcmath intl sockets

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=ghcr.io/roadrunner-server/roadrunner:2024 /usr/bin/rr /usr/local/bin/rr

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts \
    && rm -f /usr/bin/composer

COPY . .
COPY --from=assets /app/public/build ./public/build

EXPOSE 8080

CMD ["sh", "-c", "./vendor/bin/marko discovery:cache >&2 && exec rr serve -c .rr.yaml -o http.address=0.0.0.0:8080"]
