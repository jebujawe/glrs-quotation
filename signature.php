<?php
/**
 * Serves per-user e-signatures stored in the database.
 *
 *   ?user={id} -> that user's own signature (login required)
 *
 * Requires authentication: either the signature owner or an
 * administrator may fetch a user's signature.
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$userId = isset($_GET['user']) ? (int) $_GET['user'] : 0;

if ($userId <= 0) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No signature uploaded.';
    exit;
}

require_login();

$current = current_user();
$isOwner = ((int) ($current['id'] ?? 0)) === $userId;
$isAdmin = in_array($current['role'] ?? '', ['admin', 'supervisor'], true);

if (!$isOwner && !$isAdmin) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden.';
    exit;
}

$asset = asset_get(user_signature_asset_key($userId));

if ($asset === null || !isset($asset['data'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No signature uploaded.';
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
