<?php

namespace App\Support;

/**
 * HS256 JSON Web Tokens, byte-compatible with the Express build's
 * `jsonwebtoken` usage:
 *
 *     jwt.sign({ sub, ws, role }, secret, { expiresIn: '7d' })
 *
 * jsonwebtoken stamps `iat` itself and derives `exp = iat + <expiresIn>`, and
 * serialises the claims in insertion order — sub, ws, role, iat, exp. This
 * class does the same, so a session issued by the old server keeps working
 * after the cutover and vice versa. Written out rather than pulled from a
 * package because the contract is fixed and forty lines of it is the whole
 * story.
 */
class Jwt
{
    /** Mint a token for a user row (array or object with id/workspace_id/role). */
    public static function sign($user): string
    {
        $now = time();
        $ttl = self::seconds((string) config('zenvory.jwt.expiry', '7d'));

        $payload = [
            'sub' => self::field($user, 'id'),
            'ws' => self::field($user, 'workspace_id'),
            'role' => self::field($user, 'role'),
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        $segments = [
            self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES)),
            self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES)),
        ];
        $signing = implode('.', $segments);
        $segments[] = self::b64(hash_hmac('sha256', $signing, self::secret(), true));

        return implode('.', $segments);
    }

    /**
     * Verify signature and expiry.
     * Returns the claims array, or null when the token is malformed, forged or
     * expired — every one of which the caller answers with the same 401, so the
     * reason is deliberately not distinguished here.
     */
    public static function verify(?string $token): ?array
    {
        if (!is_string($token) || $token === '') {
            return null;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$head64, $body64, $sig64] = $parts;

        $expected = self::b64(hash_hmac('sha256', $head64 . '.' . $body64, self::secret(), true));
        // hash_equals: constant time, so a wrong signature cannot be probed byte by byte.
        if (!hash_equals($expected, $sig64)) {
            return null;
        }

        $header = json_decode(self::unb64($head64), true);
        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
            return null; // never honour "alg": "none" or an algorithm swap
        }

        $claims = json_decode(self::unb64($body64), true);
        if (!is_array($claims)) {
            return null;
        }
        if (isset($claims['exp']) && time() >= (int) $claims['exp']) {
            return null;
        }

        return $claims;
    }

    /** '7d' | '24h' | '30m' | '600' -> seconds. Mirrors jsonwebtoken's parser. */
    private static function seconds(string $expiry): int
    {
        if (preg_match('/^(\d+)\s*([smhdw])?$/i', trim($expiry), $m)) {
            $n = (int) $m[1];
            $unit = strtolower($m[2] ?? 's');

            return $n * match ($unit) {
                'w' => 604800,
                'd' => 86400,
                'h' => 3600,
                'm' => 60,
                default => 1,
            };
        }

        return 604800; // the '7d' default
    }

    private static function secret(): string
    {
        return (string) config('zenvory.jwt.secret');
    }

    private static function field($user, string $key)
    {
        if (is_array($user)) {
            return $user[$key] ?? null;
        }

        return $user->{$key} ?? null;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $encoded): string
    {
        $padded = strtr($encoded, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);

        return (string) base64_decode($padded, true);
    }
}
