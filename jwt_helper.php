<?php
define('JWT_SECRET', 'super_secret_key_change_me');

function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generate_jwt(array $payload, int $expiry_seconds = 604800): string {
    $header = ['typ' => 'JWT', 'alg' => 'HS256'];
    $payload['iat'] = time();
    $payload['exp'] = time() + $expiry_seconds;

    $header_enc = base64url_encode(json_encode($header));
    $payload_enc = base64url_encode(json_encode($payload));
    $signature = hash_hmac('sha256', "$header_enc.$payload_enc", JWT_SECRET, true);
    $signature_enc = base64url_encode($signature);

    return "$header_enc.$payload_enc.$signature_enc";
}

function validate_jwt(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;

    [$header_enc, $payload_enc, $signature_enc] = $parts;
    $signature = base64url_decode($signature_enc);
    $expected = hash_hmac('sha256', "$header_enc.$payload_enc", JWT_SECRET, true);

    if (!hash_equals($expected, $signature)) return null;

    $payload = json_decode(base64url_decode($payload_enc), true);
    if (isset($payload['exp']) && $payload['exp'] < time()) return null;

    return $payload;
}
?>