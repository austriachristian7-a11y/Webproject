#!/bin/sh
set -eu

port="${PORT:-8080}"
sed -i -E "s/^Listen [0-9]+/Listen ${port}/" /etc/apache2/ports.conf
sed -i -E "s#<VirtualHost \\*:[0-9]+>#<VirtualHost *:${port}>#" /etc/apache2/sites-available/000-default.conf

# PHP mod_php must run with prefork; remove any conflicting MPMs before Apache starts.
for mpm in mpm_event mpm_worker; do
    if [ -e "/etc/apache2/mods-enabled/${mpm}.load" ]; then
        a2dismod "$mpm"
    fi
done
if [ ! -e /etc/apache2/mods-enabled/mpm_prefork.load ]; then
    a2enmod mpm_prefork
fi

uploads="/var/www/html/assets/uploads"
private_proofs="${uploads}/private-payment-proofs"
mkdir -p "${private_proofs}"
cp /usr/local/share/service-store-uploads.htaccess "${uploads}/.htaccess"
printf 'Require all denied\n' > "${private_proofs}/.htaccess"
chown -R www-data:www-data "${uploads}"
chmod 750 "${private_proofs}"

exec apache2-foreground
