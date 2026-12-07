#!/bin/sh
set -eu

port="${PORT:-8080}"
sed -i -E "s/^Listen [0-9]+/Listen ${port}/" /etc/apache2/ports.conf
sed -i -E "s#<VirtualHost \*:[0-9]+>#<VirtualHost *:${port}>#" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/assets/uploads
chown -R www-data:www-data /var/www/html/assets/uploads

exec apache2-foreground
