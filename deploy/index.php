<?php

/*
 * RoadSafe Melaka: front door for the Exabytes server.
 *
 * On cPanel the website's public files sit in public_html (or a folder inside it), and the rest of the
 * Laravel app sits OUTSIDE public_html in a folder called "roadsafe", so .env and the code cannot be
 * downloaded. This file finds that folder by looking one, two and three levels up.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = null;
foreach ([__DIR__.'/../roadsafe', __DIR__.'/../../roadsafe', __DIR__.'/../../../roadsafe'] as $dir) {
    if (is_file($dir.'/vendor/autoload.php')) {
        $base = realpath($dir);
        break;
    }
}
if (! $base) {
    http_response_code(500);
    exit('RoadSafe is not installed yet: the "roadsafe" folder was not found next to public_html.');
}

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

// The public files (built CSS/JS, images) are here, not in roadsafe/public.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
