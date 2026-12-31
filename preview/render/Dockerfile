# Self-contained hosted preview for a host with no persistent disk (Render's free plan).
# Moodle, its database and the demo data are all in the image, so every start is
# quick and returns to the same demo state. Build from the repository root.
FROM node:22-alpine AS plugin
COPY . /plugin
RUN cd /plugin && node build-amd.mjs && mv preview /preview && rm -rf .git

FROM moodlehq/moodle-php-apache:8.2
RUN apt-get update && apt-get install -y --no-install-recommends postgresql && rm -rf /var/lib/apt/lists/*
RUN curl -fsSL https://download.moodle.org/download.php/direct/stable405/moodle-latest-405.tgz \
    | tar -xz --strip-components=1 -C /var/www/html
# 512 MB has to hold Apache, PHP and PostgreSQL.
RUN printf '<IfModule mpm_prefork_module>\nStartServers 2\nMinSpareServers 1\nMaxSpareServers 3\nMaxRequestWorkers 10\nMaxConnectionsPerChild 200\n</IfModule>\n' \
        > /etc/apache2/conf-enabled/zz-preview.conf \
    && printf "shared_buffers = 32MB\nmax_connections = 20\nfsync = off\n" \
        > "$(ls -d /etc/postgresql/*/main/conf.d)/preview.conf"
COPY preview/railway/php.ini /usr/local/etc/php/conf.d/zz-preview.ini
COPY --from=plugin /plugin /var/www/html/local/enrollocus
COPY --from=plugin /preview/railway/config.php /preview/seed.php /preview/seed-scorm.php /var/www/html/
COPY --from=plugin /preview/sample-scorm /opt/sample-scorm
COPY --from=plugin /preview/render/install.sh /preview/render/start.sh /usr/local/bin/

# Local socket only, reachable by the web server's user and nobody outside.
ENV PGHOST=/var/run/postgresql PGPORT=5432 PGUSER=www-data PGDATABASE=moodle PORT=80 APACHE_DOCUMENT_ROOT=/var/www/html
RUN install.sh
ENTRYPOINT []
CMD ["start.sh"]
