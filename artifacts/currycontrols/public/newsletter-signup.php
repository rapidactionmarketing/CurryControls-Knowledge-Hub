<?php
declare(strict_types=1);

/*
 * cPanel-native newsletter subscription endpoint.
 *
 * Subscriber data lives outside the document root. The JSONL file is treated
 * as a small current-state store: one record per address, with the latest
 * record winning when an older version of the file is encountered.
 */

const NEWSLETTER_SITE_URL = 'https://www.currycontrols.com';
const CONFIRMATION_TTL_SECONDS = 172800; // 48 hours

header('Cache-Control: no-store');

function storage_path(): string
{
    $storageDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'currycontrols-private';
    return $storageDir . DIRECTORY_SEPARATOR . 'newsletter-subscribers.jsonl';
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function page_response(string $title, string $message, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$safeTitle} | CurryControls.com</title>
  <style>
    body { margin: 0; padding: 3rem 1.25rem; background: #f4f7fa; color: #102033; font: 16px/1.6 system-ui, sans-serif; }
    main { max-width: 38rem; margin: auto; padding: 2rem; background: white; border: 1px solid #d7e0e8; border-radius: 8px; }
    h1 { margin-top: 0; font-size: 1.5rem; }
    a { color: #1267a5; }
  </style>
</head>
<body><main><h1>{$safeTitle}</h1><p>{$safeMessage}</p><p><a href="/">Return to CurryControls.com</a></p></main></body>
</html>
HTML;
    exit;
}

function open_store(): array
{
    $storageFile = storage_path();
    $storageDir = dirname($storageFile);

    if (!is_dir($storageDir) && !mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
        json_response(['message' => 'Newsletter signup is temporarily unavailable.'], 503);
    }
    @chmod($storageDir, 0700);

    $handle = @fopen($storageFile, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        json_response(['message' => 'Newsletter signup is temporarily unavailable.'], 503);
    }

    rewind($handle);
    $contents = stream_get_contents($handle) ?: '';
    $records = [];
    foreach (preg_split('/\R/', $contents, -1, PREG_SPLIT_NO_EMPTY) as $line) {
        $record = json_decode($line, true);
        if (!is_array($record) || !is_string($record['email'] ?? null)) {
            continue;
        }
        $records[strtolower($record['email'])] = $record;
    }

    return [$handle, $records];
}

function write_store($handle, array $records): void
{
    rewind($handle);
    if (!ftruncate($handle, 0)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        json_response(['message' => 'Newsletter signup is temporarily unavailable.'], 503);
    }

    foreach ($records as $record) {
        fwrite($handle, json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }
    fflush($handle);
    @chmod(storage_path(), 0600);
}

function close_store($handle): void
{
    flock($handle, LOCK_UN);
    fclose($handle);
}

function token_hash(string $token): string
{
    return hash('sha256', $token);
}

function create_token(): string
{
    try {
        return bin2hex(random_bytes(32));
    } catch (Throwable $error) {
        json_response(['message' => 'Newsletter signup is temporarily unavailable.'], 503);
    }
}

function action_url(string $action, string $token): string
{
    return NEWSLETTER_SITE_URL . '/newsletter-signup.php?action=' . rawurlencode($action) . '&token=' . rawurlencode($token);
}

function send_confirmation(string $email, string $confirmationToken, string $unsubscribeToken): bool
{
    $confirmationUrl = action_url('confirm', $confirmationToken);
    $unsubscribeUrl = action_url('unsubscribe', $unsubscribeToken);
    $from = getenv('NEWSLETTER_FROM_EMAIL') ?: 'newsletter@currycontrols.com';
    $subject = 'Confirm your CurryControls technical updates';
    $body = <<<TEXT
Hello,

Someone requested occasional controls, automation, and troubleshooting notes from CurryControls.com.

Confirm this email address to activate the subscription:
{$confirmationUrl}

This subscription is not active until the confirmation link is used. If you did not request it, you can ignore this message.

Stop future messages for this address:
{$unsubscribeUrl}

— CurryControls.com
TEXT;
    $headers = [
        'From: CurryControls.com <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    return @mail($email, $subject, $body, implode("\r\n", $headers));
}

function find_record_by_token(array $records, string $field, string $token): ?string
{
    $hash = token_hash($token);
    foreach ($records as $email => $record) {
        if (is_string($record[$field] ?? null) && hash_equals($record[$field], $hash)) {
            return $email;
        }
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = strtolower(trim((string)($_GET['action'] ?? '')));
    $token = trim((string)($_GET['token'] ?? ''));
    if (!in_array($action, ['confirm', 'unsubscribe'], true) || $token === '') {
        page_response('Newsletter link not found', 'That newsletter link is incomplete or no longer valid.', 404);
    }

    [$handle, $records] = open_store();
    if ($action === 'confirm') {
        $email = find_record_by_token($records, 'confirmationTokenHash', $token);
        if ($email === null) {
            close_store($handle);
            page_response('Confirmation link not found', 'That confirmation link is invalid or has expired. Submit the signup form again to receive a new one.', 404);
        }

        $record = $records[$email];
        if (($record['status'] ?? '') === 'active') {
            close_store($handle);
            page_response('Already confirmed', 'This email address is already confirmed for CurryControls updates.');
        }

        $expiresAt = strtotime((string)($record['confirmationExpiresAt'] ?? ''));
        if ($expiresAt === false || $expiresAt < time()) {
            close_store($handle);
            page_response('Confirmation link expired', 'That confirmation link has expired. Submit the signup form again to receive a new one.', 410);
        }

        $record['status'] = 'active';
        $record['confirmedAt'] = gmdate('c');
        $record['confirmationTokenHash'] = null;
        $record['confirmationExpiresAt'] = null;
        $records[$email] = $record;
        write_store($handle, $records);
        close_store($handle);
        page_response('Subscription confirmed', 'Your email address is now confirmed. You will receive occasional CurryControls technical updates, and every message will include an unsubscribe link.');
    }

    $email = find_record_by_token($records, 'unsubscribeTokenHash', $token);
    if ($email === null) {
        close_store($handle);
        page_response('Unsubscribe link not found', 'That unsubscribe link is invalid or no longer available.', 404);
    }

    $record = $records[$email];
    if (($record['status'] ?? '') !== 'unsubscribed') {
        $record['status'] = 'unsubscribed';
        $record['unsubscribedAt'] = gmdate('c');
        $record['confirmationTokenHash'] = null;
        $record['confirmationExpiresAt'] = null;
        $records[$email] = $record;
        write_store($handle, $records);
    }
    close_store($handle);
    page_response('You are unsubscribed', 'This email address will not receive future CurryControls updates. You can sign up again at any time.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'Only GET and POST requests are accepted.']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$email = strtolower(trim((string)($input['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    json_response(['message' => 'Enter a valid email address.'], 422);
}

[$handle, $records] = open_store();
$now = gmdate('c');
$record = $records[$email] ?? null;

if (is_array($record) && ($record['status'] ?? '') === 'active') {
    if (!is_string($record['unsubscribeTokenHash'] ?? null)) {
        $unsubscribeToken = create_token();
        $record['unsubscribeTokenHash'] = token_hash($unsubscribeToken);
        $record['unsubscribeUrl'] = action_url('unsubscribe', $unsubscribeToken);
        $records[$email] = $record;
        write_store($handle, $records);
    }
    close_store($handle);
    json_response(['message' => 'That email address is already confirmed for CurryControls updates.']);
}

$confirmationToken = create_token();
$unsubscribeToken = create_token();
$record = [
    'email' => $email,
    'status' => 'pending',
    'subscribedAt' => is_array($record) && isset($record['subscribedAt']) ? $record['subscribedAt'] : $now,
    'source' => 'website',
    'confirmationTokenHash' => token_hash($confirmationToken),
    'confirmationExpiresAt' => gmdate('c', time() + CONFIRMATION_TTL_SECONDS),
    'unsubscribeTokenHash' => token_hash($unsubscribeToken),
    // Kept for the protected owner export so each newsletter can include it.
    'unsubscribeUrl' => action_url('unsubscribe', $unsubscribeToken),
];
$records[$email] = $record;
write_store($handle, $records);
close_store($handle);

if (!send_confirmation($email, $confirmationToken, $unsubscribeToken)) {
    json_response(['message' => 'We could not send the confirmation message. Please try again later.'], 503);
}

json_response([
    'message' => 'Check your inbox for a confirmation link. This address will not receive updates until you confirm it.',
]);