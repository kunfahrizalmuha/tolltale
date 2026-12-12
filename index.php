<?php
// Front controller. Every request that is not a real file lands here (see .htaccess).
// Also works as the router of PHP's built-in server: php -S 127.0.0.1:8000 index.php

if (PHP_SAPI === 'cli-server') {
    // Serve static files here: "return false" does not reach them on every PHP version when this router sits in the docroot.
    $static = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    $file = __DIR__ . $static;
    if ((strpos($static, '/assets/') === 0 || $static === '/favicon.ico') && strpos($static, '..') === false && is_file($file)) {
        $types = array('js' => 'application/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
            'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'webmanifest' => 'application/manifest+json', 'json' => 'application/json', 'txt' => 'text/plain');
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=3600');
        readfile($file);
        return true;
    }
}

require __DIR__ . '/app/bootstrap.php';
// Only the methods the site uses; every other one (PUT, DELETE, PATCH...) is refused instead of read as a GET.
$verb = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if (!in_array($verb, array('GET', 'HEAD', 'POST', 'OPTIONS'), true)) {
    header('Allow: GET, HEAD, POST, OPTIONS');
    tt_json(array('error' => 'Method not allowed.'), 405);
}
// No request the site understands is bigger than a few kilobytes: refuse large bodies before anything reads them.
if (isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 262144) {
    tt_json(array('error' => 'Request too large.'), 413);
}
// A parameter sent as an array (?q[]=x) reaches no code as an array: it becomes an empty string.
foreach ($_GET as $k => $v) {
    if (is_array($v)) {
        $_GET[$k] = '';
    }
}
tt_note_public_base();

$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
$base = tt_base();
if ($base !== '' && strpos($path, $base) === 0) {
    $path = substr($path, strlen($base));
}
$path = '/' . trim($path, '/');
if ($path === '/index.php') {
    $path = '/';
}

// A fatal error (a request past its time limit, memory) ends PHP before any catch runs, and the browser got an empty
// 500 it could not read ("Unexpected end of JSON input" in some clients). Answer it in the same JSON as every error.
register_shutdown_function(function () use ($path) {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], array(E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) {
        return;
    }
    tt_log('fatal on ' . $path . ': ' . $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
    if (headers_sent()) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $slow = stripos($e['message'], 'Maximum execution time') !== false;
    $msg = $slow ? 'This took too long on our side. Try again: the second try is usually quick, because the first one filled the cache.'
        : 'Something failed on our side. Try again in a minute.';
    http_response_code(503);
    if (strpos($path, '/api/') === 0 || $path === '/mcp') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(array('error' => $msg, 'message' => $msg, 'code' => $slow ? 'timeout' : 'fatal'));
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><meta charset="utf-8"><title>Try again | Tolltale</title><body style="font-family:system-ui,sans-serif;padding:32px"><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p><p><a href="">Reload this page</a></p></body></html>';
    }
});

try {
    Router::dispatch($path);
} catch (BudgetError $ex) {
    $limited = $ex instanceof RateLimited;
    if (strpos($path, '/api/') === 0) {
        tt_json(array('error' => $ex->getMessage(), 'code' => $limited ? 'rate' : 'budget'), $limited ? 429 : 503);
    }
    http_response_code($limited ? 429 : 503);
    View::page('error', array('message' => $ex->getMessage()), array('title' => ($limited ? 'Slow down a little' : 'Busy for today') . ' | Tolltale', 'noindex' => true));
} catch (UpstreamError $ex) {
    // A data source failed and no earlier copy was cached: say which and what to do.
    tt_log('upstream on ' . $path . ': ' . $ex->getMessage());
    if (strpos($path, '/api/') === 0) {
        tt_json(array('error' => $ex->getMessage(), 'code' => 'upstream'), 503);
    }
    http_response_code(503);
    View::page('error', array('message' => $ex->getMessage()), array('title' => 'Data source busy | Tolltale', 'noindex' => true));
} catch (Throwable $ex) {
    // Throwable, not only Exception: in PHP 7 a TypeError or a division by zero is an Error, which used to end the
    // request with an empty 500 instead of this answer.
    tt_log('web error on ' . $path . ': ' . get_class($ex) . ': ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')');
    if (strpos($path, '/api/') === 0) {
        tt_json(array('error' => 'Something failed on our side. Try again in a minute.'), 500);
    }
    http_response_code(500);
    View::page('error', array('message' => 'Something failed on our side while building this page. Try again in a minute.'), array(
        'title' => 'Something went wrong | Tolltale',
        'noindex' => true,
    ));
}
