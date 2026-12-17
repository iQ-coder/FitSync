<?php

namespace App\Services;

use RuntimeException;

/**
 * The cryptography of Web Push: encrypts a message so that only the receiving browser can read it
 * (RFC 8291, RFC 8188) and signs the request with the server's key (VAPID, RFC 8292).
 * Uses only PHP's OpenSSL functions; checked against the example in RFC 8291.
 */
class WebPush
{
    /** The only servers we send to: the push services of Chrome, Firefox, Safari and Edge. */
    private const SERVICES = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    /** DER header of a P-256 public key; the 65-byte point follows. */
    private const PUBLIC_HEADER = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function isKnownService(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if (($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['port'])) {
            return false;
        }
        $host = strtolower($url['host'] ?? '');

        return collect(self::SERVICES)->contains(fn (string $s) => $host === $s || str_ends_with($host, '.'.$s));
    }

    /** @return array{0: string, 1: string} the 65-byte public point and the private key as PEM */
    public static function newKeyPair(): array
    {
        $options = ['config' => resource_path('openssl.cnf'), 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $key = openssl_pkey_new($options);
        if (! $key || ! openssl_pkey_export($key, $pem, null, $options)) {
            throw new RuntimeException('OpenSSL could not create a key: '.openssl_error_string());
        }

        return [self::point($pem), $pem];
    }

    /** True for a real point on the P-256 curve. */
    public static function isPublicKey(string $point): bool
    {
        return strlen($point) === 65 && $point[0] === "\x04" && openssl_pkey_get_public(self::publicPem($point)) !== false;
    }

    /**
     * Body of the request, in the "aes128gcm" format. Salt and server key are only given in tests;
     * every real message gets new ones.
     */
    public static function encrypt(string $message, string $browserKey, string $auth, ?string $salt = null, ?string $privatePem = null): string
    {
        $privatePem ??= self::newKeyPair()[1];
        $serverKey = self::point($privatePem);
        $salt ??= random_bytes(16);

        $shared = openssl_pkey_derive(self::publicPem($browserKey), $privatePem);
        if ($shared === false) {
            throw new RuntimeException('The key of the browser is not valid.');
        }
        $shared = str_pad($shared, 32, "\0", STR_PAD_LEFT);

        $secret = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$browserKey.$serverKey, $auth);
        $key = hash_hkdf('sha256', $secret, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $secret, 12, "Content-Encoding: nonce\0", $salt);
        $encrypted = openssl_encrypt($message."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(strlen($serverKey)).$serverKey.$encrypted.$tag;
    }

    /** Authorization header: who sends this, valid for this push service only. */
    public static function authorization(string $endpoint, string $contact, string $publicKey, string $privatePem): string
    {
        $url = parse_url($endpoint);
        $token = self::encode('{"typ":"JWT","alg":"ES256"}').'.'.self::encode(json_encode([
            'aud' => "{$url['scheme']}://{$url['host']}",
            'exp' => now()->addHours(12)->timestamp,
            'sub' => $contact,
        ], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($token, $der, $privatePem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('OpenSSL could not sign the request.');
        }

        return "vapid t={$token}.".self::encode(self::rawSignature($der)).", k={$publicKey}";
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }

    private static function publicPem(string $point): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::PUBLIC_HEADER).$point), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function point(string $privatePem): string
    {
        $ec = openssl_pkey_get_details(openssl_pkey_get_private($privatePem))['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** OpenSSL gives SEQUENCE(r, s); the header needs r and s as 32 bytes each. */
    private static function rawSignature(string $der): string
    {
        $raw = '';
        $at = 2;
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$at + 1]);
            $raw .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $length;
        }

        return $raw;
    }
}
