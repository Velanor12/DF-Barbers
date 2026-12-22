<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_contains($path, "\0") || preg_match('~(^|/)\.\.?(/|$)~', $path) || preg_match('~^/(app|database|storage)(/|$)~', $path)) {
    http_response_code(404);
    exit;
}
if ($path === '/') {
    require __DIR__ . '/index.php';
    return true;
}
$file = __DIR__ . $path;
if (is_file($file) && (str_ends_with($path, '.php') || str_starts_with($path, '/assets/'))) {
    return false;
}
http_response_code(404);
echo 'Halaman tidak ditemukan.';