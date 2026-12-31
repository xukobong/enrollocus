#!/bin/bash
# Installs or upgrades Moodle, seeds demo data once, then serves it.
set -euo pipefail
cd /var/www/html

: "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD}"
: "${DEMO_PASSWORD:?Set DEMO_PASSWORD}"

mkdir -p /var/www/moodledata
chown www-data:www-data /var/www/moodledata
as_www() { runuser -u www-data -- "$@"; }

for _ in $(seq 60); do
    pg_isready -q 2>/dev/null && break
    php -r 'exit(@pg_connect("connect_timeout=3") ? 0 : 1);' && break
    sleep 2
done

if [ "$(php -r '$c = pg_connect(""); echo pg_fetch_result(pg_query($c, "SELECT to_regclass(\$\$mdl_config\$\$) IS NULL"), 0, 0);')" = t ]; then
    as_www php admin/cli/install_database.php --agree-license --adminuser=admin --adminpass="$ADMIN_PASSWORD" \
        --adminemail=admin@example.com --fullname='Enrollocus Preview' --shortname=Enrollocus
else
    as_www php admin/cli/upgrade.php --non-interactive
fi

# Both scripts skip what is already there. Demo data must not stop the site.
as_www php seed.php && as_www php seed-scorm.php /opt/sample-scorm || echo 'Seeding failed; continuing.'
as_www php admin/cli/scheduled_task.php --execute='\local_enrollocus\task\recompute_stats' || true

(while true; do as_www php admin/cli/cron.php --keep-alive=0 > /dev/null 2>&1 || true; sleep 60; done) &

exec apache2-foreground
