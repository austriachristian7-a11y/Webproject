#!/bin/sh
set -eu

port="${PORT:-8080}"
sed -i -E "s/^Listen [0-9]+/Listen ${port}/" /etc/apache2/ports.conf
sed -i -E "s#<VirtualHost \*:[0-9]+>#<VirtualHost *:${port}>#" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/assets/uploads
chown -R www-data:www-data /var/www/html/assets/uploads

# Private payment-proof storage (api.php writes to ../../ServiceStorePrivate)
mkdir -p /var/www/ServiceStorePrivate/payment-proofs
chown -R www-data:www-data /var/www/ServiceStorePrivate
chmod 750 /var/www/ServiceStorePrivate

exec apache2-foreground
