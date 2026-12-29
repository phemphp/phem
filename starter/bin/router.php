<?php

// The router of the PHP server (see bin/dev): the files of public/, then the app.

$public = dirname(__DIR__).'/public';

if (is_file($public.rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/'))) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = $public.'/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $public.'/index.php';
