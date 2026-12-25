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

FROM php:8.5-cli-alpine AS app
WORKDIR /app

RUN apk add --no-cache libpq-dev openssl-dev curl-dev icu-dev \
    && docker-php-ext-install pdo_pgsql pgsql bcmath \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=ghcr.io/roadrunner-server/roadrunner:2024 /usr/bin/rr /usr/local/bin/rr

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY . .
COPY --from=assets /app/public/build ./public/build

EXPOSE 8080

CMD ["rr", "serve", "-c", ".rr.yaml", "-o", "http.address=0.0.0.0:8080"]
