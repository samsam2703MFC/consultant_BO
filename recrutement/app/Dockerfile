# ---- Stage 1: build the React SPA ----
FROM node:22-alpine AS web
WORKDIR /web
COPY web/package.json web/package-lock.json ./
RUN npm ci
COPY web/ ./
# Vite outDir is ../public → resolves to /public in this stage
RUN npm run build

# ---- Stage 2: PHP + Apache serving the SPA and the API ----
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Built SPA (index.html, assets/, fonts/, img/) → document root
COPY --from=web /public/ /var/www/html/public/
# PHP API mounted under the same document root at /api
COPY api/ /var/www/html/public/api/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
