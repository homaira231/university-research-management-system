<?php
/**
 * Authenticated Document Download Handler
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

$user = require_login();
$docId = (int) ($_GET['id'] ?? 0);
if ($docId <= 0) {
    http_response_code(400);
    die('Invalid document request.');
}

$stmt = db()->prepare('SELECT * FROM documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    die('Document not found.');
}

$allowed = can_access_project((int) $doc['project_id'], $user);
// Also allow supervisors with a pending request on this project to preview proposal docs
if (!$allowed && $user['role'] === 'supervisor') {
    $srStmt = db()->prepare('SELECT 1 FROM supervision_requests WHERE project_id = ? AND supervisor_id = ? LIMIT 1');
    $srStmt->execute([(int) $doc['project_id'], (int) $user['id']]);
    $allowed = (bool) $srStmt->fetchColumn();
}

if (!$allowed) {
    http_response_code(403);
    die('You are not authorized to download this document.');
}

$filePath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . basename($doc['stored_name']);
if (!is_file($filePath)) {
    http_response_code(404);
    die('Stored file is missing on server.');
}

$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $doc['original_name']);
header('Content-Description: File Transfer');
header('Content-Type: ' . ($doc['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
