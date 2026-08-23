<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - real-time enrollment/completion/telemetry dashboard.

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_enrollocus';
$plugin->version   = 2026082300;      // YYYYMMDDXX
$plugin->requires  = 2022041900;      // Moodle 4.0+ (adjust to your floor, e.g. 4.1 LTS = 2022112800)
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.2.0';