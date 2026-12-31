#!/bin/bash
# Runs while the image is built: install Moodle and seed the demo data.
set -euo pipefail
cd /var/www/html
export MOODLE_URL=http://localhost
as_www() { runuser -u www-data -- "$@"; }

mkdir -p /var/www/moodledata
chown www-data:www-data /var/www/moodledata
service postgresql start
runuser -u postgres -- env -u PGUSER -u PGDATABASE createuser www-data
runuser -u postgres -- env -u PGUSER -u PGDATABASE createdb -O www-data -E UTF8 -T template0 moodle

# Throwaway passwords: start.sh sets the real ones, so none are in the image.
as_www php admin/cli/install_database.php --agree-license --adminuser=admin --adminpass="Aa1!$(openssl rand -hex 16)" \
    --adminemail=admin@example.com --fullname='Enrollocus Preview' --shortname=Enrollocus
export DEMO_PASSWORD="Aa1!$(openssl rand -hex 16)"
as_www php seed.php
as_www php seed-scorm.php /opt/sample-scorm
as_www php admin/cli/scheduled_task.php --execute='\local_enrollocus\task\recompute_stats'
as_www php admin/cli/purge_caches.php
service postgresql stop
