<?php

/*
 * What `php artisan serve` hands each request to (App\Console\Commands\ServeCommand):
 * a file of the public folder as it is, anything else to the application.
 */

use App\Support\Serving\PreparedFiles;

$public = getcwd();
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
if ($uri !== '/' && file_exists($public.$uri)) {
    return false;
}

require_once __DIR__.'/app/Support/Serving/PreparedFiles.php';
(new PreparedFiles(__DIR__))->use();

// The line the command shows for each request.
file_put_contents('php://stdout', sprintf(
    "[%s] %s:%s [%s] URI: %s\n",
    date('D M j H:i:s Y'), $_SERVER['REMOTE_ADDR'], $_SERVER['REMOTE_PORT'], $_SERVER['REQUEST_METHOD'], $uri,
));

require_once $public.'/index.php';
