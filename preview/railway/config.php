<?php
// Moodle configuration for the hosted preview; everything comes from the environment.
unset($CFG);
global $CFG;
$CFG = new stdClass();

$CFG->dbtype    = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost    = getenv('PGHOST');
$CFG->dbname    = getenv('PGDATABASE');
$CFG->dbuser    = getenv('PGUSER');
$CFG->dbpass    = getenv('PGPASSWORD');
$CFG->prefix    = 'mdl_';
$CFG->dboptions = ['dbport' => getenv('PGPORT') ?: 5432];

$CFG->wwwroot   = getenv('MOODLE_URL') ?: 'https://' . getenv('RAILWAY_PUBLIC_DOMAIN');
$CFG->sslproxy  = strpos($CFG->wwwroot, 'https://') === 0;
$CFG->dataroot  = getenv('MOODLE_DATA') ?: '/var/www/moodledata';
$CFG->admin     = 'admin';
$CFG->directorypermissions = 02770;

// A preview must never email real people.
$CFG->noemailever = true;
// No installing plugins (that is, running code) from the web interface.
$CFG->disableupdateautodeploy = true;

require_once(__DIR__ . '/lib/setup.php');
