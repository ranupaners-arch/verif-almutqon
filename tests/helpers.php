<?php
declare(strict_types=1);

// tests/helpers.php — fungsi bantu bersama untuk test HTTP (check, web, api, csrf).
// Dipakai tests/staf_test.php. Konfigurasi dibaca dari environment proses.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db_setup.php';

$GLOBALS['t_base'] = rtrim((string) getenv('APP_URL'), '/');
$GLOBALS['t_jar'] = tempnam(sys_get_temp_dir(), 'verifjar');
$GLOBALS['t_passed'] = 0;
$GLOBALS['t_failed'] = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    if ($ok) {
        $GLOBALS['t_passed']++;
        echo "  ok   {$name}\n";
        return;
    }
    $GLOBALS['t_failed'][] = $name;
    echo "  FAIL {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function finish(): never
{
    echo "\n{$GLOBALS['t_passed']} lolos, " . count($GLOBALS['t_failed']) . " gagal\n";
    exit($GLOBALS['t_failed'] === [] ? 0 : 1);
}

/** Ganti sesi (cookie jar) yang dipakai web(); mengembalikan jar baru. */
function new_session(): void
{
    $GLOBALS['t_jar'] = tempnam(sys_get_temp_dir(), 'verifjar');
}

/** @return array{status:int, location:string, body:string, json:?array} */
function web(string $method, string $path, array $fields = [], ?string $bearer = null): array
{
    $ch = curl_init($GLOBALS['t_base'] . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIEJAR => $GLOBALS['t_jar'],
        CURLOPT_COOKIEFILE => $GLOBALS['t_jar'],
        CURLOPT_HTTPHEADER => $bearer !== null ? ['Authorization: Bearer ' . $bearer] : [],
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    }
    $raw = (string) curl_exec($ch);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $location = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '';
    $json = json_decode($body, true);

    return ['status' => $status, 'location' => $location, 'body' => $body, 'json' => is_array($json) ? $json : null];
}

/** POST ke API v1 dengan token Bearer yang sah. */
function api(string $endpoint, array $fields): array
{
    return web('POST', $endpoint, $fields, (string) getenv('VERIF_API_TOKEN'));
}

function csrf_from(string $path): string
{
    $page = web('GET', $path);

    return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $page['body'], $m) ? $m[1] : '';
}

function login(string $nip, string $password): bool
{
    $r = web('POST', '/staff.php', ['nip' => $nip, 'password' => $password, 'csrf_token' => csrf_from('/index.php')]);

    return $r['status'] === 303 && str_contains($r['location'], 'dashboard.php');
}

/** POST form halaman staf dengan token CSRF segar dari halaman yang sama. */
function post_form(string $path, array $fields): array
{
    return web('POST', $path, $fields + ['csrf_token' => csrf_from($path)]);
}
