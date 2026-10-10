<?php
declare(strict_types=1);

/*
 * The newsletter-export directory must be protected with cPanel's Directory
 * Privacy feature. This second check fails closed if Apache did not supply an
 * authenticated user, even if the directory is accidentally left public.
 */
if (trim((string)($_SERVER['REMOTE_USER'] ?? '')) === '') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Newsletter export is not available without cPanel directory authentication.\n";
    exit;
}

$storageFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'currycontrols-private' . DIRECTORY_SEPARATOR . 'newsletter-subscribers.jsonl';
$records = [];
if (is_readable($storageFile)) {
    $handle = @fopen($storageFile, 'r');
    if ($handle !== false && flock($handle, LOCK_SH)) {
        while (($line = fgets($handle)) !== false) {
            $record = json_decode($line, true);
            if (!is_array($record) || !is_string($record['email'] ?? null)) {
                continue;
            }
            $records[strtolower($record['email'])] = $record;
        }
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

$active = array_values(array_filter($records, static fn (array $record): bool => ($record['status'] ?? '') === 'active'));
usort($active, static fn (array $left, array $right): int => strcmp((string)$left['email'], (string)$right['email']));

header('Cache-Control: no-store');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="currycontrols-active-newsletter-subscribers.csv"');
$output = fopen('php://output', 'w');
fputcsv($output, ['email', 'confirmedAt', 'unsubscribeUrl']);
foreach ($active as $record) {
    fputcsv($output, [
        $record['email'],
        $record['confirmedAt'] ?? '',
        $record['unsubscribeUrl'] ?? '',
    ]);
}
fclose($output);