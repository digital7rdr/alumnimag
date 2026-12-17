<?php
// Front controller for the public magazine site (dev.readthemissinglink.net / readthemissinglink.net).
// bin/deploy-site.sh copies this folder into the (sub)domain's web folder and writes app-root.php,
// which points at the private app folder holding app/, site/templates/ and .env.
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) return false;

$root = is_file(__DIR__ . '/../../app/bootstrap.php') ? dirname(__DIR__, 2) : (is_file(__DIR__ . '/app-root.php') ? require __DIR__ . '/app-root.php' : null);
if (!$root || !is_file("$root/app/bootstrap.php")) { http_response_code(500); exit('The application code was not found. Run bin/deploy-site.sh again.'); }
require "$root/app/bootstrap.php";

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    Migrate::ensure();
    Site::handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (Throwable $e) {
    if (!$e instanceof AppError) error_log('[tml-site] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (headers_sent()) return;
    http_response_code($e instanceof AppError && $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><p style="font-family:sans-serif;padding:40px">Something went wrong. Please try again in a moment.</p>';
}
