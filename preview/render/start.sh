#!/bin/bash
# Starts the self-contained preview built by install.sh.
set -euo pipefail
cd /var/www/html
: "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD}"
export MOODLE_URL="${MOODLE_URL:-${RENDER_EXTERNAL_URL:?Set MOODLE_URL}}"
as_www() { runuser -u www-data -- "$@"; }

service postgresql start
as_www php admin/cli/reset_password.php --username=admin --password="$ADMIN_PASSWORD"
unset ADMIN_PASSWORD

# Full cron is too heavy for a tiny instance; the dashboard only needs this task.
(while true; do
    as_www php admin/cli/scheduled_task.php --execute='\local_enrollocus\task\recompute_stats' > /dev/null 2>&1 || true
    sleep 600
done) &

exec apache2-foreground
