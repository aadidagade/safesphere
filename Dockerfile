# Multi-stage Dockerfile for Render (React SPA + PHP 8.2 Apache REST API)

# Stage 1: Build React/Vite frontend
FROM node:20-alpine AS frontend-builder
WORKDIR /app
RUN corepack enable && corepack prepare pnpm@latest --activate
COPY package.json pnpm-lock.yaml ./
COPY patches/ ./patches/
RUN pnpm install --frozen-lockfile
COPY client/ ./client/
COPY shared/ ./shared/
COPY components.json tsconfig.json tsconfig.node.json vite.config.ts ./
RUN pnpm exec vite build

# Stage 2: PHP 8.2 + Apache serving SPA + /api/*.php
FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers \
    && printf "file_uploads = On\nupload_max_filesize = 12M\npost_max_size = 15M\nmax_execution_time = 30\nmemory_limit = 256M\n" > /usr/local/etc/php/conf.d/99-safesphere.ini

WORKDIR /var/www/safesphere

# Copy backend & built frontend
COPY backend/ ./backend/
COPY --from=frontend-builder /app/dist/public/ ./dist/public/

# Private storage outside web root
RUN mkdir -p /var/lib/safesphere/private_storage \
    && chown -R www-data:www-data /var/lib/safesphere/private_storage \
    && chmod 750 /var/lib/safesphere/private_storage

# Apache VirtualHost: / -> dist/public (SPA), /api -> backend/api
RUN printf '%s\n' \
    '<VirtualHost *:80>' \
    '    DocumentRoot /var/www/safesphere/dist/public' \
    '    Alias /api /var/www/safesphere/backend/api' \
    '    <Directory /var/www/safesphere/dist/public>' \
    '        Options -Indexes +FollowSymLinks' \
    '        AllowOverride None' \
    '        Require all granted' \
    '        RewriteEngine On' \
    '        RewriteBase /' \
    '        RewriteRule ^index\.html$ - [L]' \
    '        RewriteCond %{REQUEST_FILENAME} !-f' \
    '        RewriteCond %{REQUEST_FILENAME} !-d' \
    '        RewriteCond %{REQUEST_URI} !^/api/' \
    '        RewriteRule . /index.html [L]' \
    '    </Directory>' \
    '    <Directory /var/www/safesphere/backend/api>' \
    '        Options -Indexes' \
    '        AllowOverride None' \
    '        Require all granted' \
    '        CGIPassAuth On' \
    '    </Directory>' \
    '</VirtualHost>' \
    > /etc/apache2/sites-available/000-default.conf

EXPOSE 80
CMD ["sh", "-c", "php /var/www/safesphere/backend/workers/analysis_worker.php --sleep=5 --batch=10 >/proc/1/fd/1 2>/proc/1/fd/2 & exec apache2-foreground"]
