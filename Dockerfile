FROM dunglas/frankenphp:1.14.2-php8.5 AS base
RUN install-php-extensions intl opcache opentelemetry pcntl pdo_pgsql redis zip
WORKDIR /app

FROM base AS build
# Wayfinder generates the TypeScript routes by running artisan, so the frontend build needs PHP and Node together.
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && VITE_APP_NAME=Scribe npm run build \
    && rm -rf node_modules

FROM base
ENV SERVER_NAME=:8080 \
    APP_ENV=production \
    LOG_CHANNEL=stderr
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/scribe.ini"
COPY --from=build --chown=www-data:www-data /app /app
RUN chown -R www-data:www-data /config/caddy /data/caddy
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s CMD curl -fsS http://localhost:8080/up || exit 1
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
