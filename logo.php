<?php
/**
 * Serves the logo stored in the database (see api/settings.php "upload_logo").
 * Public endpoint: the logo also appears on the sign-in page and on printed
 * documents, which are not always behind a session.
 */

require_once __DIR__ . '/includes/functions.php';

$asset = asset_get('logo');

if ($asset === null || !isset($asset['data'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No logo uploaded.';
    exit;
}

$mime = trim((string) ($asset['mime'] ?? ''));
if ($mime === '' || !str_starts_with($mime, 'image/')) {
    $mime = 'application/octet-stream';
}

header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=300');
header('Content-Length: ' . strlen((string) $asset['data']));
echo $asset['data'];
