# Hosted preview: Moodle 4.5 with this plugin and demo data. Build from the repository root.
FROM node:22-alpine AS plugin
COPY . /plugin
RUN cd /plugin && node build-amd.mjs && mv preview /preview && rm -rf .git

FROM moodlehq/moodle-php-apache:8.2
RUN curl -fsSL https://download.moodle.org/download.php/direct/stable405/moodle-latest-405.tgz \
    | tar -xz --strip-components=1 -C /var/www/html
COPY preview/railway/php.ini /usr/local/etc/php/conf.d/zz-preview.ini
COPY --from=plugin /plugin /var/www/html/local/enrollocus
COPY --from=plugin /preview/railway/config.php /preview/seed.php /preview/seed-scorm.php /var/www/html/
COPY --from=plugin /preview/sample-scorm /opt/sample-scorm
COPY --from=plugin /preview/railway/start.sh /usr/local/bin/start-preview
# The seed scripts are command line only (CLI_SCRIPT), so they are inert over the web.
ENV APACHE_DOCUMENT_ROOT=/var/www/html
ENTRYPOINT []
CMD ["start-preview"]
