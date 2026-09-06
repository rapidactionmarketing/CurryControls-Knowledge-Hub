<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['message' => 'Only POST requests are accepted.']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$email = strtolower(trim((string)($input['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    http_response_code(422);
    echo json_encode(['message' => 'Enter a valid email address.']);
    exit;
}

/*
 * Keep the subscriber file outside the public document root. This is a
 * cPanel-native capture path: the site can collect subscribers without
 * exposing an API token or requiring a third-party marketing service.
 */
$storageDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'currycontrols-private';
$storageFile = $storageDir . DIRECTORY_SEPARATOR . 'newsletter-subscribers.jsonl';

if (!is_dir($storageDir) && !mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
    http_response_code(503);
    echo json_encode(['message' => 'Newsletter signup is temporarily unavailable.']);
    exit;
}

$handle = @fopen($storageFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    if (is_resource($handle)) fclose($handle);
    http_response_code(503);
    echo json_encode(['message' => 'Newsletter signup is temporarily unavailable.']);
    exit;
}

$existing = stream_get_contents($handle) ?: '';
$known = false;
foreach (preg_split('/\R/', $existing, -1, PREG_SPLIT_NO_EMPTY) as $line) {
    $record = json_decode($line, true);
    if (is_array($record) && (($record['email'] ?? '') === $email)) {
        $known = true;
        break;
    }
}

if (!$known) {
    fseek($handle, 0, SEEK_END);
    fwrite($handle, json_encode([
        'email' => $email,
        'subscribedAt' => gmdate('c'),
        'source' => 'website',
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL);
}

flock($handle, LOCK_UN);
fclose($handle);

echo json_encode([
    'message' => $known ? 'That email is already on the list.' : 'You’ll receive the next technical update.',
]);