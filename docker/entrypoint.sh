#!/bin/sh
php /var/www/html/docker/init_db.php || echo "init_db failed (continuing)"
exec apache2-foreground
