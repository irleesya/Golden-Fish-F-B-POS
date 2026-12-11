#!/bin/sh
php /var/www/html/docker/init_db.php || echo "init_db failed (continuing)"

# Apache aborts with AH00534 if more than one MPM is enabled; keep only prefork (required by mod_php).
for m in mpm_event mpm_worker; do
  a2dismod -f "$m" >/dev/null 2>&1 || true
done
a2enmod mpm_prefork >/dev/null 2>&1 || true

exec apache2-foreground
