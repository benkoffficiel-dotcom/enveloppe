<?php
$exp = find_owned('expenses', int_input('id'), $uid);
if (!$exp || !$exp['receipt_path'] || str_contains($exp['receipt_path'], '..')) {
    http_response_code(404);
    exit('Reçu introuvable.');
}
$file = STORAGE . '/receipts/' . $exp['receipt_path'];
if (!is_file($file)) {
    http_response_code(404);
    exit('Reçu introuvable.');
}
header('Content-Type: ' . ((new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=86400');
readfile($file);
exit;
