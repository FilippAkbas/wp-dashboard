# Stage 1: Build frontend assets
FROM node:20-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: PHP runtime
FROM php:8.4-fpm-alpine

# System dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    bash \
    shadow \
    docker-cli \
    docker-cli-compose \
    sqlite-dev \
    && rm -rf /var/cache/apk/*

# PHP extensions
RUN docker-php-ext-install pdo pdo_sqlite opcache pcntl

# PHP config
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini

# Nginx config
COPY docker/nginx.conf /etc/nginx/nginx.conf

# Supervisor config
COPY docker/supervisord.conf /etc/supervisord.conf

WORKDIR /var/www/html

# Copy app
COPY --chown=www-data:www-data . .

# Copy built assets from frontend stage
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build

# Permissions
RUN chmod -R 775 storage bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Set www-data uid/gid to 1000 to match host dropadmin user
# This allows reading/writing host-mounted files owned by dropadmin
RUN usermod -u 1000 www-data && groupmod -g 1000 www-data 2>/dev/null || true \
    && addgroup -g 987 docker 2>/dev/null || true \
    && adduser www-data docker 2>/dev/null || true \
    && chown -R www-data:www-data /var/www/html

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
