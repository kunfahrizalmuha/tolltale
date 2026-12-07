#!/bin/sh
# Container start: Apache on the port the host gives ($PORT, 80 by default), plus the two background jobs the site
# expects: Telegram alerts every 2 minutes and cache warming every 10 minutes. Both run as www-data, so the cache
# files they write stay writable by the site. data/ can be a mounted volume; it is made writable here.
set -e
PORT="${PORT:-80}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
mkdir -p /var/www/html/data
chown -R www-data:www-data /var/www/html/data
# mod_php needs the prefork MPM, and Apache refuses to start with two MPMs loaded: keep prefork only.
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
[ -e /etc/apache2/mods-enabled/mpm_prefork.load ] || a2enmod mpm_prefork > /dev/null
echo "tolltale: apache on port ${PORT}, MPM: $(ls /etc/apache2/mods-enabled | grep '^mpm_' | tr '\n' ' ')"

job() {
  su -s /bin/sh www-data -c "cd /var/www/html && /usr/local/bin/php bin/$1" > /dev/null 2>&1 || true
}
( sleep 20; while true; do job warm.php; sleep 600; done ) &
( sleep 60; while true; do job alerts.php; sleep 120; done ) &

exec apache2-foreground
