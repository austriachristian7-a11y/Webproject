#!/bin/sh
set -eu

port="${PORT:-8080}"
sed -i -E "s/^Listen [0-9]+/Listen ${port}/" /etc/apache2/ports.conf
sed -i -E "s#<VirtualHost \\*:[0-9]+>#<VirtualHost *:${port}>#" /etc/apache2/sites-available/000-default.conf

uploads="/var/www/html/assets/uploads"
private_proofs="${uploads}/private-payment-proofs"
mkdir -p "${private_proofs}"
cp /usr/local/share/service-store-uploads.htaccess "${uploads}/.htaccess"
printf 'Require all denied\n' > "${private_proofs}/.htaccess"
chown -R www-data:www-data "${uploads}"
chmod 750 "${private_proofs}"

exec apache2-foreground
