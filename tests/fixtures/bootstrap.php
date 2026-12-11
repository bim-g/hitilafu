<?php

// Shared setup for fixture scripts: each fixture runs in its own PHP process
// because the handler ends the script with exit().
require __DIR__ . '/../../vendor/autoload.php';

ini_set('display_errors', '0');
error_reporting(E_ALL);
