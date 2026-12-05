<?php
/**
 * ابزار دسترسی امن مشتریان مهمان.
 * فقط هش SHA-256 توکن در پایگاه داده ذخیره می‌شود؛ توکن خام فقط در لینک مشتری قرار می‌گیرد.
 */
function guestAccessCreateToken(): string
{
    return bin2hex(random_bytes(32));
}

function guestAccessTokenHash(string $token): string
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new InvalidArgumentException('کلید دسترسی معتبر نیست.');
    }
    return hash('sha256', $token);
}

function guestAccessTokenFromRequest(): string
{
    $token = (string)($_GET['access'] ?? $_POST['access'] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
}

function guestAccessMatches($storedHash, string $token): bool
{
    $storedHash = (string)$storedHash;
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)
        || !preg_match('/^[a-f0-9]{64}$/', $storedHash)) {
        return false;
    }
    return hash_equals($storedHash, hash('sha256', $token));
}

/**
 * لینک نسبی ساخته می‌شود تا به دامنه یا Host header ارسالی مرورگر اعتماد نکنیم.
 */
function guestAccessLink(string $page, int $recordId, string $token): string
{
    if (!preg_match('/^[a-zA-Z0-9_-]+\.php$/', $page)
        || $recordId < 1 || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new InvalidArgumentException('اطلاعات لینک دسترسی معتبر نیست.');
    }
    return $page . '?id=' . $recordId . '&access=' . rawurlencode($token);
}
