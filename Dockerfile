FROM node:22-alpine AS frontend

WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY assets/js ./assets/js
COPY vite.config.js ./
RUN npm run build

FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && for mpm in mpm_event mpm_worker; do a2dismod "$mpm" 2>/dev/null || true; done \
    && a2enmod mpm_prefork rewrite headers

WORKDIR /var/www/html
COPY . .
COPY --from=frontend /build/assets/dist ./assets/dist
COPY assets/uploads/.htaccess /usr/local/share/service-store-uploads.htaccess
COPY docker/railway-start.sh /usr/local/bin/railway-start
RUN chmod +x /usr/local/bin/railway-start

EXPOSE 8080
CMD ["/usr/local/bin/railway-start"]
